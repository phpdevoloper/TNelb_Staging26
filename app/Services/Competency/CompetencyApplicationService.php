<?php



namespace App\Services\Competency;



use App\Models\CC_Proof_doc;

use App\Models\Competency\CC_CompetencyMeta;

use App\Services\FormS\FormSAlterationService;

use App\Services\FormS\FormSApplicationWorkflowService;

use App\Services\FormS\FormSProofDocumentService;

use Illuminate\Support\Facades\DB;



/**

 * Resolve competency application master rows from per-form meta tables:

 * cc_form_s_meta, cc_form_w_meta, cc_form_wh_meta, cc_form_p_meta.

 */

class CompetencyApplicationService

{

    /** @var list<string> */

    public const CC_META_FORM_CODES = ['S', 'W', 'WH', 'P'];



    public function __construct(

        protected CompetencyWorkflowService $workflowService,

        protected CompetencyMetaService $metaService

    ) {}



    public function supportsCcMetaForm(?string $formName): bool

    {

        return $this->metaService->supportsForm($formName);

    }



    public function findMeta(string $applicationId): ?CC_CompetencyMeta

    {

        return $this->metaService->findModel(trim($applicationId));

    }



    public function isCcMetaFormId(int $formId): bool

    {

        return app(CompetencyAdminQueryService::class)->isCcMetaFormId($formId);

    }



    public function findLegacy(string $applicationId): ?object

    {

        $legacy = DB::table('cc_form_s_meta')->where('application_id', trim($applicationId))->first();

        if ($legacy && in_array(strtoupper(trim((string) ($legacy->form_name ?? ''))), self::CC_META_FORM_CODES, true)) {

            return null;

        }



        return $legacy;

    }



