<?php

namespace App\Services\Competency;

/**
 * Pure rules for the admin checklist guard on Form W / WH forwarding and approval.
 *
 * Every active checklist item (mst_checklists.status = 1) for the application is mandatory:
 * the staff member must tick it before the application can be forwarded or approved.
 * No database or framework calls here; the controller supplies the required ids and the
 * posted `checklists[id]` values.
 */
class ChecklistCompleteness
{
    /** Form codes the guard applies to. Other forms (A, B, SA, SB, S, P) are not checked. */
    public const GUARDED_FORMS = ['W', 'WH'];

    public const MESSAGE = 'Please verify and tick all mandatory checklist items before forwarding.';

    /** Posted values that count as "ticked". */
    private const TRUTHY = ['1', 'on', 'true'];

    public static function appliesToForm(?string $formCode): bool
    {
        return in_array(strtoupper(trim((string) $formCode)), self::GUARDED_FORMS, true);
    }

    /**
     * Required ids that are absent from $checklists or whose value is not ticked.
     *
     * @param  array<int, int|string>  $requiredIds  active checklist ids (mst_checklists.id)
     * @param  array<int|string, mixed>  $checklists  posted checklists[id] => value
     * @return array<int, int|string> missing ids, in the order given, without duplicates
     */
    public static function missingIds(array $requiredIds, array $checklists): array
    {
        $ticked = [];
        foreach ($checklists as $id => $value) {
            if (self::isTicked($value)) {
                $ticked[trim((string) $id)] = true;
            }
        }

        $missing = [];
        $seen = [];
        foreach ($requiredIds as $requiredId) {
            $key = trim((string) $requiredId);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            if (! isset($ticked[$key])) {
                $missing[] = $requiredId;
            }
        }

        return $missing;
    }

    public static function isComplete(array $requiredIds, array $checklists): bool
    {
        return self::missingIds($requiredIds, $checklists) === [];
    }

    public static function isTicked(mixed $value): bool
    {
        if ($value === true) {
            return true;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), self::TRUTHY, true);
        }

        return false;
    }

    public static function message(): string
    {
        return self::MESSAGE;
    }
}
