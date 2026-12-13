<?php

namespace App\Services\Competency;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Unmaps a certificate holder from the contractor when an alteration changes the experience row that ties
 * them to that contractor.
 *
 * The tie is the till-date (currently working) experience row of type electrical_contractor in the OLD
 * application. If the alteration changes that row in any way (or drops it), the holder is removed from the
 * contractor's staff list: cl_staff_tbl.staff_status = 'D', and the contractor's licence is marked
 * temporarily stopped (cl_forma_lic.lic_status = 'D') when the last active QC is relieved.
 */
class AlterationContractorUnmapService
{
    private const EMP_TYPE_CONTRACTOR = 'electrical_contractor';

    /** Experience columns compared once the old and new rows have been matched. */
    private const COMPARED_COLUMNS = [
        'to_date',
        'work_to_till_date',
        'total_y',
        'total_m',
        'total_d',
        'total_exp',
        'designation',
        'org_address',
        'nature_work',
        'voltage_level',
        'transformer_kva',
    ];

    public function __construct(
        protected CompetencyMetaService $metaService,
        protected CompetencyCertificateService $certificateService,
        protected CompetencyApplicationService $applicationService
    ) {}

    /**
     * Describe the unmap an alteration approval would cause, or null when nothing has to be unmapped.
     *
     * @return array{
     *     certificate_no: string, staff_name: ?string, staff_category: ?string, contractor_name: ?string,
     *     license_number: string, forma_application_id: string, changes: list<string>
     * }|null
     */
    public function detect(string $alterationApplicationId): ?array
    {
        $alterationApplicationId = trim($alterationApplicationId);
        $alteration = $this->metaRow($alterationApplicationId);
        if (! $alteration || strtoupper(trim((string) ($alteration->appl_type ?? ''))) !== 'A') {
            return null;
        }

        $parentId = trim((string) ($alteration->old_application ?? ''));
        if ($parentId === '') {
            return null;
        }

        $certificateNo = $this->issuedCertificateNumber($parentId, (string) ($alteration->form_name ?? ''));
        if ($certificateNo === null) {
            return null;
        }

        $mapping = $this->applicationService->contractorMappingsForCertificates([$certificateNo])[$certificateNo] ?? null;
        if (! $mapping || $mapping->staff_deactivated) {
            return null; // not mapped to a contractor (or already removed): nothing to unmap
        }

        $oldRows = $this->tillDateContractorRows($parentId);
        if ($oldRows->isEmpty()) {
            return null; // the old application has no current electrical-contractor job
        }

        $newRows = DB::table('cc_exp')->where('application_id', $alterationApplicationId)->get();

        $changes = [];
        foreach ($oldRows as $old) {
            $new = $newRows->first(fn ($row) => $this->rowKey($row) === $this->rowKey($old));
            if (! $new) {
                $changes[] = 'Contractor experience at '.trim((string) $old->org_name).' is missing from the alteration';

                continue;
            }
            foreach (self::COMPARED_COLUMNS as $column) {
                if ($this->normalise($old->{$column} ?? null) !== $this->normalise($new->{$column} ?? null)) {
                    $changes[] = trim((string) $old->org_name).': '.$column.' changed';
                }
            }
        }

        if ($changes === []) {
            return null;
        }

        return [
            'certificate_no' => $certificateNo,
            'staff_name' => $mapping->staff_name ?? null,
            'staff_category' => $mapping->staff_category ?? null,
            'contractor_name' => $mapping->contractor_name ?? null,
            'license_number' => (string) $mapping->license_number,
            'forma_application_id' => (string) $mapping->forma_application_id,
            'changes' => $changes,
        ];
    }