    /**
     * All competency applications (S, W, WH, P) submitted by the same login_id.
     * login_id maps 1:1 to the registered mobile number.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function applicationHistoryForLogin(string $loginId, ?string $currentApplicationId = null): \Illuminate\Support\Collection
    {
        $loginId = trim($loginId);
        if ($loginId === '') {
            return collect();
        }

        // Only trust a login_id that resolves to a registered mobile; junk values such as '0'
        // are shared by unrelated applicants. Some legacy rows stored the mobile number itself
        // as login_id, so match on both.
        $mobile = \App\Models\TnelbRegister::getMobileNo($loginId);
        if (! $mobile) {
            return collect();
        }
        $loginIds = array_values(array_unique([$loginId, $mobile]));

        $rows = collect();
        foreach ($this->metaService->allMetaTables() as $table) {
            $rows = $rows->merge(
                DB::table("{$table} as ta")
                    ->leftJoin('cc_payments as p', 'p.application_id', '=', 'ta.application_id')
                    ->whereIn('ta.login_id', $loginIds)
                    ->select([
                        'ta.application_id',
                        'ta.form_name',
                        'ta.appl_type',
                        DB::raw("NULLIF(TRIM(ta.old_application), '') as old_application"),
                        DB::raw('TRIM(ta.app_status) as app_status'),
                        DB::raw('TRIM(ta.payment_status) as payment_status'),
                        'ta.submitted_date',
                        'ta.created_at',
                        'p.amount_paid',
                    ])
                    ->get()
            );
        }

        // Form A (ccl_forma_meta) and Form B (tnelb_eb_applications) use their own tables/columns.
        foreach (['ccl_forma_meta' => 'admin.applicants_detail_forma', 'tnelb_eb_applications' => 'admin.applicants_detail_formb'] as $table => $route) {
            $abRows = DB::table("{$table} as ta")
                ->leftJoin('payments as p', 'p.application_id', '=', 'ta.application_id')
                ->whereIn('ta.login_id', $loginIds)
                ->select([
                    'ta.application_id',
                    'ta.form_name',
                    DB::raw('TRIM(ta.appl_type) as appl_type'),
                    $table === 'ccl_forma_meta' ? DB::raw("NULLIF(TRIM(ta.old_application), '') as old_application") : DB::raw('NULL as old_application'),
                    DB::raw('TRIM(ta.application_status) as app_status'),
                    DB::raw('TRIM(ta.payment_status) as payment_status'),
                    $table === 'ccl_forma_meta' ? 'ta.dt_submit as submitted_date' : DB::raw('NULL as submitted_date'),
                    'ta.created_at',
                    'p.amount as amount_paid',
                ])
                ->get()
                ->unique('application_id')
                ->each(fn ($row) => $row->detail_route = $route);

            $rows = $rows->merge($abRows);
        }

        $rows = $this->attachContractorMapping(
            $this->attachAlterationParentCertificate($this->attachIssuedCertificates($rows))
        );

        $current = trim((string) $currentApplicationId);

        return $rows
            ->reject(fn ($row) => $row->application_id !== $current
                && (strtoupper((string) $row->app_status) === 'D' || strtolower((string) $row->payment_status) === 'draft'))
            ->map(function ($row) use ($current) {
                $row->detail_route ??= 'admin.applicants_detail';

                // code => [label, bucket, badge class]; mirrors the status map in LoginController.
                [$row->status_label, $row->status_group, $row->status_class] = match (strtoupper((string) $row->app_status)) {
                    'A' => ['Approved', 'approved', 'success'],
                    'P' => ['Submitted', 'process', 'primary'],
                    'F' => ['In progress', 'process', 'primary'],
                    'RE' => ['Resubmitted', 'process', 'info'],
                    'QU', 'RET' => ['Returned', 'process', 'warning'],
                    'RJ' => ['Rejected', 'rejected', 'danger'],
                    default => [($row->app_status ?: '—'), 'process', 'secondary'],
                };
                $row->is_current = $current !== '' && $row->application_id === $current;

                return $row;
            })
            ->sortByDesc(fn ($row) => $row->created_at ?? '')
            ->values();
    }

    /**
     * Add cert_no / cert_valid_from / cert_valid_to to approved rows from the issued-certificate
     * tables (S, W, WH, P => cc_*_cert, A => cl_forma_lic). Latest issue wins per application.
     */
    private function attachIssuedCertificates(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $sources = [
            'S' => ['cc_forms_cert', 'certificate_no'],
            'W' => ['cc_form_w_cert', 'certificate_no'],
            'WH' => ['cc_form_wh_cert', 'certificate_no'],
            'P' => ['cc_form_p_cert', 'certificate_no'],
            'A' => ['cl_forma_lic', 'license_number'],
        ];

        $certs = [];
        foreach ($sources as $form => [$table, $numberColumn]) {
            $ids = $rows
                ->filter(fn ($r) => strtoupper(trim((string) $r->form_name)) === $form && strtoupper((string) $r->app_status) === 'A')
                ->pluck('application_id')
                ->all();
            if (! $ids) {
                continue;
            }

            foreach (DB::table($table)->whereIn('application_id', $ids)->orderBy('created_at')->get(['application_id', "{$numberColumn} as number", 'dateof_issue', 'valid_from', 'valid_to']) as $c) {
                $certs[$c->application_id] = $c; // later rows overwrite earlier ones
            }
        }

        return $rows->map(function ($row) use ($certs) {
            $c = $certs[$row->application_id] ?? null;
            $row->cert_no = $c->number ?? null;
            $row->cert_issued = $c->dateof_issue ?? null;
            $row->cert_valid_from = $c->valid_from ?? null;
            $row->cert_valid_to = $c->valid_to ?? null;

            return $row;
        });
    }

