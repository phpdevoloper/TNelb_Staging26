<?php

namespace App\Services\Competency;

use App\Services\FormS\FormSSubmissionGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Form WH (Wireman Helper / Certificate H) applicant rules that are pure functions of posted values.
 *
 *  - WH chronology (chronologyErrors): year of passing >= year of birth + 18, with an "Up to 8th Standard"
 *    row exempt (an 8th standard pass is normally at 13 / 14); experience from age 18 and not before the
 *    latest year of passing. Form S keeps FormSSubmissionGuard::chronologyErrors (+15) unchanged.
 *  - Digitisation: the certificate's Date of First Issue cannot be earlier than the year of passing
 *    of the "Wireman Helper Examination" education row.
 */
final class FormWHApplicantRules
{
    public const HELPER_EXAM_LEVEL = 'Wireman Helper Examination';

    public const EIGHTH_STANDARD_LEVEL = 'Up to 8th Standard';

    public const FIRST_ISSUE_BEFORE_HELPER_EXAM_MESSAGE =
        'Date of First Issue cannot be earlier than the year of passing of the Wireman Helper Examination.';

    /** Year of passing >= year of birth + this many years ("Up to 8th Standard" rows exempt). */
    public const MIN_YEARS_BIRTH_TO_PASSING = 18;

    /** Experience From date >= Date of Birth + this many years (every WH appl_type). */
    public const MIN_EXPERIENCE_AGE = 18;

    public const PASSING_TOO_EARLY_MESSAGE = 'Enter the correct year of passing.';

    public const PASSING_IN_FUTURE_MESSAGE = 'Year of passing cannot be in the future.';

    /**
     * Form WH chronology (submit only): Date of Birth, year of passing and experience dates.
     *
     *  - year of passing >= year of birth + 18 ("Up to 8th Standard" rows exempt) and not in the future;
     *  - experience From date not before the 18th birthday, not in the future, and not before the latest
     *    year (and month, when given; else January of that year, as FormPChronology) of passing among ALL
     *    posted education rows;
     *  - experience To date not in the future (till-date rows: To is not checked).
     *
     * Rows carried over unchanged (FormSSubmissionGuard::carriedOverRows(..., 'WH')) are exempt, but only
     * while the Date of Birth is unchanged, exactly as the Form S guard does. Carried-over education rows
     * still count towards the "latest year of passing" for new / changed experience rows.
     *
     * @param  list<array{key: int|string, year: int, month: int}>  $edu
     * @param  list<array{key: int|string, from: ?string, to: ?string, till: bool}>  $work  dates as Y-m-d
     * @param  array<int|string, mixed>  $levels  posted educational_level[] (same keys as $edu)
     * @param  array|null  $carried  rows exempt from the checks (null = strict)
     * @return array<string, string> [field key => message]
     */
    public static function chronologyErrors(
        ?string $dobYmd,
        array $edu,
        array $work,
        array $levels = [],
        ?array $carried = null,
        ?Carbon $today = null
    ): array {
        $dob = self::dateOrNull($dobYmd);
        if ($dob === null || ! isset($carried['dobs'][$dobYmd])) {
            $carried = null;
        }

        $today = ($today ?? Carbon::now())->copy()->startOfDay();
        $earliestStart = $dob?->copy()->addYears(self::MIN_EXPERIENCE_AGE);
        $errors = [];

        $latest = null; // first day of the latest (month of) passing
        $latestHasMonth = false;
        foreach ($edu as $row) {
            $year = (int) $row['year'];
            $month = (int) $row['month'];
            if ($year <= 0) {
                continue;
            }

            $validMonth = $month >= 1 && $month <= 12;
            $start = Carbon::create($year, $validMonth ? $month : 1, 1)->startOfDay();
            if ($latest === null || $start->gt($latest)) {
                $latest = $start;
                $latestHasMonth = $validMonth;
            }

            if (isset($carried['edu'][FormSSubmissionGuard::eduKey($year, $month)])) {
                continue;
            }

            $field = 'year_of_passing.'.$row['key'];
            if ($dob !== null && ! self::isEighthStandard($levels[$row['key']] ?? null)
                && $year < $dob->year + self::MIN_YEARS_BIRTH_TO_PASSING) {
                $errors[$field] = self::PASSING_TOO_EARLY_MESSAGE;
            } elseif ($year > $today->year || ($year === $today->year && $month > $today->month)) {
                $errors[$field] = self::PASSING_IN_FUTURE_MESSAGE;
            }
        }

        foreach ($work as $row) {
            if (isset($carried['work'][FormSSubmissionGuard::workKey($row['from'], $row['to'], (bool) $row['till'])])) {
                continue;
            }

            $from = self::dateOrNull($row['from']);
            if ($from !== null) {
                $field = 'work_date_from.'.$row['key'];
                if ($earliestStart !== null && $from->lt($earliestStart)) {
                    $errors[$field] = 'Experience cannot start before age '.self::MIN_EXPERIENCE_AGE.' (Date of Birth: '.$dob->format('d-m-Y').').';
                } elseif ($from->gt($today)) {
                    $errors[$field] = 'Experience From date cannot be in the future.';
                } elseif ($latest !== null && $from->lt($latest)) {
                    $errors[$field] = 'Experience cannot start before the year of passing ('
                        .($latestHasMonth ? $latest->format('m/Y') : $latest->format('Y')).').';
                }
            }

            $to = $row['till'] ? null : self::dateOrNull($row['to']);
            if ($to !== null && $to->gt($today)) {
                $errors['work_date_to.'.$row['key']] = 'Experience To date cannot be in the future.';
            }
        }

        return $errors;
    }

