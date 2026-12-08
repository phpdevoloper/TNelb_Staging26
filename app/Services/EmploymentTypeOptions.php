<?php

namespace App\Services;

class EmploymentTypeOptions
{
    public const LABELS = [
        'private_organisation' => 'Private organization',
        'electrical_contractor' => 'Electrical Contractor',
        'retired_employee' => 'Retired Employee',
        'govt_organisation' => 'Government Organization',
        'apprenticeship' => 'Apprenticeship',
        'board_member_tnelb' => 'Board member of TNELB or Ex board member of TNELB',
        'self_employed' => 'Self Employed',
    ];

    /** self_employed is Form W / WH only (no organisation, designation, licence or documents). */
    public const SELF_EMPLOYED = 'self_employed';

    private const BY_FORM = [
        'S' => ['private_organisation', 'electrical_contractor', 'retired_employee', 'govt_organisation', 'apprenticeship'],
        'W' => ['private_organisation', 'electrical_contractor', 'govt_organisation', 'self_employed'],
        'WH' => ['private_organisation', 'electrical_contractor', 'retired_employee', 'govt_organisation', 'apprenticeship', 'self_employed'],
    ];

    /** @return array<string,string> [key => label] for the given form */
    public static function forForm(string $form, ?string $selected = null): array
    {
        $keys = self::keysForForm($form);

        // keep an already-saved value visible even if it is no longer allowed
        if ($selected !== null && $selected !== '' && ! in_array($selected, $keys, true)) {
            $keys[] = $selected;
        }

        $options = [];
        foreach ($keys as $key) {
            $options[$key] = self::label($key);
        }

        return $options;
    }

    /** @return string[] allowed keys, for Rule::in() */
    public static function keysForForm(string $form): array
    {
        return self::BY_FORM[strtoupper($form)] ?? array_keys(self::LABELS);
    }

    // for Rule::in()
    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? ucwords(str_replace('_', ' ', $key));
    }                           // for the PDF
}