    /**
     * Certificate / licence number of the application an alteration changes (old_application),
     * as $row->old_cert_no. Looked up in the issued-certificate tables, even when the parent is
     * not part of this history.
     */
    private function attachAlterationParentCertificate(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $sources = [
            'S' => ['cc_forms_cert', 'certificate_no'],
            'W' => ['cc_form_w_cert', 'certificate_no'],
            'WH' => ['cc_form_wh_cert', 'certificate_no'],
            'P' => ['cc_form_p_cert', 'certificate_no'],
            'A' => ['cl_forma_lic', 'license_number'],
        ];

        $numbers = [];
        foreach ($sources as $form => [$table, $numberColumn]) {
            $ids = $rows
                ->filter(fn ($r) => strtoupper(trim((string) $r->form_name)) === $form && ! empty($r->old_application))
                ->pluck('old_application')->unique()->values()->all();
            if (! $ids) {
                continue;
            }
            foreach (DB::table($table)->whereIn('application_id', $ids)->orderBy('created_at')->get(['application_id', "{$numberColumn} as number"]) as $c) {
                $numbers[$c->application_id] = $c->number;
            }
        }

        $memo = [];
        $findCert = function (string $form, string $applicationId) use ($sources, &$memo) {
            $key = $form . '|' . $applicationId;
            if (! array_key_exists($key, $memo)) {
                [$table, $numberColumn] = $sources[$form];
                $memo[$key] = DB::table($table)->where('application_id', $applicationId)->orderByDesc('created_at')->value($numberColumn) ?: null;
            }

            return $memo[$key];
        };

        return $rows->map(function ($row) use ($numbers, $sources, $findCert) {
            $row->old_cert_no = ! empty($row->old_application) ? ($numbers[$row->old_application] ?? null) : null;

            // A renewal / alteration that has no certificate of its own yet is judged on the certificate of
            // the application it renews or alters; walk up the old_application chain (max 5 hops).
            $row->basis_cert_no = null;
            $row->basis_application_id = null;
            $form = strtoupper(trim((string) $row->form_name));
            if (empty($row->cert_no) && isset($sources[$form]) && in_array(strtoupper(trim((string) $row->appl_type)), ['R', 'A'], true)) {
                $metaTable = $form === 'A' ? 'ccl_forma_meta' : $this->metaService->tableForForm($form);
                $id = (string) ($row->old_application ?? '');
                for ($hop = 0; $hop < 5 && $id !== ''; $hop++) {
                    $cert = $findCert($form, $id);
                    if ($cert) {
                        $row->basis_cert_no = $cert;
                        $row->basis_application_id = $id;
                        break;
                    }
                    $id = (string) (DB::table($metaTable)->where('application_id', $id)->value('old_application') ?? '');
                    $id = trim($id);
                }
            }

            return $row;
        });
    }

    /**
     * Contractor licence each certificate number is currently attached to, keyed by certificate number.
     * cl_staff_tbl.staff_cc_no -> staff row's Form A application (ccl_forma_meta) -> issued licence (cl_forma_lic).
     *
     * @param  list<string>  $certNos
     * @return array<string, object>
     */
    public function contractorMappingsForCertificates(array $certNos): array
    {
        // staff_status: A = active with the contractor, D = deactivated. Every Form A application keeps its
        // own copy of the staff list, so the LATEST A/D row per (certificate, contractor) is what counts.
        $found = DB::table('cl_staff_tbl as st')
            ->join('ccl_forma_meta as fa', 'fa.application_id', '=', 'st.application_id')
            ->join('cl_forma_lic as l', 'l.application_id', '=', 'fa.application_id')
            ->whereIn('st.staff_cc_no', $certNos)
            ->whereRaw("TRIM(st.staff_status) IN ('A', 'D')")
            ->whereRaw("TRIM(fa.application_status) = 'A'")
            ->orderBy('st.updated_at')
            ->orderBy('st.id')
            ->get([
                'st.staff_cc_no',
                'st.staff_category',
                'st.staff_name',
                DB::raw('TRIM(st.staff_status) as staff_status'),
                'fa.application_id as forma_application_id',
                'fa.applicant_name as contractor_name',
                'fa.login_id as contractor_login',
                'l.license_number',
                'l.valid_from',
                'l.valid_to',
            ]);

        // Latest status per certificate + contractor login.
        $latest = [];
        foreach ($found as $f) {
            $latest[$f->staff_cc_no . '|' . $f->contractor_login] = $f->staff_status;
        }

        // Active contractors win; deactivated ones are only a fallback. Within a group the latest valid_to wins.
        $best = [];
        foreach ($found as $f) {
            if (($latest[$f->staff_cc_no . '|' . $f->contractor_login] ?? null) !== $f->staff_status) {
                continue; // superseded by a later row for the same contractor
            }
            $f->staff_deactivated = $f->staff_status === 'D';
            $cur = $best[$f->staff_cc_no] ?? null;
            if (! $cur
                || ($cur->staff_deactivated && ! $f->staff_deactivated)
                || ($cur->staff_deactivated === $f->staff_deactivated && (string) $f->valid_to >= (string) $cur->valid_to)) {
                $best[$f->staff_cc_no] = $f;
            }
        }
        return $best;
    }