    /**
     * Form WH chronology for the education / work arrays POSTED in a request.
     *
     * @return array<string, string>
     */
    public static function chronologyErrorsForRequest(Request $request, ?string $dobYmd, ?array $carried, ?Carbon $today = null): array
    {
        ['edu' => $edu, 'work' => $work] = FormSSubmissionGuard::chronologyRowsFromRequest($request);
        $levels = $request->input('educational_level', []);

        return self::chronologyErrors($dobYmd, $edu, $work, is_array($levels) ? $levels : [], $carried, $today);
    }

    private static function isEighthStandard(mixed $level): bool
    {
        return is_scalar($level) && trim((string) $level) === self::EIGHTH_STANDARD_LEVEL;
    }

    private static function dateOrNull(?string $ymd): ?Carbon
    {
        if ($ymd === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $ymd)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Drop the "not possible for the Date of Birth" passing error from "Up to 8th Standard" rows.
     *
     * @param  array<string, string>  $errors  [field key => message] from FormSSubmissionGuard::chronologyErrors
     * @param  array<int|string, mixed>  $levels  posted educational_level[]
     * @return array<string, string>
     */
    public static function withoutEighthStandardPassingAgeErrors(array $errors, array $levels): array
    {
        foreach ($levels as $key => $level) {
            if (! is_scalar($level) || trim((string) $level) !== self::EIGHTH_STANDARD_LEVEL) {
                continue;
            }
            $field = 'year_of_passing.'.$key;
            if (($errors[$field] ?? null) === FormSSubmissionGuard::PASSING_BEFORE_DOB_MESSAGE) {
                unset($errors[$field]);
            }
        }

        return $errors;
    }

    /**
     * Error keyed by field when the Date of First Issue (Y-m-d) is in a year before the year of passing of
     * any posted "Wireman Helper Examination" row; empty array when acceptable or not comparable.
     *
     * @param  array<int|string, mixed>  $levels  posted educational_level[]
     * @param  array<int|string, mixed>  $years  posted year_of_passing[]
     * @return array<string, string>
     */
    public static function firstIssueBeforeHelperExamErrors(?string $firstIssueYmd, array $levels, array $years): array
    {
        if ($firstIssueYmd === null || ! preg_match('/^(\d{4})-\d{2}-\d{2}$/', $firstIssueYmd, $m)) {
            return [];
        }
        $issueYear = (int) $m[1];

        foreach ($levels as $key => $level) {
            if (! is_scalar($level) || trim((string) $level) !== self::HELPER_EXAM_LEVEL) {
                continue;
            }
            $year = $years[$key] ?? null;
            if (! is_scalar($year) || ! preg_match('/^\d{4}$/', trim((string) $year))) {
                continue;
            }
            if ($issueYear < (int) trim((string) $year)) {
                return ['year_of_passing.'.$key => self::FIRST_ISSUE_BEFORE_HELPER_EXAM_MESSAGE];
            }
        }

        return [];
    }
}