    /**
     * Remove the holder from the contractor. Call inside the approval transaction.
     *
     * @param  array  $detected  result of detect()
     * @return array{staff_rows: int, licence_stopped: bool}
     */
    public function apply(array $detected, ?string $approvedBy = null): array
    {
        $now = now();

        $staffRows = DB::table('cl_staff_tbl')
            ->where('staff_cc_no', $detected['certificate_no'])
            ->where('application_id', $detected['forma_application_id'])
            ->whereRaw("TRIM(staff_status) = 'A'")
            ->update(['staff_status' => 'D', 'updated_at' => $now]);

        // The licence stops only when the relieved staff was a QC and no other active QC is left.
        $licenceStopped = false;
        if (strtoupper(trim((string) ($detected['staff_category'] ?? ''))) === 'QC') {
            $activeQc = DB::table('cl_staff_tbl')
                ->where('application_id', $detected['forma_application_id'])
                ->whereRaw("TRIM(staff_category) = 'QC'")
                ->whereRaw("TRIM(staff_status) = 'A'")
                ->where('staff_flag', '1')
                ->count();

            if ($activeQc === 0) {
                $latestLicenceId = DB::table('cl_forma_lic')
                    ->where('license_number', $detected['license_number'])
                    ->orderByDesc('id')
                    ->value('id');
                if ($latestLicenceId) {
                    DB::table('cl_forma_lic')->where('id', $latestLicenceId)->update(['lic_status' => 'D', 'updated_at' => $now]);
                    $licenceStopped = true;
                }
            }
        }

        Log::info('Certificate holder unmapped from contractor on alteration approval', [
            'certificate_no' => $detected['certificate_no'],
            'license_number' => $detected['license_number'],
            'forma_application_id' => $detected['forma_application_id'],
            'staff_rows' => $staffRows,
            'licence_stopped' => $licenceStopped,
            'changes' => $detected['changes'],
            'approved_by' => $approvedBy,
        ]);

        return ['staff_rows' => $staffRows, 'licence_stopped' => $licenceStopped];
    }

    private function metaRow(string $applicationId): ?object
    {
        $table = $this->metaService->metaTableForApplicationId($applicationId);

        return $table ? DB::table($table)->where('application_id', $applicationId)->first() : null;
    }

    /** Certificate number issued for this application, or for the nearest earlier application in its chain. */
    private function issuedCertificateNumber(string $applicationId, string $formName): ?string
    {
        $seen = [];
        $id = $applicationId;
        while ($id !== '' && ! isset($seen[$id])) {
            $seen[$id] = true;
            $number = trim((string) ($this->certificateService->asLicenseDetails($id, $formName)->license_number ?? ''));
            if ($number !== '') {
                return $number;
            }
            $id = trim((string) ($this->metaRow($id)->old_application ?? ''));
        }

        return null;
    }

    /** Till-date (currently working) electrical-contractor experience rows of an application. */
    private function tillDateContractorRows(string $applicationId): Collection
    {
        return DB::table('cc_exp')
            ->where('application_id', $applicationId)
            ->whereRaw('LOWER(TRIM(emp_type)) = ?', [self::EMP_TYPE_CONTRACTOR])
            ->where(function ($query) {
                $query->where('work_to_till_date', 1)
                    ->orWhere(fn ($q) => $q->whereNotNull('from_date')->whereNull('to_date'));
            })
            ->get();
    }

    /** Identity of an experience row across the old application and the alteration snapshot. */
    private function rowKey(object $row): string
    {
        return implode('|', [
            strtolower(trim((string) ($row->emp_type ?? ''))),
            strtolower(preg_replace('/\s+/', ' ', trim((string) ($row->org_name ?? '')))),
            substr((string) ($row->from_date ?? ''), 0, 10),
            strtolower(trim((string) ($row->emp_cate ?? ''))),
        ]);
    }

    /** Dates, numbers and text compare equal regardless of formatting (2026-12-09 00:00:00, 2.90 vs 2.9). */
    private function normalise(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $text = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $text)) {
            return substr($text, 0, 10);
        }
        if (is_numeric($text)) {
            return (string) (float) $text;
        }

        return strtolower(preg_replace('/\s+/', ' ', $text));
    }
}
