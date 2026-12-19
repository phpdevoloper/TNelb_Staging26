<?php

namespace App\Http\Controllers;

use App\Models\Admin\FeesValidity;
use App\Models\admin\Tnelb_Newsboard as AdminTnelb_Newsboard;
use App\Models\Equipment_storetmp_A;
use Carbon\Carbon;
use App\Models\Login_Logs;
use App\Models\MstLicence;
use App\Models\Register;
use App\Models\Tnelb_banksolvency_a;
use App\Models\Tnelb_Newsboard;
use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\CompetencyMetaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

use App\Models\CC_checklist_applicant;
use App\Models\CC_Forms_cert;
use App\Models\PaymentTransactionModel;
use App\Models\Tnelb_sms_tbl;
use App\Services\SMSTemplateService;
use Illuminate\Support\Facades\Log;

use Illuminate\Support\Facades\Validator;

class LoginController extends BaseController
{


    protected $today;

    public function __construct()
    {
        parent::__construct();
        $this->today = now()->toDateString();
    }

    /**
     * Staff returned the application (QU) and applicant is still on payment draft — surface these first in lists.
     */
    private function isReturnedQueryDraftRow(object $row): bool
    {
        $st = $this->normalizeWorkflowStatus($row->status ?? $row->application_status ?? $row->app_status ?? '');
        $ps = strtolower(trim((string) ($row->payment_status ?? '')));

        return $st === 'QU' && in_array($ps, ['draft', 'n'], true);
    }

    private function isReturnedQueryRow(object $row): bool
    {
        return $this->normalizeWorkflowStatus($row->status ?? $row->application_status ?? $row->app_status ?? '') === 'QU';
    }

    /** Trim padded char/varchar codes from cc_form_*_meta (e.g. app_status "QU   "). */
    private function normalizeWorkflowStatus(?string $status): string
    {
        return strtoupper(trim((string) $status));
    }

    /** SQL CASE for surfacing returned (QU) draft rows first in competency lists. */
    private function ccMetaReturnedFirstOrderSql(string $statusColumn, string $paymentColumn): string
    {
        return "(CASE WHEN TRIM({$statusColumn}) = 'QU' AND LOWER(TRIM(COALESCE({$paymentColumn}, ''))) IN ('draft', 'n') THEN 0 ELSE 1 END)";
    }

    /** Competency forms stored in per-form cc_form_*_meta tables. */
    private function competencyCcMetaFormNames(): array
    {
        return ['S', 'W', 'WH'];
    }

    private function competencyMetaService(): CompetencyMetaService
    {
        return app(CompetencyMetaService::class);
    }

    /** @return list<string> */
    private function competencySwMetaTables(): array
    {
        return array_values(array_filter([
            $this->competencyMetaService()->tableForForm('S'),
            $this->competencyMetaService()->tableForForm('W'),
            $this->competencyMetaService()->tableForForm('WH'),
        ]));
    }

    /** @return list<string> */
    private function ccMetaSelectColumns(): array
    {
        return [
            'ta.app_id',
            'ta.application_id',
            'ta.login_id',
            'ta.form_name',
            'ta.certificate_name',
            'ta.appl_type',
            'ta.app_status',
            'ta.payment_status',
            'ta.submitted_date',
            'ta.created_at',
            'ta.updated_at',
            'ta.old_application',
            'ta.certificate_no',
            'ta.processed_by',
        ];
    }

    private function competencyCertificateService(): CompetencyCertificateService
    {
        return app(CompetencyCertificateService::class);
    }