    /**
     * Contractor licence each issued certificate is currently attached to.
     * cl_staff_tbl.staff_cc_no (certificate no.) -> staff row's Form A application (ccl_forma_meta)
     * -> issued licence (cl_forma_lic). Only approved staff rows (staff_status = A), approved Form A
     * applications and issued licences count; the licence with the latest valid_to date wins.
     * staff_status A = active with the contractor, D = deactivated; the latest A/D row per contractor decides,
     * and a deactivated link is returned (staff_deactivated = true) only when no active one exists.
     * Sets $row->contractor (object|null) on every row that has a certificate number.
     */
    private function attachContractorMapping(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        $certNos = $rows
            ->filter(fn ($r) => strtoupper(trim((string) $r->form_name)) !== 'A')
            ->map(fn ($r) => $r->cert_no ?: $r->basis_cert_no)
            ->filter()->unique()->values()->all();

        $map = $certNos ? $this->contractorMappingsForCertificates($certNos) : [];

        return $rows->map(function ($row) use ($map) {
            $effective = $row->cert_no ?: ($row->basis_cert_no ?? null);
            $row->contractor = ($effective && strtoupper(trim((string) $row->form_name)) !== 'A') ? ($map[$effective] ?? null) : null;

            return $row;
        });
    }

    /** @deprecated Prefer findMeta(); kept for legacy tnelb_form_p fallback. */

    public function findFormP(string $applicationId): ?object

    {

        $applicationId = trim($applicationId);

        $fromCc = DB::table('cc_form_p_meta')->where('application_id', $applicationId)->first();

        if ($fromCc) {

            return $fromCc;

        }



        return DB::table('tnelb_form_p')->where('application_id', $applicationId)->first();

    }



    public function findApplicantWithPayment(string $applicationId): ?object

    {

        $applicationId = trim($applicationId);

        if ($applicationId === '') {

            return null;

        }



        $metaTable = $this->metaService->metaTableForApplicationId($applicationId);

        if ($metaTable) {

            $row = $this->findApplicantRowWithPayment("{$metaTable} as ta", $applicationId);

            if ($row) {

                $meta = $this->findMeta($applicationId);

                $masterApplicationId = $applicationId;
                if ($meta) {
                    $masterApplicationId = (string) app(FormSApplicationWorkflowService::class)
                        ->masterApplication($meta)
                        ->application_id;
                }

                return $this->enrichCcMetaProofFields(
                    $this->normalizeMetaRowForAdmin($row, $metaTable, $applicationId),
                    $masterApplicationId
                );

            }

        }



        $legacy = $this->findApplicantRowWithPayment('cc_form_s_meta as ta', $applicationId, function ($query) {

            $query->whereNotIn('ta.form_name', self::CC_META_FORM_CODES);

        });

        if ($legacy) {

            return $this->normalizeMetaRowForAdmin($legacy, 'cc_form_s_meta', $applicationId);

        }



        $formP = $this->findApplicantRowWithPayment('tnelb_form_p as ta', $applicationId);

        if ($formP) {

            return $this->enrichCcMetaProofFields(
                $this->normalizeFormPRowForAdmin($formP, $applicationId),
                $applicationId
            );

        }



        return null;

    }



    /**

     * Join applicant row with payments without clobbering ta.application_id when payment is missing.

     */

    private function findApplicantRowWithPayment(string $table, string $applicationId, ?callable $extraFilter = null): ?object

    {
 

        $query = DB::table($table)

            ->leftJoin('cc_payments as p', 'p.application_id', '=', 'ta.application_id')

            ->where('ta.application_id', $applicationId);



        if ($extraFilter) {

            $extraFilter($query);

        }



        $row = $query->select([

            DB::raw('ta.*'),

            'p.transaction_id',

            'p.payment_status as gateway_payment_status',

            'p.amount_paid as amount',

            'p.payment_mode',

            'p.late_fee',

            'p.late_months',

            'p.transaction_date',

            'p.application_fee',

        ])->first();



        if ($row) {

            $row->application_id = $applicationId;

        }



        return $row;

    }



    public function normalizeMetaRowForAdmin(object $row, ?string $metaTable = null, ?string $applicationId = null): object

