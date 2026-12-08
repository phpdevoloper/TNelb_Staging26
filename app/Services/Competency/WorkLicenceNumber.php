<?php

namespace App\Services\Competency;

/**
 * Contractor "Licence No" of a Form S / W / WH work-experience row (`work_licence_number[]`,
 * stored in cc_exp.emp_cate as GRADE||LICENCE).
 *
 * Letters and digits only (A-Z, a-z, 0-9), 1 to 20 characters; stored in capitals.
 * Pure: no database or framework access.
 */
final class WorkLicenceNumber
{
    public const MAX_LENGTH = 20;

    public const PATTERN = '/^[A-Za-z0-9]{1,20}$/';

    public const MESSAGE = 'Licence Number may contain letters and numbers only (max 20 characters).';

    /** Forms whose work rows carry a contractor licence number. */
    public static function appliesTo(mixed $formName): bool
    {
        if (! is_string($formName)) {
            return false;
        }

        return strtoupper(trim($formName)) === 'S'
            || FormWSchema::isFormW($formName)
            || FormWHSchema::isFormWH($formName);
    }

    /**
     * Upper-case value with everything outside [A-Za-z0-9] removed ('' for non-scalars).
     * Digit-only legacy values are returned unchanged.
     */
    public static function normalise(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        return strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', trim((string) $value)));
    }

    /** True when the trimmed value is 1-20 letters/digits (lower case accepted, stored upper case). */
    public static function isValid(mixed $value): bool
    {
        if (! is_scalar($value) || is_bool($value)) {
            return false;
        }

        return preg_match(self::PATTERN, trim((string) $value)) === 1;
    }

    /**
     * Validation errors for the posted `work_licence_number[]` of a Form S / W / WH request
     * (keyed `work_licence_number.<row>`). Blank values are allowed (the field stays optional);
     * other forms and a missing / non-array field give no errors.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function errors(array $input, mixed $formName = null): array
    {
        if (! self::appliesTo($formName ?? ($input['form_name'] ?? $input['form'] ?? null))) {
            return [];
        }

        $values = $input['work_licence_number'] ?? null;
        if (! is_array($values)) {
            return [];
        }

        $errors = [];
        foreach ($values as $key => $value) {
            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }
            if (! self::isValid($value)) {
                $errors['work_licence_number.'.$key] = self::MESSAGE;
            }
        }

        return $errors;
    }

    /** True when both licence numbers are non-empty and equal after normalise() (case-insensitive). */
    public static function matches(mixed $a, mixed $b): bool
    {
        $left = self::normalise($a);

        return $left !== '' && $left === self::normalise($b);
    }
}
