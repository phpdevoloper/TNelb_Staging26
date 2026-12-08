<?php

namespace App\Services\Competency;

use App\Services\EmploymentTypeOptions;
use Illuminate\Http\Request;

/**
 * Form W / WH work-experience rows with Type of Employment "Self Employed" (`self_employed`).
 *
 * Such a row has no organisation name, address, designation, contractor grade / licence number or
 * documents; only the employment type and the From / To dates (and the computed duration) are entered.
 * Every save path (FormController store / update / draft / renewal, FormSAlterationService) skips a row
 * whose organisation or designation is blank, so the blanks are filled with the "Self Employed" label
 * before validation and persistence. Contractor grade / licence and the organisation address are cleared.
 * Rows of every other employment type, and every other form, are left untouched.
 */
final class SelfEmployedWorkRows
{
    public const TYPE = EmploymentTypeOptions::SELF_EMPLOYED;

    public const LABEL = 'Self Employed';

    /** Per-row file inputs (work_document[k], work_relieving_letter[k]) read by the save paths. */
    public const DOCUMENT_FILE_FIELDS = ['work_document', 'work_relieving_letter', 'work_endorsed_document'];

    /** Per-row references to documents uploaded earlier (AJAX upload / returned-application merge). */
    public const DOCUMENT_REFERENCE_FIELDS = [
        'existing_work_document',
        'existing_work_relieving_document',
        'existing_work_endorsed_document',
    ];

    /** Per-row "document removed" flags ('1' = drop the document stored on the existing row). */
    public const DOCUMENT_REMOVED_FLAGS = [
        'removed_document_work',
        'removed_document_work_relieving',
    ];

    public static function appliesTo(mixed $formName): bool
    {
        if (! is_string($formName)) {
            return false;
        }

        return FormWSchema::isFormW($formName) || FormWHSchema::isFormWH($formName);
    }

    public static function isSelfEmployed(mixed $empType): bool
    {
        return is_scalar($empType) && strtolower(trim((string) $empType)) === self::TYPE;
    }

    /**
     * Values to merge into the request (empty array = change nothing).
     *
     * @param  array<string, mixed>  $input  request input (work_* arrays and designation[])
     * @return array<string, array<int|string, mixed>>
     */
    public static function normalisedInput(array $input): array
    {
        $types = $input['work_employment_type'] ?? null;
        if (! is_array($types)) {
            return [];
        }

        $fill = ['work_employer_name', 'work_level', 'designation'];
        $clear = array_merge(
            ['work_organisation_address', 'work_org_address', 'work_contractor_category', 'work_licence_number'],
            self::DOCUMENT_REFERENCE_FIELDS
        );

        $merge = [];
        foreach ($types as $key => $type) {
            if (! self::isSelfEmployed($type)) {
                continue;
            }

            // Mark any document already stored on this row as removed so the save paths do not carry it over.
            foreach (self::DOCUMENT_REMOVED_FLAGS as $field) {
                if (is_array($merge[$field] ?? null)) {
                    $values = $merge[$field];
                } elseif (is_array($input[$field] ?? null)) {
                    $values = $input[$field];
                } else {
                    // Absent: build a flag array aligned with the work rows (other rows '0').
                    $values = array_map(static fn () => '0', $types);
                }
                if (($values[$key] ?? null) !== '1') {
                    $values[$key] = '1';
                    $merge[$field] = $values;
                }
            }

            foreach ($fill as $field) {
                $values = $merge[$field] ?? (is_array($input[$field] ?? null) ? $input[$field] : []);
                $current = $values[$key] ?? null;
                if (! is_scalar($current) || trim((string) $current) === '') {
                    $values[$key] = self::LABEL;
                    $merge[$field] = $values;
                }
            }

            foreach ($clear as $field) {
                if (! is_array($input[$field] ?? null) || ! array_key_exists($key, $input[$field])) {
                    continue;
                }
                $values = $merge[$field] ?? $input[$field];
                if ($values[$key] !== '' && $values[$key] !== null) {
                    $values[$key] = '';
                    $merge[$field] = $values;
                }
            }
        }

        return $merge;
    }

    /** Apply normalisedInput() to a Form W / WH request; no-op for any other form. */
    public static function normaliseRequest(Request $request, mixed $formName = null): void
    {
        if (! self::appliesTo($formName ?? $request->input('form_name') ?? $request->input('form'))) {
            return;
        }

        // Read input only (not files): $request->all() would also merge the uploaded files in.
        $merge = self::normalisedInput($request->input());
        if ($merge !== []) {
            $request->merge($merge);
        }

        self::dropSelfEmployedFiles($request);
    }

    /** Row keys whose Type of Employment is Self Employed. @return list<int|string> */
    public static function selfEmployedKeys(mixed $types): array
    {
        if (! is_array($types)) {
            return [];
        }

        $keys = [];
        foreach ($types as $key => $type) {
            if (self::isSelfEmployed($type)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Remove uploaded work-experience files posted for Self Employed rows (documents are not
     * allowed there). Other rows keep their files under their original keys (no reindexing).
     */
    public static function dropSelfEmployedFiles(Request $request): void
    {
        $keys = self::selfEmployedKeys($request->input('work_employment_type'));
        if ($keys === []) {
            return;
        }

        $changed = false;
        foreach (self::DOCUMENT_FILE_FIELDS as $field) {
            if (! $request->files->has($field)) {
                continue;
            }
            $files = $request->files->get($field);
            if (! is_array($files)) {
                // A single (non-array) upload is treated as row 0 by FormController::requestWorkRowFile().
                if (in_array(0, $keys, true) || in_array('0', $keys, true)) {
                    $request->files->remove($field);
                    $changed = true;
                }

                continue;
            }

            $before = count($files);
            foreach ($keys as $key) {
                unset($files[$key]);
            }
            if (count($files) === $before) {
                continue;
            }

            $changed = true;
            if ($files === []) {
                $request->files->remove($field);
            } else {
                $request->files->set($field, $files);
            }
        }

        if ($changed) {
            // Illuminate\Http\Request caches converted files; clear it so file()/hasFile() see the change.
            (function () {
                $this->convertedFiles = null;
            })->call($request);
        }
    }
}