    {

        $applicationId = trim((string) ($applicationId ?? $row->application_id ?? ''));

        if ($applicationId !== '') {

            $row->application_id = $applicationId;

        }

        $metaTable ??= $this->metaService->metaTableForApplicationId($applicationId)

            ?? 'cc_form_s_meta';



        $row->_application_source = $metaTable;

        $row->id = $row->id ?? $row->app_id ?? null;

        $row->status = $row->status ?? $row->app_status ?? null;

        $row->license_name = $row->license_name ?? $row->certificate_name ?? null;

        $row->applicants_address = $row->applicants_address ?? $row->applicant_address ?? null;

        $row->previously_number = $row->previously_number ?? $row->previous_scc_no ?? null;

        $row->previously_valid_to = $row->previously_valid_to ?? $row->scc_to_date ?? null;

        $row->certificate_no = $row->certificate_no ?? $row->wcc_no ?? null;

        $row->certificate_date = $row->certificate_date ?? $row->wcc_to ?? null;

        $row->previously_issue_date = $row->previously_issue_date ?? $row->first_issue_date ?? null;

        $row->previously_valid_from = $row->previously_valid_from ?? $row->scc_from_date ?? null;

        $row->admincverify = $row->admincverify ?? null;

        $row->adminlverify = $row->adminlverify ?? null;



        return $row;

    }



    private function enrichCcMetaProofFields(object $applicationDetails, string $masterApplicationId): object
    {
        $currentId = trim((string) ($applicationDetails->application_id ?? ''));
        $masterApplicationId = trim($masterApplicationId);
        $applicationIds = array_values(array_unique(array_filter(
            [$masterApplicationId, $currentId],
            static fn ($id) => $id !== ''
        )));

        if ($applicationIds === []) {
            return $applicationDetails;
        }

        $proofRows = CC_Proof_doc::whereIn('application_id', $applicationIds)->get();
        $proofRows = $proofRows->sortBy(function ($proof) use ($currentId) {
            return trim((string) ($proof->application_id ?? '')) === $currentId ? 1 : 0;
        })->values();

        foreach ($proofRows as $proof) {
            $proofType = strtolower((string) ($proof->proof_type ?? ''));
            $proofName = strtoupper((string) ($proof->proof_name ?? ''));
            $isPan = $proofType === 'pan' || $proofName === FormSProofDocumentService::PROOF_PAN;

            if ($isPan) {
                if (! empty($proof->proof_no)) {
                    $applicationDetails->pancard = $proof->proof_no;
                }
                if (! empty($proof->proof_doc)) {
                    $applicationDetails->pan_doc = $proof->proof_doc;
                    $applicationDetails->pancard_doc = $proof->proof_doc;
                }
            }
        }

        $proofService = app(FormSProofDocumentService::class);
        $panPath = $this->firstExistingProofPath($proofService, $applicationIds, FormSProofDocumentService::PROOF_PAN);
        if ($panPath) {
            $applicationDetails->pan_doc = $panPath;
            $applicationDetails->pancard_doc = $panPath;
        }

        return $applicationDetails;
    }

    /**
     * Prefer the current application file (resubmit/renewal child), then the parent.
     *
     * @param  list<string>  $applicationIds
     */
    private function firstExistingProofPath(FormSProofDocumentService $proofService, array $applicationIds, string $proofName): ?string
    {
        $orderedIds = array_reverse($applicationIds);
        foreach ($orderedIds as $applicationId) {
            $path = $proofService->resolveProofPath($applicationId, $proofName);
            if (! empty($path)) {
                return $path;
            }
        }

        return null;
    }



    public function normalizeFormPRowForAdmin(object $row, ?string $applicationId = null): object

    {

        $applicationId = trim((string) ($applicationId ?? $row->application_id ?? ''));

        if ($applicationId !== '') {

            $row->application_id = $applicationId;

        }

        $row->_application_source = 'cc_form_p_meta';

        $row->form_name = $row->form_name ?? 'P';

        $row->status = $row->status ?? $row->app_status ?? null;

        $row->license_name = $row->license_name ?? $row->certificate_name ?? null;

        $row->applicants_address = $row->applicants_address ?? $row->applicant_address ?? null;

        $row->admincverify = $row->admincverify ?? null;

        $row->adminlverify = $row->adminlverify ?? null;



        return $row;

    }



    public function applicationStatus(object $application): ?string

    {

        return $application->status

            ?? $application->app_status

            ?? null;

    }



    public function formName(object $application): string

    {

        return strtoupper(trim((string) ($application->form_name ?? '')));

    }



    public function usesCcWorkflow(object $application): bool