    /** Map cc_form_*_meta payment codes to dashboard labels (draft / payment). */
    private function normalizeCcPaymentStatus(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'n', 'draft' => 'draft',
            'b' => 'payment',
            'y', 'payment', 'paid', 'success' => 'payment',
            default => $normalized !== '' ? $normalized : 'draft',
        };
    }

    /** Align cc_form_*_meta row shape with legacy tnelb_application_tbl fields used by dashboard views. */
    private function normalizeCcWorkflowRow(object $metaRow): object
    {

        $metaRow->application_id = trim((string) ($metaRow->application_id ?? ''));
        $metaRow->form_name = strtoupper(trim((string) ($metaRow->form_name ?? '')));
        $metaRow->appl_type = strtoupper(trim((string) ($metaRow->appl_type ?? '')));
        $metaRow->certificate_name = trim((string) ($metaRow->certificate_name ?? ''));
        $metaRow->application_status = strtoupper(trim((string) ($metaRow->status ?? $metaRow->app_status ?? '')));
        $metaRow->payment_status = $this->normalizeCcPaymentStatus($metaRow->payment_status ?? null);

        if (!isset($metaRow->id) && isset($metaRow->app_id)) {
            $metaRow->id = $metaRow->app_id;
        }

        if (empty($metaRow->created_at) && !empty($metaRow->submitted_date)) {
            $metaRow->created_at = $metaRow->submitted_date;
        }

        if (isset($metaRow->processed_by)) {
            $metaRow->processed_by = trim((string) $metaRow->processed_by);
        }

        return $metaRow;
    }

    /** Map tnelb_form_p row shape to fields expected by dashboard views. */
    private function normalizeFormPWorkflowRow(object $workflow): object
    {
        return $this->normalizeCcWorkflowRow($workflow);
    }

    private function loadCompetencyIssuedCertificate(object $workflow): ?object
    {
        $applicationId = trim((string) ($workflow->application_id ?? ''));
        if ($applicationId === '') {
            return null;
        }

        $formName = strtoupper(trim((string) ($workflow->form_name ?? '')));
        if ($this->competencyCertificateService()->supportsForm($formName)) {
            return $this->competencyCertificateService()->asWorkflowLicense($applicationId, $formName);
        }

        // Legacy contractor / unmigrated rows only (not S/W/WH/P cert tables).
        $license = DB::table('cl_forma_lic')
            ->where('application_id', $applicationId)
            ->select('license_number', 'expires_at')
            ->first();

        if ($license) {
            return $license;
        }

        return DB::table('cl_forma_lic')
            ->where('application_id', $applicationId)
            ->select('license_number', 'expires_at')
            ->first();
    }

    /** Build present-license UNION branch for one form's cert table. */
    private function presentLicenseCertUnion(string $certTable, string $metaTable, string $formName, int|string $loginId): \Illuminate\Database\Query\Builder
    {
        $licenseNameExpr = 'ta.certificate_name';

        $query = DB::table("{$certTable} as c")
            ->join("{$metaTable} as ta", 'ta.application_id', '=', 'c.application_id')
            ->where('ta.login_id', $loginId)
            ->whereRaw("TRIM(COALESCE(ta.appl_type, '')) <> 'A'")
            ->select(
                'c.certificate_no as license_number',
                'c.valid_to',
                DB::raw('COALESCE(c.valid_from, c.dateof_issue) as valid_from'),
                'ta.application_id',
                'ta.form_name',
                DB::raw("{$licenseNameExpr} as license_name"),
                DB::raw("'C' as license_type"),
                DB::raw('NULL::timestamp as renewal_expires_at'),
                DB::raw('NULL::text as lic_status')
            );

        return $query;
    }

    private function enrichFormPWorkflowRow(object $workflow): object
    {
        $licenseNumber = null;
        $expiry = null;
        $renewalApplicationId = null;
        $isValid = false;

        $licenceID = MstLicence::where('cert_licence_code', $workflow->certificate_name)->value('id');
        $certificatePdfApplicationId = $this->issuedCertificateApplicationId($workflow);

        if (in_array($workflow->appl_type, ['N', 'D', 'R', 'A'], true)) {
            $license = $this->competencyCertificateService()->asWorkflowLicense(
                $certificatePdfApplicationId !== '' ? $certificatePdfApplicationId : (string) $workflow->application_id,
                'P'
            );
            if (!$license && $certificatePdfApplicationId !== (string) $workflow->application_id) {
                $license = $this->competencyCertificateService()->asWorkflowLicense(
                    (string) $workflow->application_id,
                    'P'
                );
            }

            if ($license) {
                $licenseNumber = $license->license_number;
                $expiry = $license->expires_at;

                if ($workflow->appl_type === 'N') {
                    $renewalApp = $this->findFormPRenewalApplication((string) $workflow->application_id);
                    if ($renewalApp) {
                        $renewalApplicationId = $renewalApp->application_id;
                    }
                }
            }

            $legacyStatus = strtoupper(trim((string) ($workflow->status ?? $workflow->app_status ?? '')));
            if ($workflow->appl_type === 'A' && $legacyStatus !== 'A') {
                $licenseNumber = null;
                $expiry = null;
            }
        }

        if ($expiry) {
            $validityMonths = FeesValidity::where('licence_id', $licenceID)
                ->where('form_type', 'A')
                ->where('validity_start_date', '<=', $this->today)
                ->value('validity');

            $expiryDate = Carbon::parse($expiry);
            $validFromDate = $expiryDate->copy()->subMonths((int) $validityMonths);
            $today = Carbon::today();
            $oneYearAfterExpiry = $expiryDate->copy()->addYear();

            $isValid = $today->greaterThanOrEqualTo($validFromDate)
                && $today->lessThanOrEqualTo($oneYearAfterExpiry);
        }

        [$canApplyRenewal, $renewalApplicationId] = $this->resolveAlterationRenewalLinkState(
            $workflow,
            $isValid,
            $renewalApplicationId,
            true
        );

        $workflow->license_number = $licenseNumber;
        if ($licenseNumber && trim((string) ($workflow->certificate_no ?? '')) === '') {
            $workflow->certificate_no = $licenseNumber;
        }
        $workflow->certificate_pdf_application_id = $certificatePdfApplicationId !== ''
            ? $certificatePdfApplicationId
            : (string) $workflow->application_id;
        $workflow->expires_at = $expiry;
        [$canApplyRenewal, $renewalApplicationId, $renewals] = $this->applyCertificateFamilyRenewalState(
            $workflow,
            $canApplyRenewal,
            $renewalApplicationId,
            true
        );

        $workflow->renewal_application_id = $renewalApplicationId;
        $workflow->renewals = $renewals;
        $workflow->is_under_validity_period = $isValid;
        $workflow->can_apply_renewal = $canApplyRenewal;

        return $workflow;
    }

    private function findCompetencyRenewalApplication(string $parentApplicationId): ?object
    {
        foreach ($this->competencyMetaService()->allMetaTables() as $metaTable) {
            $renewalApp = DB::table($metaTable)
                ->where('old_application', $parentApplicationId)
                ->where('appl_type', 'R')
                ->orderByDesc('app_id')
                ->first();

            if ($renewalApp) {
                return $renewalApp;
            }
        }

        return DB::table('tnelb_application_tbl')
            ->where('old_application', $parentApplicationId)
            ->where('appl_type', 'R')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return list<string>
     */
    private function competencyRenewalApplicationIds(string $parentApplicationId): array
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return [];
        }

        $ids = [];
        foreach ($this->competencyMetaService()->allMetaTables() as $metaTable) {
            $found = DB::table($metaTable)
                ->where('old_application', $parentApplicationId)
                ->whereRaw("UPPER(TRIM(COALESCE(appl_type, ''))) = 'R'")
                ->orderByDesc('app_id')
                ->pluck('application_id');

            foreach ($found as $id) {
                $id = trim((string) $id);
                if ($id !== '' && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        $legacy = DB::table('tnelb_application_tbl')
            ->where('old_application', $parentApplicationId)
            ->whereRaw("UPPER(TRIM(COALESCE(appl_type, ''))) = 'R'")
            ->orderByDesc('id')
            ->pluck('application_id');

        foreach ($legacy as $id) {
            $id = trim((string) $id);
            if ($id !== '' && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Certificate row may sit on this application or on an earlier one in the chain.
     * A second alteration's parent is another alteration, so the lookup has to keep
     * walking until the issued certificate is found. The application's own row wins
     * when the certificate was issued on that latest application.
     */
    private function issuedCertificateApplicationId(object $workflow): string
    {
        $metaService = app(CompetencyMetaService::class);
        $certService = $this->competencyCertificateService();
        $currentId = trim((string) ($workflow->application_id ?? ''));
        $formName = (string) ($workflow->form_name ?? '');
        $seen = [];
        $fallback = $currentId;

        while ($currentId !== '' && !isset($seen[$currentId])) {
            $seen[$currentId] = true;
            $license = $certService->asWorkflowLicense($currentId, $formName);
            if ($license && trim((string) ($license->license_number ?? '')) !== '') {
                return $currentId;
            }

            $parentId = '';
            $row = $metaService->findModel($currentId);
            if ($row) {
                $parentId = trim((string) ($row->old_application ?? ''));
                $formName = (string) ($row->form_name ?? $formName);
            } elseif ($currentId === $fallback) {
                $parentId = trim((string) ($workflow->old_application ?? ''));
            }

            if ($parentId === '' || $parentId === $currentId) {
                break;
            }
            $currentId = $parentId;
        }

        return $fallback;
    }

    private function enrichCompetencyWorkflowRow(object $workflow): object
    {
        $licenseNumber = null;
        $expiry = null;
        $renewalApplicationId = null;
        $isValid = false;



        $licenceID = MstLicence::where('cert_licence_code', $workflow->certificate_name)->value('id');
        $certificatePdfApplicationId = $this->issuedCertificateApplicationId($workflow);

        if (in_array($workflow->appl_type, ['N', 'D', 'R', 'A'], true)) {
            $licenseLookup = $workflow;
            if ($certificatePdfApplicationId !== '' && $certificatePdfApplicationId !== (string) $workflow->application_id) {
                $licenseLookup = clone $workflow;
                $licenseLookup->application_id = $certificatePdfApplicationId;
            }

            $license = $this->loadCompetencyIssuedCertificate($licenseLookup);
            if (!$license && $licenseLookup !== $workflow) {
                $license = $this->loadCompetencyIssuedCertificate($workflow);
            }

            if ($license) {
                $licenseNumber = $license->license_number;
                $expiry = $license->expires_at;

                if ($workflow->appl_type === 'N') {
                    $renewalApp = $this->findCompetencyRenewalApplication((string) $workflow->application_id);
                    if ($renewalApp) {
                        $renewalApplicationId = $renewalApp->application_id;
                    }
                }
            }

            $appStatus = strtoupper(trim((string) (
                $workflow->application_status ?? $workflow->app_status ?? $workflow->status ?? ''
            )));
            if ($workflow->appl_type === 'A' && $appStatus !== 'A') {
                $licenseNumber = null;
                $expiry = null;
            }
        }

        if ($expiry) {
            $validityMonths = FeesValidity::where('licence_id', $licenceID)
                ->where('form_type', 'A')
                ->where('validity_start_date', '<=', $this->today)
                ->value('validity');

            $expiryDate = Carbon::parse($expiry);
            $validFromDate = $expiryDate->copy()->subMonths((int) $validityMonths);
            $today = Carbon::today();
            $oneYearAfterExpiry = $expiryDate->copy()->addYear();

            $isValid = $today->greaterThanOrEqualTo($validFromDate)
                && $today->lessThanOrEqualTo($oneYearAfterExpiry);
        }

        [$canApplyRenewal, $renewalApplicationId] = $this->resolveAlterationRenewalLinkState(
            $workflow,
            $isValid,
            $renewalApplicationId,
            false
        );

        $workflow->license_number = $licenseNumber;
        if ($licenseNumber && trim((string) ($workflow->certificate_no ?? '')) === '') {
            $workflow->certificate_no = $licenseNumber;
        }
        $workflow->certificate_pdf_application_id = $certificatePdfApplicationId !== ''
            ? $certificatePdfApplicationId
            : (string) $workflow->application_id;
        $workflow->expires_at = $expiry;
        [$canApplyRenewal, $renewalApplicationId, $renewals] = $this->applyCertificateFamilyRenewalState(
            $workflow,
            $canApplyRenewal,
            $renewalApplicationId,
            false
        );

        $workflow->renewal_application_id = $renewalApplicationId;
        $workflow->renewals = $renewals;
        $workflow->is_under_validity_period = $isValid;
        $workflow->can_apply_renewal = $canApplyRenewal;

        return $workflow;
    }

    /**
     * After an alteration is issued, renewal belongs on that alteration row (alteration application id),
     * not on the parent Digitisation / New / Renewal row.
     *
     * @return array{0: bool, 1: ?string} [can_apply_renewal, renewal_application_id]
     */
    private function resolveAlterationRenewalLinkState(
        object $workflow,
        bool $isValid,
        ?string $existingRenewalApplicationId,
        bool $isFormP
    ): array {
        $applType = strtoupper(trim((string) ($workflow->appl_type ?? '')));
        $status = strtoupper(trim((string) ($workflow->status ?? $workflow->application_status ?? '')));
        $applicationId = trim((string) ($workflow->application_id ?? ''));
        $renewalApplicationId = $existingRenewalApplicationId;

        if ($applType === 'A') {
            if ($status !== 'A' || !$isValid || $applicationId === '') {
                return [false, $renewalApplicationId];
            }

            if (!$this->isLatestCompletedAlteration($applicationId, $isFormP)) {
                return [false, $renewalApplicationId];
            }

            $renewalOfThis = $isFormP
                ? $this->findFormPRenewalApplication($applicationId)
                : $this->findCompetencyRenewalApplication($applicationId);

            if ($renewalOfThis) {
                return [false, (string) $renewalOfThis->application_id];
            }

            return [true, $renewalApplicationId];
        }

        if ($applicationId !== '' && $this->hasCompletedAlterationDownstream($applicationId, $isFormP)) {
            return [false, $renewalApplicationId];
        }

        return [$isValid && empty($renewalApplicationId), $renewalApplicationId];
    }

    /**
     * A renewal parented to an earlier alteration still belongs to the latest
     * certificate in that chain. Only that latest row shows the count and the
     * renewal id, and it does not offer another renewal while one exists.
     *
     * @return array{0: bool, 1: ?string, 2: list<string>}
     */
    private function applyCertificateFamilyRenewalState(
        object $workflow,
        bool $canApplyRenewal,
        ?string $renewalApplicationId,
        bool $isFormP
    ): array {
        $applicationId = trim((string) ($workflow->application_id ?? ''));
        $applType = strtoupper(trim((string) ($workflow->appl_type ?? '')));
        $familyRenewals = $this->certificateFamilyRenewalIds($applicationId, $isFormP);
        $ownerId = $this->renewalStatusOwnerId($applicationId, $isFormP);

        if ($applicationId !== '' && $applicationId === $ownerId) {
            if ($familyRenewals !== []) {
                $renewalApplicationId = $familyRenewals[0];
                $canApplyRenewal = false;
            }

            return [$canApplyRenewal, $renewalApplicationId, $familyRenewals];
        }

        if ($applType === 'R') {
            $latestRenewal = $familyRenewals[0] ?? '';
            if ($latestRenewal !== $applicationId) {
                $canApplyRenewal = false;
            }
            if ($renewalApplicationId === $applicationId) {
                $renewalApplicationId = null;
            }

            return [$canApplyRenewal, $renewalApplicationId, []];
        }

        return [false, null, []];
    }

    /**
     * @return list<string>
     */
    private function certificateFamilyRenewalIds(string $applicationId, bool $isFormP): array
    {
        $root = $this->certificateChainRootId($applicationId);
        if ($root === '') {
            return [];
        }

        $seen = [];
        $queue = [$root];
        $renewals = [];

        while ($queue !== []) {
            $current = array_shift($queue);
            if ($current === '' || isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;

            foreach ($this->directChildApplications($current, $isFormP) as $child) {
                $childId = trim((string) ($child->application_id ?? ''));
                if ($childId === '' || isset($seen[$childId])) {
                    continue;
                }

                $queue[] = $childId;
                if (strtoupper(trim((string) ($child->appl_type ?? ''))) !== 'R') {
                    continue;
                }

                $renewals[$childId] = (int) ($child->sort_id ?? 0);
            }
        }

        arsort($renewals);

        return array_keys($renewals);
    }

    private function renewalStatusOwnerId(string $applicationId, bool $isFormP): string
    {
        $current = $this->certificateChainRootId($applicationId);
        if ($current === '') {
            return trim($applicationId);
        }

        $seen = [];
        while ($current !== '' && !isset($seen[$current])) {
            $seen[$current] = true;
            $next = $isFormP
                ? $this->findCompletedFormPAlteration($current)
                : $this->findCompletedCompetencyAlteration($current);
            $nextId = trim((string) ($next->application_id ?? ''));
            if ($nextId === '' || $nextId === $current) {
                break;
            }
            $current = $nextId;
        }

        return $current;
    }

    private function certificateChainRootId(string $applicationId): string
    {
        $current = trim($applicationId);
        $seen = [];

        while ($current !== '' && !isset($seen[$current])) {
            $seen[$current] = true;
            $parent = trim((string) (app(CompetencyMetaService::class)->findModel($current)?->old_application ?? ''));
            if ($parent === '' || $parent === $current) {
                return $current;
            }
            $current = $parent;
        }

        return trim($applicationId);
    }

    /**
     * @return list<object>
     */
    private function directChildApplications(string $parentApplicationId, bool $isFormP): array
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return [];
        }

        $tables = $isFormP
            ? [['cc_form_p_meta', 'app_id'], ['tnelb_form_p', 'id']]
            : array_merge(
                array_map(
                    fn(string $table) => [$table, 'app_id'],
                    $this->competencyMetaService()->allMetaTables()
                ),
                [['tnelb_application_tbl', 'id']]
            );

        $rows = [];
        foreach ($tables as [$table, $pk]) {
            $found = DB::table($table)
                ->where('old_application', $parentApplicationId)
                ->orderByDesc($pk)
                ->get(['application_id', 'appl_type', DB::raw($pk . ' as sort_id')]);

            foreach ($found as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Renewal belongs only on the latest approved alteration in the certificate chain.
     * An earlier alteration stays ineligible once a later approved alteration exists,
     * including a second alteration whose parent is the previous alteration.
     */
    private function isLatestCompletedAlteration(string $applicationId, bool $isFormP): bool
    {
        $applicationId = trim($applicationId);
        if ($applicationId === '' || $this->hasCompletedAlterationDownstream($applicationId, $isFormP)) {
            return false;
        }

        $parentId = trim((string) (app(CompetencyMetaService::class)->findModel($applicationId)?->old_application ?? ''));
        if ($parentId === '' || $parentId === $applicationId) {
            return true;
        }

        $latestSibling = $isFormP
            ? $this->findCompletedFormPAlteration($parentId)
            : $this->findCompletedCompetencyAlteration($parentId);

        return $latestSibling
            && trim((string) ($latestSibling->application_id ?? '')) === $applicationId;
    }

    private function hasCompletedAlterationDownstream(string $applicationId, bool $isFormP): bool
    {
        $applicationId = trim($applicationId);
        if ($applicationId === '') {
            return false;
        }

        $seen = [];
        $currentId = $applicationId;

        while ($currentId !== '' && !isset($seen[$currentId])) {
            $seen[$currentId] = true;
            $next = $isFormP
                ? $this->findCompletedFormPAlteration($currentId)
                : $this->findCompletedCompetencyAlteration($currentId);
            $nextId = trim((string) ($next->application_id ?? ''));
            if ($nextId === '' || $nextId === $currentId) {
                return false;
            }

            $currentId = $nextId;
            if ($currentId !== $applicationId) {
                return true;
            }
        }

        return false;
    }

    private function findFormPRenewalApplication(string $parentApplicationId): ?object
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return null;
        }

        $renewal = DB::table('cc_form_p_meta')
            ->where('old_application', $parentApplicationId)
            ->whereRaw("TRIM(COALESCE(appl_type, '')) = 'R'")
            ->orderByDesc('app_id')
            ->first();

        if ($renewal) {
            return $renewal;
        }

        return DB::table('tnelb_form_p')
            ->where('old_application', $parentApplicationId)
            ->where('appl_type', 'R')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return list<string>
     */
    private function formPRenewalApplicationIds(string $parentApplicationId): array
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return [];
        }

        $ids = [];
        foreach (
            [
                ['cc_form_p_meta', 'app_id'],
                ['tnelb_form_p', 'id'],
            ] as [$table, $orderColumn]
        ) {
            $found = DB::table($table)
                ->where('old_application', $parentApplicationId)
                ->whereRaw("UPPER(TRIM(COALESCE(appl_type, ''))) = 'R'")
                ->orderByDesc($orderColumn)
                ->pluck('application_id');

            foreach ($found as $id) {
                $id = trim((string) $id);
                if ($id !== '' && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }

        return $ids;
    }

    private function findCompletedCompetencyAlteration(string $parentApplicationId): ?object
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return null;
        }

        foreach ($this->competencyMetaService()->allMetaTables() as $metaTable) {
            $alteration = DB::table($metaTable)
                ->where('old_application', $parentApplicationId)
                ->whereRaw("TRIM(COALESCE(appl_type, '')) = 'A'")
                ->whereRaw("TRIM(COALESCE(app_status, '')) = 'A'")
                ->orderByDesc('app_id')
                ->first();

            if ($alteration) {
                return $alteration;
            }
        }

        return DB::table('cc_form_s_meta')
            ->where('old_application', $parentApplicationId)
            ->whereRaw("TRIM(COALESCE(appl_type, '')) = 'A'")
            ->whereRaw("TRIM(COALESCE(app_status, '')) = 'A'")
            ->orderByDesc('app_id')
            ->first();
    }

    private function findCompletedFormPAlteration(string $parentApplicationId): ?object
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return null;
        }

        $alteration = DB::table('cc_form_p_meta')
            ->where('old_application', $parentApplicationId)
            ->whereRaw("TRIM(COALESCE(appl_type, '')) = 'A'")
            ->whereRaw("TRIM(COALESCE(app_status, '')) = 'A'")
            ->orderByDesc('app_id')
            ->first();

        if ($alteration) {
            return $alteration;
        }

        return DB::table('tnelb_form_p')
            ->where('old_application', $parentApplicationId)
            ->whereRaw("TRIM(COALESCE(appl_type, '')) = 'A'")
            ->whereRaw("TRIM(COALESCE(app_status, '')) = 'A'")
            ->orderByDesc('id')
            ->first();
    }

    private function loadCompetencyWorkflowsPresent(int|string $loginId): Collection
    {
        $ccSelect = $this->ccMetaSelectColumns();

        $ccmetaData = collect();

        foreach ($this->competencySwMetaTables() as $metaTable) {
            $rows = DB::table("{$metaTable} as ta")
                ->where('ta.login_id', $loginId)
                ->orderByRaw($this->ccMetaReturnedFirstOrderSql('ta.app_status', 'ta.payment_status'))
                ->orderByDesc('ta.submitted_date')
                ->get($ccSelect);
            $ccmetaData = $ccmetaData->merge($rows);
        }


        $ccmetaData = $ccmetaData
            ->map(function ($workflow) {
                return $this->enrichCompetencyWorkflowRow(
                    $this->normalizeCcWorkflowRow($workflow)
                );
            });

        $ccApplicationIds = $ccmetaData->pluck('application_id')->filter()->values()->all();

        // $legacyWorkflows = DB::table('cc_form_s_meta as ta')
        //     ->where('ta.login_id', $loginId)
        //     ->whereNotIn('ta.form_name', $this->competencyCcMetaFormNames())
        //     ->when($ccApplicationIds !== [], fn($query) => $query->whereNotIn('ta.application_id', $ccApplicationIds))
        //     ->orderByRaw($this->ccMetaReturnedFirstOrderSql('ta.app_status', 'ta.payment_status'))
        //     ->orderByDesc('ta.submitted_date')
        //     ->get()
        //     ->map(function ($workflow) {
        //         return $this->enrichCompetencyWorkflowRow(
        //             $this->normalizeCcWorkflowRow($workflow)
        //         );
        //     });

        return $ccmetaData->values();
    }

    private function attachAlterationParentContext(Collection $workflows): Collection
    {

        $alterationParentIds = $workflows
            ->filter(function ($workflow) {
                return strtoupper((string) ($workflow->appl_type ?? '')) === 'A'
                    && trim((string) ($workflow->old_application ?? '')) !== '';
            })
            ->pluck('old_application')
            ->unique()
            ->values();

        if ($alterationParentIds->isEmpty()) {
            return $workflows;
        }

        $parentsByApplicationId = collect();

        foreach ($this->competencyMetaService()->allMetaTables() as $metaTable) {
            DB::table($metaTable)
                ->whereIn('application_id', $alterationParentIds)
                ->get(['application_id', 'appl_type'])
                ->each(function ($parent) use (&$parentsByApplicationId) {
                    $parentsByApplicationId->put($parent->application_id, $parent);
                });
        }

        $missingParentIds = $alterationParentIds
            ->diff($parentsByApplicationId->keys())
            ->values();

        if ($missingParentIds->isNotEmpty()) {
            DB::table('tnelb_application_tbl')
                ->whereIn('application_id', $missingParentIds)
                ->get(['application_id', 'appl_type'])
                ->each(function ($parent) use (&$parentsByApplicationId) {
                    $parentsByApplicationId->put($parent->application_id, $parent);
                });
        }

        return $workflows->map(function ($workflow) use ($parentsByApplicationId) {
            if (strtoupper((string) ($workflow->appl_type ?? '')) !== 'A') {
                return $workflow;
            }

            $parentId = trim((string) ($workflow->old_application ?? ''));
            if ($parentId === '') {
                return $workflow;
            }

            $parent = $parentsByApplicationId->get($parentId);
            $workflow->parent_application_id = $parentId;
            $workflow->parent_appl_type = $parent->appl_type ?? null;

            return $workflow;
        });
    }

    /** @return array<string, string> application_id => gateway status */
    private function loadPayuCheckableApplications(Collection $applicationIds): array
    {
        $ids = $applicationIds->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return PaymentTransactionModel::query()
            ->whereIn('application_id', $ids)
            ->whereIn('status', ['INITIATED', 'PENDING', 'PENDING_VERIFICATION'])
            ->orderByDesc('id')
            ->get()
            ->unique('application_id')
            ->mapWithKeys(fn($row) => [
                (string) $row->application_id => strtoupper((string) $row->status),
            ])
            ->all();
    }

    public function login()
    {
        return view('login');
    }

   

    public function check(Request $request, SMSTemplateService $smsTemplateService)
    {
        // Step 1: Validate input fields
        $validator = Validator::make($request->all(), [
            'phone' => [
                'required',
                'digits:10',
                'regex:/^[6-9]\d{9}$/'
            ],

            'dob' => [
                'required',
                'date_format:Y-m-d'
            ],

            'captcha' => [
                'required',
                'string'
            ],

        ], [
            'phone.required' => 'Enter Mobile Number.',
            'phone.digits' => 'Enter a valid 10-digit mobile number.',
            'phone.regex' => 'Enter a valid mobile number.',

            'dob.required' => 'Enter Date of Birth.',
            'dob.date_format' => 'Enter a valid Date of Birth.',

            'captcha.required' => 'Enter CAPTCHA.',
        ]);

        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ], 422);
        }

        try {

            // Step 2: Case-sensitive CAPTCHA validation
            if (!captcha_check($request->input('captcha'))) {

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid CAPTCHA. Please enter the exact characters shown.',
                    'errors' => [
                        'captcha' => [
                            'Invalid CAPTCHA. Please enter the exact characters shown.'
                        ]
                    ]
                ], 422);
            }

            // Step 3: Check registered mobile number
            $user = Register::where('mobile', $request->phone)->first();

            if (!$user) {

                return response()->json([
                    'success' => false,
                    'message' => 'You are not a valid user. Please register now.'
                ], 422);
            }

            // Step 4: Validate DOB
            try {

                $databaseDob = Carbon::parse($user->date_of_birth)->format('Y-m-d');

                $requestDob = Carbon::parse($request->dob)->format('Y-m-d');
            } catch (\Throwable $e) {

                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid Date of Birth.'
                ], 422);
            }

            if ($databaseDob !== $requestDob) {

                return response()->json([
                    'success' => false,
                    'message' => 'Date of Birth mismatching. Please enter the correct Date of Birth.'
                ], 422);
            }

            // Step 5: Get latest login trial record
            $trial = DB::table('user_login_trial_tbl')
                ->where('mobile', $request->phone)
                ->orderByDesc('id')
                ->first();

            // Step 6: Check whether user is blocked
            if ($trial && $trial->blocked_until) {

                $blockedUntil = Carbon::parse($trial->blocked_until);

                if (now()->lt($blockedUntil)) {

                    $remainingSeconds = now()->diffInSeconds($blockedUntil);

                    $remainingMinutes = (int) ceil($remainingSeconds / 60);

                    return response()->json([
                        'success' => false,
                        'blocked' => true,
                        'message' => "Too many incorrect OTP attempts. Please try again after {$remainingMinutes} minutes.",
                        'blocked_until' => $trial->blocked_until
                    ], 429);
                }
            }

            // Step 7: Generate OTP
            $otp = (string) random_int(100000, 999999);

            $otpExpiry = now()->addMinutes(5);

            // Step 8: Generate SMS
            $smsMessage = $smsTemplateService->generateMessage(14, [
                'var1' => $otp
            ]);

            $smsMessage = str_replace('{#var#}', $otp, $smsMessage);

            $user_mob = $user->mobile;
            
        //   $smsTemplateService->sendSms(1077107120008375092, $user->mobile, [
        //             'num' => $otp
        //         ]);
            

            // Step 9: Preserve failed attempts
            $failedAttempts = 0;

            if ($trial) {

                if (
                    !$trial->verified_at &&
                    (
                        !$trial->blocked_until ||
                        Carbon::parse($trial->blocked_until)->isPast()
                    )
                ) {

                    $failedAttempts = (int) $trial->failed_attempts;
                }
            }

            // Step 10: Insert new OTP trial record
            DB::table('user_login_trial_tbl')->insert([

                'mobile' => $request->phone,

                'dob' => $requestDob,

                'otp' => hash('sha256', $otp),

                'otp_expires_at' => $otpExpiry,

                'failed_attempts' => $failedAttempts,

                'blocked_until' => null,

                'verified_at' => null,

                'ip_address' => $request->ip(),

                'user_agent' => $request->userAgent(),

                'created_at' => now(),

                'updated_at' => now()

            ]);

            // Step 11: Store login details in session
            Session::put('login_user', $user->login_id);

            Session::put('login_mobile', $request->phone);

            Session::put('login_dob', $requestDob);

            /*
         * Keep your existing SMS gateway integration here.
         *
         * $smsMessage contains the generated SMS.
         */

            // Step 12: Success response
            return response()->json([
                'success' => true,
                'message' => 'OTP sent successfully.',
                'sms_message' => $smsMessage
            ], 200);
        } catch (\Throwable $e) {

                Log::error('Login OTP Error', [
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 500);
            }
    }


    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'otp' => 'required|digits:6',
        ], [
            'otp.required' => 'Please enter OTP.',
            'otp.digits' => 'Please enter a valid 6-digit OTP.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first('otp')
            ], 422);
        }

        try {

            $mobile = Session::get('login_mobile');
            $loginUser = Session::get('login_user');
            $dob = Session::get('login_dob');

            if (!$mobile || !$loginUser || !$dob) {
                return response()->json([
                    'success' => false,
                    'message' => 'Session expired. Please login again.'
                ], 401);
            }

            // Lock and verify the latest OTP record.
            $result = DB::transaction(function () use ($mobile, $dob, $request) {

                // Always select the latest row.
                // Do not filter by OTP or verified_at here.
                $trial = DB::table('user_login_trial_tbl')
                    ->where('mobile', $mobile)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if (!$trial) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'OTP record not found. Please request a new OTP.'
                    ];
                }

                // Check whether user is blocked.
                if ($trial->blocked_until) {

                    $blockedUntil = \Carbon\Carbon::parse($trial->blocked_until);

                    if (now()->lt($blockedUntil)) {

                        $remainingSeconds = now()->diffInSeconds($blockedUntil);
                        $remainingMinutes = (int) ceil($remainingSeconds / 60);

                        return [
                            'success' => false,
                            'status' => 429,
                            'blocked' => true,
                            'message' => "Too many incorrect attempts. Try again after {$remainingMinutes} minutes.",
                            'blocked_until' => $trial->blocked_until
                        ];
                    }
                }

                // Check whether OTP was already verified.
                if ($trial->verified_at) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'OTP already verified. Please request a new OTP.'
                    ];
                }

                // Check OTP availability.
                if (!$trial->otp || !$trial->otp_expires_at) {
                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'OTP expired. Please request a new OTP.'
                    ];
                }

                // Check OTP expiry.
                $otpExpiry = \Carbon\Carbon::parse($trial->otp_expires_at);

                if (now()->greaterThan($otpExpiry)) {

                    return [
                        'success' => false,
                        'status' => 422,
                        'message' => 'OTP expired. Please request a new OTP.'
                    ];
                }

                // Calculate previous failed attempts.
                $failedAttempts = (int) $trial->failed_attempts;

                // Compare OTP hash.
                $enteredOtpHash = hash('sha256', (string) $request->otp);

                if (!hash_equals($trial->otp, $enteredOtpHash)) {

                    $failedAttempts++;

                    $blockedUntil = null;
                    $otp = $trial->otp;
                    $expiry = $trial->otp_expires_at;

                    // Block for 1 minute after 3 incorrect attempts.
                    if ($failedAttempts >= 3) {

                        $blockedUntil = now()->addMinute();

                        // Clear OTP after blocking.
                        $otp = null;
                        $expiry = null;
                    }

                    // Insert new failed-attempt record.
                    DB::table('user_login_trial_tbl')->insert([
                        'mobile' => $mobile,
                        'dob' => $dob,
                        'otp' => $otp,
                        'otp_expires_at' => $expiry,
                        'failed_attempts' => $failedAttempts,
                        'blocked_until' => $blockedUntil,
                        'verified_at' => null,
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($failedAttempts >= 3) {

                        return [
                            'success' => false,
                            'status' => 429,
                            'blocked' => true,
                            'attempts_remaining' => 0,
                            'blocked_until' => $blockedUntil,
                            'message' => 'You have entered an incorrect OTP 3 times. Login is blocked for 1 minute. Please try again later.'
                        ];
                    }

                    $remainingAttempts = 3 - $failedAttempts;

                    return [
                        'success' => false,
                        'status' => 422,
                        'blocked' => false,
                        'attempts_remaining' => $remainingAttempts,
                        'message' => "Invalid OTP. You have {$remainingAttempts} attempt(s) remaining."
                    ];
                }

                // OTP is correct.
                // Insert a new verified record instead of updating old records.
                DB::table('user_login_trial_tbl')->insert([
                    'mobile' => $mobile,
                    'dob' => $dob,
                    'otp' => null,
                    'otp_expires_at' => null,
                    'failed_attempts' => 0,
                    'blocked_until' => null,
                    'verified_at' => now(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [
                    'success' => true
                ];
            });

            // Return OTP verification errors.
            if (!$result['success']) {

                return response()->json([
                    'success' => false,
                    'blocked' => $result['blocked'] ?? false,
                    'attempts_remaining' => $result['attempts_remaining'] ?? null,
                    'message' => $result['message'],
                    'blocked_until' => $result['blocked_until'] ?? null
                ], $result['status']);
            }

            // Find user.
            $user = Register::where('login_id', $loginUser)->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.'
                ], 404);
            }

            // Login user.
            Auth::login($user);

            // Regenerate session.
            $request->session()->regenerate();

            Session::put('login_id', $user->login_id);
            Session::put('user_name', $user->name);

            // Clear temporary login details.
            Session::forget([
                'login_otp',
                'login_otp_expiry',
                'login_user',
                'login_mobile',
                'login_dob'
            ]);

            // Store login log.
            Login_Logs::create([
                'login_id' => $user->login_id,
                'ipaddress' => $request->ip(),
                'Idate' => now(),
                'attempt' => 1,
                'duration' => 0.00,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Login successful.',
                'redirect_url' => route('finalize.login'),
                'user_name' => $user->name,
            ], 200);
        } catch (\Throwable $e) {

            Log::error('Login OTP Verification Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'exception' => get_class($e),
                'trace' => $e->getTraceAsString(),
                'previous_error' => $e->getPrevious()
                    ? $e->getPrevious()->getMessage()
                    : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? $e->getMessage()
                    : 'Unable to verify OTP. Please try again.',
                'error_file' => config('app.debug') ? $e->getFile() : null,
                'error_line' => config('app.debug') ? $e->getLine() : null,
            ], 500);
        }
    }





    public function logout()
    {
        Auth::logout();
        Session::flush();

        return redirect()->route('login');
    }

    public function dashboard()
    {
        //  $login_user = Auth::user();
        //  dd($login_user); exit;
        $sessionId = session()->getId();
        $loginId = session('login_id'); // Get login_id from session


        if (!$loginId) {
            return redirect()->route('login')->with('error', 'Session expired. Please log in again.');
        }

        // Retrieve user details
        $user = DB::table('tnelb_registers')->where('login_id', $loginId)->first();

        // Store user name in session
        if ($user) {
            session(['name' => $user->first_name . $user->last_name]);
        }


        $tables = [
            'EA' => 'ccl_forma_meta',
        ];

        $applicationTables = array_values($tables);

        $workflows_cl = collect();

        foreach ($tables as $formCode => $tableName) {

            $records = DB::table("$tableName as ta")
                ->where('ta.login_id', $loginId)
                ->whereIn('ta.appl_type', ['N', 'D', 'A', 'R', 'RET', 'RETD'])
                ->orderByDesc('ta.updated_at')
                ->get()
                ->map(function ($workflow) use ($formCode, $applicationTables) {

                    $licenseNumber = null;
                    $validfrom = null; // ADD THIS LINE
                    $expiry = null;
                    $actual_validityto = null;
                    $alterApplicationId = null;
                    $renewalApplicationId = null;
                    $isValid = false;
                    $isValid_staffQC_alterationallow = false;

                    $isValidextension = false;
                    $RenewalequalDate = false;

                    $isValidreissue = false;

                    $licenceID = MstLicence::where(
                        'cert_licence_code',
                        $workflow->license_name
                    )->value('id');

                    // GET LICENCE DETAILS
                    $license = DB::table('cl_forma_lic')
                        ->where('application_id', $workflow->application_id)
                        ->select('license_number', 'valid_from', 'actual_validityto', 'valid_to')
                        ->first();

                    // $license = DB::table('cl_forma_lic')
                    //     ->where('application_id', 'DAEA26000002')
                    //     ->select('license_number', 'valid_from', 'actual_validityto', 'valid_to')
                    //     ->first();

                    // dd($license); exit;

                    if ($license) {
                        $licenseNumber = $license->license_number;
                        $validfrom = $license->valid_from;
                        $expiry = $license->valid_to;
                        $actual_validityto = $license->actual_validityto;
                    }

                    // dd($licenseNumber); exit;

                    // ==========================================
                    // EA VALIDITY CHECK - OPEN 6 MONTHS BEFORE EXPIRY
                    // ==========================================

                    if ($licenceID && $actual_validityto && $expiry) {

                        // dd('111'); exit;

                        $validity = DB::table('mst_fees_validity')
                            ->where('licence_id', $licenceID)
                            ->where('form_type', trim($workflow->appl_type))
                            ->where('status', 1)
                            ->whereDate('validity_start_date', '<=', Carbon::today())
                            ->orderByDesc('validity_start_date')
                            ->first();

                        // dd($workflow->license_number); exit;

                        // dd($validity); exit;

                        $licensevalidity = DB::table('cl_forma_lic')
                            ->where('application_id', $workflow->application_id)
                            ->whereDate('valid_to', '<=', Carbon::today())
                            ->whereDate('actual_validityto', '>=', Carbon::today())
                            ->select('license_number', 'valid_from', 'actual_validityto', 'valid_to')
                            ->first();

                        // dd($licensevalidity); exit;

                        $staffQc = DB::table('cl_staff_tbl')
                            ->where('application_id', $workflow->application_id)
                            ->where('staff_category', 'QC')
                            ->where('staff_status', 'A')
                            ->where('staff_flag', '1')
                            ->count();

                        // $staffQc ='0';

                        $actualvalidity_date = null;
                        $isWithinSixMonths = false;

                        if ($licensevalidity) {
                            $isWithinSixMonths = Carbon::today()->lessThanOrEqualTo(
                                Carbon::parse($licensevalidity->actual_validityto)->subMonths(6)
                            );

                          
                        }
                        // dd($actualvalidity_date); exit;
                        $isValid_staffQC_alterationallow =
                            $licensevalidity && $staffQc == 0 && $isWithinSixMonths;


                        // dd($isValid_staffQC_alterationallow); exit;

                        if ($validity) {

                            $monthsToAdd = (int) $validity->validity;

                            // $configuredExpiry = Carbon::parse($validfrom)
                            //     ->addMonths($validity->validity)->subDay();

                            $configuredExpiry = Carbon::parse($actual_validityto);

                             $actualvalidity_date = Carbon::parse($actual_validityto)
                             ->addMonths(12);

                            // dd($actualvalidity_date); exit;

                            $configuredExpiryextension = Carbon::parse($expiry);
                            // dd($configuredExpiryextension); exit;

                            $validity_open = DB::table('mst_fees_validity')
                                ->where('licence_id', $licenceID)
                                ->where('form_type', 'L')
                                ->where('status', 1)
                                ->whereDate('validity_start_date', '<=', Carbon::today())
                                ->orderByDesc('validity_start_date')
                                ->first();

                            // dd($validity_open); exit;

                            #Apply for Actual open date
                            $validityOpenDate = $configuredExpiry->copy()
                                ->subMonths($validity_open->validity);
                                
                            #Apply for extension open date
                            $validityOpenDateextension = $configuredExpiryextension->copy()
                                ->subMonths(6);


                            // dd($validityOpenDateextension); exit;
                            // $today = Carbon::parse('2026-12-29');
                            $today = Carbon::today();

                            // $isValid = $today->greaterThanOrEqualTo($validityOpenDate)
                            //     && $today->lessThanOrEqualTo($configuredExpiry);
                       
                        //  $isValidextension = (
                        //         $today->greaterThanOrEqualTo($validityOpenDateextension)
                        //         && $today->lessThanOrEqualTo($validityOpenDate)
                        //         && $staffQc > 0
                        //     );

                            // $isValid = (
                            //     $today->greaterThanOrEqualTo($validityOpenDate)
                            //     && $today->lessThanOrEqualTo($actualvalidity_date)
                            // );

                            #valid_to is equal to actual_expiry_date

                            // Check whether valid_to and actual_validityto are equal
                            
                        $RenewalequalDate = Carbon::parse($expiry)
                            ->equalTo(Carbon::parse($actual_validityto)) &&
                             $today->greaterThanOrEqualTo($validityOpenDate);

                        // RENEWAL PERIOD
                        $isValid = (
                            $today->greaterThanOrEqualTo($validityOpenDate)
                            && $today->lessThanOrEqualTo($actualvalidity_date)
                            && $RenewalequalDate
                        );

                        // EXTENSION PERIOD
                        $isValidextension = (
                            $today->greaterThanOrEqualTo($validityOpenDateextension)
                            && $today->lessThanOrEqualTo($configuredExpiryextension)
                            && $staffQc > 0
                            && !$RenewalequalDate
                        );

                        // REISSUE PERIOD
                        $isValidreissue = $today->greaterThan($actualvalidity_date);
                                

                            // dd($isValidreissue); exit;

                        }
                    }
                    // dd($isValidextension); exit;
                    // ==========================================
                    // FIND EXISTING RENEWAL APPLICATION
                    // ==========================================

                    foreach ($applicationTables as $appTable) {

                        $renewalApp = DB::table($appTable)
                            ->where('old_application', $workflow->application_id)
                            ->where('appl_type', 'R')
                            ->orderByDesc('id')
                            ->first();

                        if ($renewalApp) {
                            $renewalApplicationId = $renewalApp->application_id;
                            break;
                        }

                        $alterApp = DB::table($appTable)
                            ->where('old_application', $workflow->application_id)
                            ->where('appl_type', 'A')
                            ->orderByDesc('id')
                            ->first();

                        if ($alterApp) {
                            $alterApplicationId = $alterApp->application_id;
                            break;
                        }
                    }

                    // ATTACH EXTRA DATA
                    $workflow->form_code = $formCode;
                    $workflow->license_number = $licenseNumber;
                    // 'D' = temporarily stopped (e.g. QC relieved). Read from the LATEST cl_forma_lic row of this licence
                    // number: renewals and alterations each have their own row.
                    $workflow->lic_status = $licenseNumber
                        ? (trim((string) DB::table('cl_forma_lic')
                            ->where('license_number', $licenseNumber)
                            ->orderByDesc('id')
                            ->value('lic_status')) ?: null)
                        : null;
                    $workflow->expires_at = $expiry;
                    $workflow->alter_application_id = $alterApplicationId;
                    $workflow->renewal_application_id = $renewalApplicationId;
                    $workflow->is_under_validity_period = $isValid;

                    $workflow->is_under_validityextensionperiod = $isValidextension;

                    $workflow->isValid_staffQC_alterationallow = $isValid_staffQC_alterationallow;

                    $workflow->isValidreissue = $isValidreissue;

                    $workflow->RenewalequalDate = $RenewalequalDate;

                    // dd($workflow->is_under_validityextensionperiod); exit;

                    $licenceRow = DB::table('mst_licences')
                        ->where('cert_licence_code', $formCode)
                        ->first()
                        ?? DB::table('mst_licences')
                        ->where('form_code', $workflow->form_name ?? '')
                        ->first();

                    $workflow->licence_display_name =
                        $licenceRow && !empty(trim($licenceRow->licence_name ?? ''))
                        ? $licenceRow->licence_name
                        : ('Form ' . $formCode);

                    return $workflow;
                });

            $workflows_cl = $workflows_cl->merge($records);
        }

        // ==========================================
        // FINAL SORTING
        // ==========================================

        $workflows_cl = $workflows_cl
            ->sortByDesc('updated_at')
            ->values();


        // ==========================================
        // LATEST VALID_TO APPLICATION PER LICENCE
        // ==========================================

        // $latestApplicationByLicense = $workflows_cl
        //     ->filter(function ($item) {

        //         return !empty($item->license_number)
        //             && !empty($item->expires_at);
        //     })
        //     ->groupBy(function ($item) {

        //         return strtoupper(
        //             trim((string) $item->license_number)
        //         );
        //     })
        //     ->map(function ($items) {

        //         // Select greatest valid_to date
        //         $latest = $items->sort(function ($a, $b) {

        //             $dateA = Carbon::parse($a->expires_at)->timestamp;
        //             $dateB = Carbon::parse($b->expires_at)->timestamp;

        //             // If dates are equal, use latest application record ID
        //             if ($dateA === $dateB) {
        //                 return (int) ($b->id ?? 0) <=> (int) ($a->id ?? 0);
        //             }

        //             return $dateB <=> $dateA;
        //         })->first();

        //         return $latest->application_id ?? null;
        //     });

        // ==========================================
        // LATEST UPDATED APPLICATION PER LICENCE
        // ==========================================

        $latestApplicationByLicense = $workflows_cl
            ->filter(function ($item) {

                return !empty($item->license_number)
                    && !empty($item->application_id);
            })
            ->groupBy(function ($item) {

                return strtoupper(trim((string) $item->license_number));
            })
            ->map(function ($items) {

                // Select latest updated application
                $latest = $items->sort(function ($a, $b) {

                    $dateA = Carbon::parse($a->updated_at)->timestamp;
                    $dateB = Carbon::parse($b->updated_at)->timestamp;

                    if ($dateA === $dateB) {
                        return (int) ($b->id ?? 0) <=> (int) ($a->id ?? 0);
                    }

                    return $dateB <=> $dateA;
                })->first();

                return $latest->application_id ?? null;
            });


        // ==========================================
        // ATTACH LATEST VALIDITY FLAG
        // ==========================================

        $workflows_cl = $workflows_cl
            ->map(function ($workflow) use ($latestApplicationByLicense) {

                $licenseKey = strtoupper(
                    trim((string) ($workflow->license_number ?? ''))
                );

                // dd($licenseKey); exit;

                $latestApplicationId =
                    $latestApplicationByLicense[$licenseKey] ?? null;


                // dd($licenseKey); exit;
                $workflow->is_latest_validity_application =
                    !empty($latestApplicationId)
                    && (string) $latestApplicationId
                    === (string) $workflow->application_id;

                return $workflow;
            })
            ->values();


        $workflows_present = $this->attachAlterationParentContext(
            $this->loadCompetencyWorkflowsPresent($loginId)
        );


        $migratedFormPIds = DB::table('cc_form_p_meta')->pluck('application_id')->filter()->all();

        $all_form_p = DB::table('cc_form_p_meta as ta')
            ->where('ta.login_id', $loginId)
            ->orderByRaw($this->ccMetaReturnedFirstOrderSql('ta.app_status', 'ta.payment_status'))
            ->orderByDesc('ta.submitted_date')
            ->get()
            ->map(function ($workflow) {
                return $this->enrichFormPWorkflowRow(
                    $this->normalizeCcWorkflowRow($workflow)
                );
            });

        $legacyFormP = DB::table('tnelb_form_p as ta')
            ->where('ta.login_id', $loginId)
            ->when($migratedFormPIds !== [], fn($query) => $query->whereNotIn('ta.application_id', $migratedFormPIds))
            ->orderByRaw($this->ccMetaReturnedFirstOrderSql('ta.app_status', 'ta.payment_status'))
            ->orderByDesc('ta.submitted_date')
            ->get()
            ->map(function ($workflow) {
                return $this->enrichFormPWorkflowRow(
                    $this->normalizeFormPWorkflowRow($workflow)
                );
            });

        $all_form_p = $all_form_p->merge($legacyFormP)->values();



        $certService = $this->competencyCertificateService();
        $metaService = $this->competencyMetaService();
        $certFormConfig = [
            'S' => ['table' => $certService->certTableForForm('S'), 'meta' => $metaService->tableForForm('S')],
            'W' => ['table' => $certService->certTableForForm('W'), 'meta' => $metaService->tableForForm('W')],
            'WH' => ['table' => $certService->certTableForForm('WH'), 'meta' => $metaService->tableForForm('WH')],
            'P' => ['table' => $certService->certTableForForm('P'), 'meta' => $metaService->tableForForm('P')],
        ];

        # Active licences: contractor (Form A) + competency certificates
        $present_license = DB::table(function ($query) use ($loginId, $certFormConfig) {
            $query->from('cl_forma_lic as l')
                ->join('ccl_forma_meta as ta', 'ta.application_id', '=', 'l.application_id')
                ->where('ta.login_id', $loginId)
                ->select(
                    'l.license_number',
                    'l.valid_to',
                    'l.valid_from',
                    'ta.application_id',
                    'ta.form_name',
                    'ta.license_name',
                    DB::raw("'CL' as license_type"),
                    DB::raw('NULL::timestamp as renewal_expires_at'),
                    DB::raw("(SELECT NULLIF(TRIM(l2.lic_status), '') FROM cl_forma_lic l2 WHERE l2.license_number = l.license_number ORDER BY l2.id DESC LIMIT 1) as lic_status")
                );

            foreach ($certFormConfig as $formName => $cfg) {
                if (empty($cfg['table'])) {
                    continue;
                }
                $query->unionAll(
                    $this->presentLicenseCertUnion($cfg['table'], $cfg['meta'], $formName, $loginId)
                );
            }
        }, 'licenses')
            ->whereDate('licenses.valid_to', '>=', now())
            ->orderByDesc('licenses.valid_to')
            ->get()
            ->unique('license_number')
            ->values();


        $table_applied_formA = DB::table('ccl_forma_meta as ta')
            ->where('ta.login_id', $loginId)
            ->pluck('form_name')
            ->map(fn($v) => strtoupper(trim((string) $v)))
            ->toArray();



        # Pagination code started
        $allowedPerPage = [5, 10, 20, 50, 100];
        $perPage = (int) request()->input('per_page', 5);
        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = 5;
        }

        $mergedData = $workflows_present->merge($all_form_p);


        $mergedData = $mergedData
            ->sort(function ($a, $b) {
                $pa = $this->isReturnedQueryRow($a);
                $pb = $this->isReturnedQueryRow($b);
                if ($pa !== $pb) {
                    return $pa ? -1 : 1;
                }
                if ($this->isReturnedQueryDraftRow($a) !== $this->isReturnedQueryDraftRow($b)) {
                    return $this->isReturnedQueryDraftRow($a) ? -1 : 1;
                }
                $ta = strtotime((string) ($a->submitted_date ?? $a->created_at ?? '1970-01-01'));
                $tb = strtotime((string) ($b->submitted_date ?? $b->created_at ?? '1970-01-01'));

                return $tb <=> $ta;
            })
            ->values();

        $search = trim((string) request()->input('search', ''));
        if (mb_strlen($search) > 120) {
            $search = mb_substr($search, 0, 120);
        }
        if ($search !== '') {
            $needle = mb_strtolower($search, 'UTF-8');

            // Full calendar date (e.g. 27/03/2026) → match "Applied on" only (created_at / dt_submit),
            // not updated_at / other timestamps (avoids wrong rows when activity date ≠ applied date).
            $appliedDateYmd = null;
            foreach (['d/m/Y', 'j/n/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y'] as $fmt) {
                try {
                    $parsed = Carbon::createFromFormat($fmt, $search);
                    if ($parsed instanceof Carbon) {
                        $appliedDateYmd = $parsed->format('Y-m-d');
                        break;
                    }
                } catch (\Throwable $e) {
                }
            }

            if ($appliedDateYmd !== null) {
                $mergedData = $mergedData->filter(function ($row) use ($appliedDateYmd) {
                    foreach (['created_at', 'dt_submit'] as $field) {
                        $raw = data_get($row, $field);
                        if ($raw === null || $raw === '') {
                            continue;
                        }
                        try {
                            if (Carbon::parse($raw)->format('Y-m-d') === $appliedDateYmd) {
                                return true;
                            }
                        } catch (\Throwable $e) {
                            //
                        }
                    }

                    return false;
                })->values();
            } else {
                $mergedData = $mergedData->filter(function ($row) use ($needle) {
                    $parts = [];

                    foreach (get_object_vars($row) as $v) {
                        if ($v === null || $v === '') {
                            continue;
                        }
                        if ($v instanceof \DateTimeInterface) {
                            $dt = Carbon::instance($v);
                            $parts[] = $dt->format('Y-m-d');
                            $parts[] = $dt->format('d/m/Y');
                            $parts[] = $dt->format('j/n/Y');
                            $parts[] = $dt->format('d-m-Y');
                            $parts[] = $dt->format('j-n-Y');
                            $parts[] = $dt->format('m/d/Y');

                            continue;
                        }
                        if (is_scalar($v)) {
                            $s = (string) $v;
                            $parts[] = $s;
                            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s) || preg_match('/^\d{2,4}-\d{2}-\d{2}\s+\d/', $s)) {
                                try {
                                    $dt = Carbon::parse(substr($s, 0, 19));
                                    $parts[] = $dt->format('d/m/Y');
                                    $parts[] = $dt->format('j/n/Y');
                                    $parts[] = $dt->format('d/m/y');
                                    $parts[] = $dt->format('d-m-Y');
                                    $parts[] = $dt->format('j-n-Y');
                                    $parts[] = $dt->format('Y-m-d');
                                    $parts[] = $dt->format('m/d/Y');
                                    $parts[] = $dt->format('d.m.Y');
                                } catch (\Throwable $e) {
                                    //
                                }
                            }
                        }
                    }

                    $ps = strtolower((string) ($row->payment_status ?? ''));
                    if (in_array($ps, ['payment', 'paid', 'y', 'b', 'success'], true)) {
                        $parts[] = 'success';
                        $parts[] = 'payment';
                    } else {
                        $parts[] = 'pending';
                    }

                    $st = $this->normalizeWorkflowStatus($row->status ?? $row->application_status ?? $row->app_status ?? '');
                    $byCode = [
                        'P' => ['submitted'],
                        'F' => ['in progress'],
                        'QU' => ['returned'],
                        'RJ' => ['rejected'],
                        'RE' => ['resubmitted'],
                        'A' => ['approved', 'completed'],
                    ];
                    if ($st !== '' && isset($byCode[$st])) {
                        $parts = array_merge($parts, $byCode[$st]);
                    }

                    $hay = mb_strtolower(
                        implode(' ', array_unique(array_filter($parts, static fn($p) => $p !== ''))),
                        'UTF-8'
                    );

                    return $hay !== '' && str_contains($hay, $needle);
                })->values();
            }
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $currentPageItems = $mergedData->slice(($page - 1) * $perPage, $perPage)->values();


        $paginatedData = new LengthAwarePaginator(
            $currentPageItems,
            $mergedData->count(),
            $perPage,
            $page,
            [
                'path' => url()->current(),
                'query' => request()->query(),
            ]
        );



        $payuCheckableApplications = $this->loadPayuCheckableApplications(
            $mergedData->pluck('application_id')
        );

        // Ajax
        if (request()->ajax()) {
            return view('user_login.pagination-list', compact('paginatedData', 'payuCheckableApplications'))->render();
        }


        $mstLicences = DB::table('mst_licences')->get();


        return view('user_login.index', compact(
            'loginId',
            'workflows_cl',
            'workflows_present',
            // 'table_applied_form',
            'table_applied_formA',
            // 'table_applied_form',
            // 'renewal_applications',
            'all_form_p',
            'paginatedData',
            'payuCheckableApplications',
            // 'returnapplication',
            'mstLicences',
            'present_license'
        ));
    }

    public function noticeboardcontent($news_id)
    {
        // Fetch the record by ID
        $news = AdminTnelb_Newsboard::find($news_id);

        if (!$news) {
            abort(404, 'Newsboard not found');
        }

        // Pass it to a view
        return view('noticeboardcontent', compact('news'));
    }
}
