<?php

namespace App\Services\Competency;

use App\Models\CC_Education;
use App\Models\CC_Experience;
use App\Models\Competency\CC_CompetencyMeta;
use App\Services\FormS\FormSApplicationWorkflowService;
use App\Services\FormS\FormSChildDocumentSnapshotService;
use Illuminate\Database\Eloquent\Model;

/**
 * Sets `is_old_row` (true = copied from the previous certificate) on every education and experience row
 * shown on a returned-application page. Only a renewal (appl_type R) can have old rows; every other
 * application gets false on all rows. The decision itself is OldRowChecker (pure, unit-tested).
 */
class OldRowFlags
{
    /**
     * @param  Model|object|null  $meta  The application's meta row (CC_Forms_Meta model; needs appl_type,
     *                                   application_id, created_at)
     * @param  iterable<object>  $eduRows  Eloquent models or plain objects (changed in place)
     * @param  iterable<object>  $expRows  Eloquent models or plain objects (changed in place)
     */
    public function markOldRows($meta, iterable $eduRows, iterable $expRows): void
    {
        $eduRows = $this->asArray($eduRows);
        $expRows = $this->asArray($expRows);

        $isRenewal = is_object($meta)
            && strtoupper(trim((string) ($meta->appl_type ?? ''))) === 'R';
        if (! $isRenewal) {
            $this->setFlags($eduRows, []);
            $this->setFlags($expRows, []);

            return;
        }

        $renewalId = trim((string) ($meta->application_id ?? ''));
        $renewalCreatedAt = $this->rawValue($meta, 'created_at');

        // Rows with blank key fields are never old (the page leaves them fully editable): education only
        // on Form P, experience on every form (organisation address checked on S / W / WH only).
        $isFormP = FormPSchema::isFormP((string) ($meta->form_name ?? ''));
        $eduHasBlank = fn (array $row): bool => $isFormP && OldRowChecker::hasBlankEducationField($row);
        $expHasBlank = fn (array $row): bool => OldRowChecker::hasBlankExperienceField($row, ! $isFormP);

        $parentEduRows = [];
        $parentExpRows = [];
        $workflow = app(FormSApplicationWorkflowService::class);
        if ($meta instanceof CC_CompetencyMeta) {
            $parent = $workflow->masterApplication($meta);
            if ((string) $parent->application_id !== $renewalId) {
                $snapshot = app(FormSChildDocumentSnapshotService::class);
                $parentEduId = $snapshot->educationSourceApplicationId($parent);
                $parentExpId = $snapshot->experienceSourceApplicationId($parent);
                // Parent rows with blank key fields are left fully editable on the page (NEW rows), so
                // nothing is matched to them.
                $parentEduRows = CC_Education::where('application_id', $parentEduId)->orderBy('edu_id')->get()
                    ->map(fn (CC_Education $row) => [
                        'educational_level' => $row->educational_level,
                        'institute_name' => $row->institute_name,
                        'year_of_passing' => $row->year_of_passing,
                        'month_passing' => $row->month_passing,
                        'certificate_no' => $row->certificate_no,
                    ])->reject(fn (array $row) => $eduHasBlank($row))->all();
                $parentExpRows = CC_Experience::where('application_id', $parentExpId)->orderBy('exp_id')->get()
                    ->map(fn (CC_Experience $row) => [
                        'org_name' => $row->org_name,
                        'designation' => $row->designation,
                        'from_date' => $this->rawValue($row, 'from_date'),
                        'emp_cate' => $row->emp_cate,
                        'org_address' => $row->org_address,
                    ])->reject(fn (array $row) => $expHasBlank($row))->all();
            }
        }

        $eduFlags = $this->flagsForSection(
            $eduRows,
            $renewalId,
            $renewalCreatedAt,
            fn (array $rows) => OldRowChecker::matchEducationToParent($rows, $parentEduRows),
            ['educational_level', 'institute_name', 'year_of_passing', 'month_passing', 'certificate_no'],
            $eduHasBlank
        );
        $expFlags = $this->flagsForSection(
            $expRows,
            $renewalId,
            $renewalCreatedAt,
            fn (array $rows) => OldRowChecker::matchExperienceToParent($rows, $parentExpRows),
            ['org_name', 'designation', 'from_date', 'emp_cate', 'org_address'],
            $expHasBlank
        );

        $this->setFlags($eduRows, $eduFlags);
        $this->setFlags($expRows, $expFlags);
    }

    /**
     * @param  array<int|string, object>  $rows
     * @param  callable(array): array<int|string, bool>  $matchToParent
     * @param  list<string>  $fields
     * @return array<int|string, bool>
     */
    protected function flagsForSection(
        array $rows,
        string $renewalId,
        mixed $renewalCreatedAt,
        callable $matchToParent,
        array $fields,
        callable $rowHasBlank
    ): array {
        $flags = [];
        $ownRows = [];
        foreach ($rows as $key => $row) {
            $values = [];
            foreach ($fields as $field) {
                $values[$field] = $this->rawValue($row, $field);
            }
            if ($rowHasBlank($values)) {
                $flags[$key] = false;

                continue;
            }
            // Rows still stored on the parent / an older application (no renewal copy yet) are old.
            $owner = trim((string) ($this->rawValue($row, 'application_id') ?? ''));
            if ($owner !== '' && $renewalId !== '' && $owner !== $renewalId) {
                $flags[$key] = true;

                continue;
            }
            $ownRows[$key] = $row;
        }
        if ($ownRows === []) {
            return $flags;
        }

        $createdAts = [];
        $values = [];
        foreach ($ownRows as $key => $row) {
            $createdAts[$key] = $this->rawValue($row, 'created_at');
            $values[$key] = [];
            foreach ($fields as $field) {
                $values[$key][$field] = $this->rawValue($row, $field);
            }
        }

        return $flags + OldRowChecker::markOldRows($createdAts, $renewalCreatedAt, $matchToParent($values));
    }

    /**
     * @param  array<int|string, object>  $rows
     * @param  array<int|string, bool>  $flags
     */
    protected function setFlags(array $rows, array $flags): void
    {
        foreach ($rows as $key => $row) {
            if (! is_object($row)) {
                continue;
            }
            $isOld = (bool) ($flags[$key] ?? false);
            $row->is_old_row = $isOld;
        }
    }

    /**
     * Stored DB value (no cast / no date serialisation) for models, plain property for other objects.
     */
    protected function rawValue($row, string $field): mixed
    {
        if ($row instanceof Model) {
            return $row->getRawOriginal($field) ?? $row->getAttributes()[$field] ?? null;
        }
        if (is_object($row)) {
            return $row->{$field} ?? null;
        }
        if (is_array($row)) {
            return $row[$field] ?? null;
        }

        return null;
    }

    /**
     * @param  iterable<object>  $rows
     * @return array<int|string, object>
     */
    protected function asArray(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $key => $row) {
            $out[$key] = $row;
        }

        return $out;
    }
}