    {

        $source = (string) ($application->_application_source ?? $application->_approval_source ?? '');



        if (in_array($source, $this->metaService->allMetaTables(), true)) {

            return $this->workflowService->supportsForm($this->formName($application));

        }



        if ($source === 'tnelb_form_p' || $source === 'cc_form_p_meta') {

            return true;

        }



        return false;

    }



    public function resolveWorkflowTable(string $applicationId, ?object $application = null): string

    {

        $application ??= $this->findApplicantWithPayment($applicationId);

        if ($application && $this->usesCcWorkflow($application)) {

            return $this->workflowService->tableForForm($this->formName($application));

        }



        return 'cc_workflow_forms';

    }



    public function resolveMetaTable(string $applicationId, ?object $application = null): string

    {

        $application ??= $this->findApplicantWithPayment($applicationId);

        $source = (string) ($application->_application_source ?? '');



        if (in_array($source, $this->metaService->allMetaTables(), true)) {

            return $source;

        }



        if ($source === 'tnelb_form_p') {

            return 'cc_form_p_meta';

        }



        $table = $this->metaService->metaTableForApplicationId(trim($applicationId));

        if ($table) {

            return $table;

        }



        return 'cc_form_s_meta';

    }



    /**

     * @param  array<string, mixed>  $fields

     */

    public function updateApplicationStatus(string $applicationId, array $fields): bool

    {

        $applicationId = trim($applicationId);

        if ($applicationId === '') {

            return false;

        }



        $metaTable = $this->metaService->metaTableForApplicationId($applicationId);

        if ($metaTable) {

            $update = [];

            if (isset($fields['status'])) {

                $update['app_status'] = $fields['status'];

            }

            if (isset($fields['app_status'])) {

                $update['app_status'] = $fields['app_status'];

            }

            if (isset($fields['processed_by'])) {

                $update['processed_by'] = $fields['processed_by'];

            }

            if (isset($fields['qc'])) {

                $update['qc'] = $fields['qc'];

            }

            if (isset($fields['qsc'])) {

                $update['qsc'] = $fields['qsc'];

            }

            $update['updated_at'] = $fields['updated_at'] ?? now();



            return DB::table($metaTable)->where('application_id', $applicationId)->update($update) > 0;

        }



        if ($this->findFormP($applicationId)) {

            $update = [];

            if (isset($fields['status'])) {

                $update['app_status'] = $fields['status'];

            }

            if (isset($fields['app_status'])) {

                $update['app_status'] = $fields['app_status'];

            }

            if (isset($fields['processed_by'])) {

                $update['processed_by'] = $fields['processed_by'];

            }

            $update['updated_at'] = $fields['updated_at'] ?? now();



            if (DB::table('cc_form_p_meta')->where('application_id', $applicationId)->exists()) {

                return DB::table('cc_form_p_meta')->where('application_id', $applicationId)->update($update) > 0;

            }



            return DB::table('tnelb_form_p')->where('application_id', $applicationId)->update($update) > 0;

        }



        $update = [];

        if (isset($fields['status'])) {

            $update['status'] = $fields['status'];

        }

        if (isset($fields['processed_by'])) {

            $update['processed_by'] = $fields['processed_by'];

        }

        if (isset($fields['qc'])) {

            $update['qc'] = $fields['qc'];

        }

        if (isset($fields['qsc'])) {

            $update['qsc'] = $fields['qsc'];

        }

        $update['updated_at'] = $fields['updated_at'] ?? now();



        return DB::table('cc_form_s_meta')->where('application_id', $applicationId)->update($update) > 0;

    }



    public function staffRoleCode(?string $staffName): string

    {

        return match ($staffName) {

            'President' => 'PR',

            'Secretary' => 'SE',

            'Supervisor', 'Supervisor2' => 'S',

            'Assistant Secretary' => 'A',

            default => 'A',

        };

    }



    public function resolveForwardStatus(string $staffName, object $application, ?object $formType = null): string

    {

        $applicantStatus = $this->applicationStatus($application);

        $isReturnedApplication = $applicantStatus === 'RE';



        return match ($staffName) {

            'President' => 'A',

            'Secretary' => ($formType->form_id ?? null) == 1 ? 'F' : 'A',

            'Supervisor', 'Supervisor2' => $isReturnedApplication ? 'RF' : 'F',

            'Assistant Secretary' => 'F',

            default => 'F',

        };

    }



