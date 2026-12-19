<?php

namespace App\Services\Admin;

use App\Models\Admin\LicenceCategory;
use App\Models\Admin\StaffAssigned;
use App\Services\Competency\CompetencyAdminQueryService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "In Progress" applications for the admin In Progress page.
 *
 * The three sources and filters are the same as the "In Progress" block of
 * LoginController::dashboard, so both pages list the same applications. Secretary,
 * President and Superadmin see every row; other staff only rows for the forms
 * assigned to them.
 */
class InProgressApplicationsService
{
    private const PRIVILEGED_STAFF_NAMES = ['Secretary', 'President'];

    private const SUPERADMIN_ROLE_CODE = 'SUPADMIN';

    public function __construct(private CompetencyAdminQueryService $ccAdminQuery) {}

    /**
     * Rows: see allInProgress().
     */
    public function forStaff($staff): Collection
    {
        if (! $staff) {
            return collect();
        }

        if ($this->seesAll($staff)) {
            return $this->allInProgress();
        }

        $allowedCodes = $this->assignedFormCodes($staff);
        if ($allowedCodes === []) {
            return collect();
        }

        return $this->allInProgress()
            ->filter(fn ($row) => in_array($this->normalizeCode($row->form_name ?? ''), $allowedCodes, true))
            ->values();
    }

    public function seesAll($staff): bool
    {
        if (in_array($staff->name ?? '', self::PRIVILEGED_STAFF_NAMES, true)) {
            return true;
        }

        $roleCode = $staff->role_code ?? optional($staff->role)->role_code ?? null;

        return $roleCode === self::SUPERADMIN_ROLE_CODE;
    }

    /**
     * Same three sources and filters as the "In Progress" block of
     * LoginController::dashboard, plus the return-related columns the page reads.
     *
     * Every row has: application_id, form_name, created_at, updated_at, processed_by,
     * status, return_flag, application_status, has_return_history, latest_forward_role_name.
     *
     * - return_flag / application_status: only ccl_forma_meta (Form A) has these
     *   columns (set by ApplicationController::returntoapplicantForma); NULL elsewhere.
     * - has_return_history: the app was ever returned to the applicant. Competency
     *   and legacy: a 'QU' row in the workflow table (same rule as the supervisor
     *   queues). Form A: a 'RET' row in tnelb_workflow_a.
     * - latest_forward_role_name: no established source yet, so NULL (the view
     *   falls back to processed_by, as on the dashboard).
     */
    public function allInProgress(): Collection
    {
        $inprogressFromCc = $this->ccAdminQuery->inProgressFromCcMetaWithReturnInfo();
        $inprogressFromLegacy = DB::table('tnelb_application_tbl as ta')
            ->leftJoin('mst_licences as f', 'ta.form_id', '=', 'f.id')
            ->whereNotIn('ta.form_name', ['S', 'W', 'WH', 'P'])
            ->whereIn('ta.status', ['F', 'RF', 'QU'])
            ->whereIn('ta.payment_status', ['payment', 'paid'])
            ->select(
                'ta.application_id',
                DB::raw('COALESCE(f.form_code, ta.form_name) as form_name'),
                'ta.created_at',
                'ta.updated_at',
                'ta.processed_by',
                DB::raw('ta.status as status'),
                // tnelb_application_tbl has no return_flag / application_status columns.
                DB::raw('NULL as return_flag'),
                DB::raw('NULL as application_status'),
                DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow tw WHERE tw.application_id = ta.application_id AND tw.appl_status = 'QU') AS has_return_history"),
                DB::raw('NULL as latest_forward_role_name')
            )
            ->orderByDesc('ta.updated_at')
            ->get();
        $inprogressFromEa = DB::table('ccl_forma_meta as ea')
            ->whereIn('ea.application_status', ['F', 'RF', 'QU'])
            ->whereIn('ea.payment_status', ['payment', 'paid'])
            ->select(
                'ea.application_id',
                'ea.form_name',
                'ea.created_at',
                'ea.updated_at',
                'ea.processed_by',
                DB::raw('ea.application_status as status'),
                'ea.return_flag',
                'ea.application_status',
                DB::raw("EXISTS (SELECT 1 FROM tnelb_workflow_a twa WHERE twa.application_id = ea.application_id AND TRIM(twa.appl_status) = 'RET') AS has_return_history"),
                DB::raw('NULL as latest_forward_role_name')
            )
            ->orderByDesc('ea.updated_at')
            ->get();

        return $inprogressFromCc
            ->merge($inprogressFromLegacy)
            ->merge($inprogressFromEa)
            ->sortByDesc('updated_at')
            ->values();
    }

    /**
     * Upper-cased, trimmed form codes the staff member may see.
     *
     * Uses mst_licences.form_code (S, W, WH, P, A, B, SA, SB, ...), which is what
     * the rows' form_name holds. For contractor licences the cert_licence_code
     * (EA, EB, ESA, ESB) is also accepted; it is NOT accepted for competency
     * licences because their cert codes (C, B, H) collide with form codes
     * (B is Form W's cert code and also the Form EB form code).
     *
     * @return array<int, string>
     */
    public function assignedFormCodes($staff): array
    {
        $licenceIds = $this->assignedLicenceIds($staff);
        if ($licenceIds === []) {
            return [];
        }

        $licences = DB::table('mst_licences as f')
            ->whereIn('f.id', $licenceIds)
            ->select('f.id', 'f.form_code', 'f.cert_licence_code', 'f.licence_name', 'f.category_id')
            ->get();

        $contractorCategoryIds = LicenceCategory::whereRaw('LOWER(category_name) LIKE ?', ['%contractor%'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $codes = [];
        foreach ($licences as $lic) {
            $codes[] = $this->normalizeCode($lic->form_code ?? '');

            $isContractor = $contractorCategoryIds !== []
                ? in_array((int) ($lic->category_id ?? 0), $contractorCategoryIds, true)
                : stripos($lic->licence_name ?? '', 'contractor') !== false;

            if ($isContractor) {
                $codes[] = $this->normalizeCode($lic->cert_licence_code ?? '');
            }
        }

        return array_values(array_unique(array_filter($codes, fn ($code) => $code !== '')));
    }

    /**
     * Assigned mst_licences ids, same rule as LoginController::dashboard.
     *
     * @return array<int, int>
     */
    public function assignedLicenceIds($staff): array
    {
        $assignedFormsQuery = StaffAssigned::where('user_id', $staff->id)
            ->where('is_active', 1)
            ->whereIn('form_type', ['N', 'R', 'D']);

        if (DB::getDriverName() === 'pgsql') {
            $assignedFormsQuery->whereRaw("jsonb_array_length(COALESCE(form_id, '[]'::jsonb)) > 0");
        } else {
            $assignedFormsQuery->whereRaw('JSON_LENGTH(form_id) > 0');
        }

        return $assignedFormsQuery->get(['form_id', 'form_type'])
            ->pluck('form_id')
            ->flatten()
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeCode($code): string
    {
        return strtoupper(trim((string) $code));
    }
}
