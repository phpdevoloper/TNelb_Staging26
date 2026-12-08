<?php

namespace App\Services\Competency;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Renewal (appl_type R) education / experience rows: was the row CARRIED OVER from the previous
 * (parent) certificate, or ADDED by the applicant during this renewal?
 *
 * Rule: renewal start = the renewal meta row's own `created_at` (first draft save, not submitted_date).
 * A row is carried when its `created_at` is strictly EARLIER than that. The renewal snapshot
 * (FormController::persistChildEducationSnapshot / persistChildExperienceSnapshot) writes the parent
 * row's created_at onto every carried copy, and keeps the original created_at of rows the applicant added.
 *
 * Fallback for renewals saved before that snapshot change (every row was re-created at submit time, so no
 * row is older than the renewal start, or all rows share one timestamp): the caller matches each row to
 * the parent certificate's rows (matchEducationToParent / matchExperienceToParent) and that decides.
 *
 * Pure (no framework / DB calls). Timestamps are compared as wall-clock "Y-m-d H:i:s" strings, the way
 * they are stored in the DB (no timezone conversion).
 */
final class OldRowChecker
{
    /**
     * Normalise a timestamp (string "Y-m-d H:i:s[.u]", "Y-m-d", or DateTimeInterface) to "Y-m-d H:i:s".
     * A DateTimeInterface keeps its own wall-clock time (no timezone conversion). Unparseable / empty -> null.
     */
    public static function toDateText(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        // Drop fractional seconds and any timezone suffix, keep the stored wall-clock value.
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}(?::\d{2})?))?/', $value, $m) !== 1) {
            return null;
        }
        $time = $m[2] ?? '00:00:00';
        if (strlen($time) === 5) {
            $time .= ':00';
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $m[1].' '.$time);
        if ($parsed === false || $parsed->format('Y-m-d') !== $m[1]) {
            return null;
        }

        return $parsed->format('Y-m-d H:i:s');
    }

    /**
     * One row. When $sameAsParentRow is given (fallback mode, or the row has no usable created_at) it
     * decides alone; otherwise the row is carried when its created_at is strictly earlier than the
     * renewal's created_at. Missing / unparseable timestamps (and no parent match) -> not carried.
     */
    public static function isOldRow(mixed $rowCreatedAt, mixed $renewalCreatedAt, ?bool $sameAsParentRow = null): bool
    {
        if ($sameAsParentRow !== null) {
            return $sameAsParentRow;
        }

        $row = self::toDateText($rowCreatedAt);
        $start = self::toDateText($renewalCreatedAt);
        if ($row === null || $start === null) {
            return false;
        }

        return strcmp($row, $start) < 0;
    }

    /**
     * Whether the created_at timestamps of one section (all education rows, or all experience rows) cannot
     * tell carried from new, so parent matching must be used instead. True when the renewal start is
     * unknown, when no row has a usable created_at, when no row is older than the renewal start (legacy
     * snapshot: every row re-created at submit), or when 2+ rows all share the same created_at.
     *
     * @param  array<int|string, mixed>  $rowCreatedAts
     */
    public static function needParentMatch(array $rowCreatedAts, mixed $renewalCreatedAt): bool
    {
        $start = self::toDateText($renewalCreatedAt);
        if ($start === null) {
            return true;
        }

        $known = [];
        foreach ($rowCreatedAts as $value) {
            $ts = self::toDateText($value);
            if ($ts !== null) {
                $known[] = $ts;
            }
        }
        if ($known === []) {
            return true;
        }

        $anyOlder = false;
        foreach ($known as $ts) {
            if (strcmp($ts, $start) < 0) {
                $anyOlder = true;
                break;
            }
        }
        if (! $anyOlder) {
            return true;
        }

        return count($known) >= 2 && count(array_unique($known)) === 1;
    }

    /**
     * Flags for one section. Keys of $rowCreatedAts are preserved; $parentMatches uses the same keys
     * (a missing key counts as "no parent match").
     *
     * @param  array<int|string, mixed>  $rowCreatedAts
     * @param  array<int|string, bool>  $parentMatches
     * @return array<int|string, bool>
     */
    public static function markOldRows(array $rowCreatedAts, mixed $renewalCreatedAt, array $parentMatches = []): array
    {
        $useParent = self::needParentMatch($rowCreatedAts, $renewalCreatedAt);
        $out = [];
        foreach ($rowCreatedAts as $key => $createdAt) {
            $match = (bool) ($parentMatches[$key] ?? false);
            $out[$key] = ($useParent || self::toDateText($createdAt) === null)
                ? self::isOldRow($createdAt, $renewalCreatedAt, $match)
                : self::isOldRow($createdAt, $renewalCreatedAt);
        }

        return $out;
    }

    /**
     * created_at to write on a carried copy of a parent row: the parent's created_at, or (when that is
     * missing or not earlier than the renewal start) one second before the renewal start, so the copy is
     * always classified as carried. Null when nothing is known (caller then leaves the default now()).
     */
    public static function keepParentCreatedDate(mixed $parentCreatedAt, mixed $renewalCreatedAt): ?string
    {
        $parent = self::toDateText($parentCreatedAt);
        $start = self::toDateText($renewalCreatedAt);
        if ($start === null) {
            return $parent;
        }
        if ($parent !== null && strcmp($parent, $start) < 0) {
            return $parent;
        }

        return (new DateTimeImmutable($start))->modify('-1 second')->format('Y-m-d H:i:s');
    }

    /**
     * Fallback match for education rows: same level + institute (trimmed, case-insensitive), and same
     * year of passing when both sides have one. Each parent row is matched at most once.
     *
     * @param  array<int|string, array{educational_level?: mixed, institute_name?: mixed, year_of_passing?: mixed}>  $rows
     * @param  array<int|string, array{educational_level?: mixed, institute_name?: mixed, year_of_passing?: mixed}>  $parentRows
     * @return array<int|string, bool>
     */
    public static function matchEducationToParent(array $rows, array $parentRows): array
    {
        $claimed = [];
        $out = [];
        foreach ($rows as $key => $row) {
            $out[$key] = false;
            $level = self::text($row['educational_level'] ?? null);
            if ($level === '') {
                continue;
            }
            $institute = self::text($row['institute_name'] ?? null);
            $year = self::text($row['year_of_passing'] ?? null);
            foreach ($parentRows as $pKey => $parent) {
                if (isset($claimed[$pKey])
                    || self::text($parent['educational_level'] ?? null) !== $level
                    || self::text($parent['institute_name'] ?? null) !== $institute
                ) {
                    continue;
                }
                $parentYear = self::text($parent['year_of_passing'] ?? null);
                if ($year !== '' && $parentYear !== '' && (int) $year !== (int) $parentYear) {
                    continue;
                }
                $claimed[$pKey] = true;
                $out[$key] = true;
                break;
            }
        }

        return $out;
    }

    /**
     * Fallback match for experience rows: same organisation + designation (trimmed, case-insensitive)
     * and same from date (Y-m-d; both empty also counts as equal). Each parent row is matched at most once.
     *
     * @param  array<int|string, array{org_name?: mixed, designation?: mixed, from_date?: mixed}>  $rows
     * @param  array<int|string, array{org_name?: mixed, designation?: mixed, from_date?: mixed}>  $parentRows
     * @return array<int|string, bool>
     */
    public static function matchExperienceToParent(array $rows, array $parentRows): array
    {
        $claimed = [];
        $out = [];
        foreach ($rows as $key => $row) {
            $out[$key] = false;
            $org = self::text($row['org_name'] ?? null);
            $designation = self::text($row['designation'] ?? null);
            if ($org === '' || $designation === '') {
                continue;
            }
            $from = self::ymd($row['from_date'] ?? null);
            foreach ($parentRows as $pKey => $parent) {
                if (isset($claimed[$pKey])
                    || self::text($parent['org_name'] ?? null) !== $org
                    || self::text($parent['designation'] ?? null) !== $designation
                    || self::ymd($parent['from_date'] ?? null) !== $from
                ) {
                    continue;
                }
                $claimed[$pKey] = true;
                $out[$key] = true;
                break;
            }
        }

        return $out;
    }

    /**
     * Parent education row with any blank of level / institute / month (1-12) / year (not 0) / certificate
     * no. On a returned Form P renewal such a row is left fully editable on the page, so it is a NEW row.
     *
     * @param  array{educational_level?: mixed, institute_name?: mixed, month_passing?: mixed, year_of_passing?: mixed, certificate_no?: mixed}  $row
     */
    public static function hasBlankEducationField(array $row): bool
    {
        $month = (int) ltrim(trim((string) ($row['month_passing'] ?? '')), '0');
        $year = trim((string) ($row['year_of_passing'] ?? ''));

        return self::text($row['educational_level'] ?? null) === ''
            || self::text($row['institute_name'] ?? null) === ''
            || $month < 1 || $month > 12
            || $year === '' || $year === '0'
            || self::text($row['certificate_no'] ?? null) === '';
    }

    /**
     * Parent experience row with a blank organisation (org_name, else emp_cate), designation or from date,
     * or (Forms S / W / WH only, $checkAddress) a blank org_address. Such a row is left fully editable on the
     * page, so it is a NEW row.
     *
     * @param  array{org_name?: mixed, emp_cate?: mixed, org_address?: mixed, designation?: mixed, from_date?: mixed}  $row
     */
    public static function hasBlankExperienceField(array $row, bool $checkAddress): bool
    {
        $org = self::text($row['org_name'] ?? null);
        if ($org === '' && ! $checkAddress) {
            $org = self::text($row['emp_cate'] ?? null);
        }

        return $org === ''
            || self::text($row['designation'] ?? null) === ''
            || self::ymd($row['from_date'] ?? null) === ''
            || ($checkAddress && self::text($row['org_address'] ?? null) === '');
    }

    private static function text(mixed $value): string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return '';
        }

        return strtolower((string) preg_replace('/\s+/', ' ', trim((string) $value)));
    }

    private static function ymd(mixed $value): string
    {
        $ts = self::toDateText($value);

        return $ts !== null ? substr($ts, 0, 10) : '';
    }
}