    public function findFormId(string $applicationId): ?int

    {

        $meta = $this->findMeta($applicationId);

        if ($meta && $meta->form_id) {

            return (int) $meta->form_id;

        }



        $formP = $this->findFormP($applicationId);

        if ($formP) {

            return (int) ($formP->form_id ?? 6);

        }



        return null;

    }



    public function licensePdfApplication(string $applicationId): ?object

    {

        $applicationId = trim($applicationId);

        if ($applicationId === '') {

            return null;

        }



        $meta = $this->findMeta($applicationId);

        if ($meta) {

            $table = $this->metaService->tableForForm($meta->form_name ?? '');



            return $this->normalizeMetaRowForAdmin((object) $meta->toArray(), $table);

        }



        return DB::table('cc_form_s_meta')

            ->where('application_id', $applicationId)

            ->whereNotIn('form_name', self::CC_META_FORM_CODES)

            ->first() ?: null;

    }



    public function licensePdfApplicant(string $applicationId, ?object $application = null): ?object

    {

        $applicationId = trim($applicationId);

        $application ??= $this->licensePdfApplication($applicationId);

        if (! $application) {

            return null;

        }



        if ($this->findMeta($applicationId)) {

            $app = $this->findApplicantWithPayment($applicationId);

            if (! $app) {

                return null;

            }



            $cert = app(CompetencyCertificateService::class)->asLicenseDetails(

                $applicationId,

                $app->form_name ?? null

            );



            [$displayName, $displayAddress] = $this->latestSettledCertificateIdentity($applicationId, $app);

            return (object) [

                'application_id' => $applicationId,

                'name' => $displayName,

                'fathers_name' => $app->fathers_name ?? null,

                'applicants_address' => $displayAddress,

                'd_o_b' => $app->d_o_b ?? null,

                'age' => $app->age ?? null,

                'license_name' => $app->license_name ?? $app->certificate_name ?? null,

                'form_name' => $app->form_name ?? null,

                'license_number' => $cert->license_number ?? null,

                'issued_by' => $cert->issued_by ?? null,

                'issued_at' => $cert->issued_at ?? null,

                'issued_from' => $cert->valid_from ?? $cert->issued_from ?? null,

                'expires_at' => $cert->expires_at ?? null,

            ];

        }



        $app = DB::table('cc_form_s_meta')->where('application_id', $applicationId)->first();
        if (! $app) {
            return null;
        }

        $cert = app(CompetencyCertificateService::class)->asLicenseDetails(
            $applicationId,
            $app->form_name ?? null
        );

        [$displayName, $displayAddress] = $this->latestSettledCertificateIdentity($applicationId, $app);

        return (object) [
            'application_id' => $applicationId,
            'name' => $displayName,
            'fathers_name' => $app->fathers_name ?? null,
            'applicants_address' => $displayAddress,
            'd_o_b' => $app->d_o_b ?? null,
            'age' => $app->age ?? null,
            'license_name' => $app->license_name ?? $app->certificate_name ?? null,
            'form_name' => $app->form_name ?? null,
            'license_number' => $cert->license_number ?? null,
            'issued_by' => $cert->issued_by ?? null,
            'issued_at' => $cert->issued_at ?? null,
            'issued_from' => $cert->valid_from ?? $cert->issued_from ?? null,
            'expires_at' => $cert->expires_at ?? null,
        ];

    }

    /**
     * Certificate PDF is stored on the original application. Later approved
     * alterations keep the current name and address, so the licence shows those.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function latestSettledCertificateIdentity(string $applicationId, object $app): array
    {
        $name = $app->applicant_name ?? null;
        $address = $app->applicants_address ?? $app->applicant_address ?? null;

        $meta = $this->metaService->findModel($applicationId);
        $loginId = trim((string) ($meta->login_id ?? ''));
        if (! $meta || $loginId === '') {
            return [$name, $address];
        }

        $latest = app(FormSAlterationService::class)->latestSettledApplicationForCertificate($meta, $loginId);
        $latestName = trim((string) ($latest->applicant_name ?? ''));
        $latestAddress = trim((string) ($latest->applicant_address ?? $latest->applicants_address ?? ''));

        if ($latestName !== '') {
            $name = $latestName;
        }
        if ($latestAddress !== '') {
            $address = $latestAddress;
        }

        return [$name, $address];
    }

}

