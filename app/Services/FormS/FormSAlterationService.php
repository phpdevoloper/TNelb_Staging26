<?php

namespace App\Services\FormS;

use App\Casts\CalendarDate;
use App\Models\CC_Education;
use App\Models\CC_Experience;
use App\Models\CC_Forms_Meta;
use App\Models\Competency\CC_CompetencyMeta;
use App\Services\Competency\ApplicantAddressParts;
use App\Services\Competency\CompetencyDocumentReviewService;
use App\Models\Mst_experience;
use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\CompetencyMetaService;
use App\Services\Competency\CompetencyQcQscService;
use App\Services\Competency\FormPSchema;
use App\Services\Competency\FormWSchema;
use App\Services\Competency\FormWHSchema;
use App\Services\Competency\WorkLicenceNumber;
use App\Models\CC_Proof_doc;
use App\Models\Payment;
use App\Models\TnelbAppsInstitute;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use RuntimeException;

class FormSAlterationService
{
    private const FORM_S_CERT_TABLE = 'cc_forms_cert';

    /** Marker stored on copied parent experience rows (not a newly added alteration row). */
    public const ALT_SRC_EXP_PREFIX = '__ALT_SRC_EXP__:';

    /**
     * File-input keys already bound to an experience row in this request.
     * Packed uploads arrive as 0,1,… even when the new card is a later row.
     *
     * @var array<string, array<string, true>>
     */
    private array $claimedWorkUploads = [];

    public function __construct(
        protected FormSApplicationWorkflowService $workflowService,
        protected FormSDocumentUploadHandler $documentHandler,
        protected FormSDocumentVersionService $documentVersionService,
        protected FormSChildDocumentSnapshotService $childDocumentSnapshot
    ) {}

    /** Competency CC forms this alteration flow currently supports. */
    private const SUPPORTED_FORM_NAMES = ['S', 'W', 'WH', 'H', 'P'];

    /**
     * @return array{ok: bool, message?: string, application?: CC_CompetencyMeta}
     */
    public function verifyParentApplication(string $parentApplicationId, string $loginId): array
    {
        $parentApplicationId = trim($parentApplicationId);
        if ($parentApplicationId === '') {
            return ['ok' => false, 'message' => 'Application ID or Certificate Number is required.'];
        }

        $seed = $this->findParentMeta($parentApplicationId, $loginId);
        if (! $seed) {
            return ['ok' => false, 'message' => 'No valid issued competency certificate application found for your account.'];
        }

        $parent = $this->latestSettledApplicationForCertificate($seed, $loginId);

        if ($this->hasSubmittedPendingAlteration($parent, $loginId)) {
            return ['ok' => false, 'message' => 'An alteration request is already submitted for this certificate.'];
        }

        return ['ok' => true, 'application' => $parent];
    }

    /**
     * Paid N / R / D / A row on the correct form meta table.
     */
    protected function findParentMeta(string $applicationIdOrCertificateNo, string $loginId): ?CC_CompetencyMeta
    {
        $metaService = app(CompetencyMetaService::class);
        $found = $metaService->findModel($applicationIdOrCertificateNo);
        if ($found
            && (string) ($found->login_id ?? '') === $loginId
            && $this->isSupportedPaidParent($found)
        ) {
            return $found;
        }

        foreach (array_keys(CompetencyMetaService::FORM_META_TABLES) as $formName) {
            $class = $metaService->modelClassForForm($formName);
            $row = $class::where('certificate_no', $applicationIdOrCertificateNo)
                ->where('login_id', $loginId)
                ->whereIn('appl_type', ['N', 'R', 'D', 'A'])
                ->orderByDesc('app_id')
                ->first();
            if ($row && $this->isSupportedPaidParent($row)) {
                return $row;
            }
        }

        return null;
    }

    protected function isSupportedPaidParent(CC_CompetencyMeta $row): bool
    {
        $form = strtoupper(trim((string) ($row->form_name ?? '')));
        if ($form === 'H') {
            $form = 'WH';
        }
        if (! in_array($form, self::SUPPORTED_FORM_NAMES, true)) {
            return false;
        }

        $appl = strtoupper(trim((string) ($row->appl_type ?? '')));
        if (! in_array($appl, ['N', 'R', 'D', 'A'], true)) {
            return false;
        }

        return $this->isPaidStatus($row->payment_status ?? null);
    }

    protected function isPaidStatus(mixed $paymentStatus): bool
    {
        return in_array(strtolower(trim((string) $paymentStatus)), ['payment', 'paid', 'y'], true);
    }

    /**
     * Latest settled application for the certificate (approved alteration / renewal
     * wins over the original issued N/R/D). Pending alteration drafts are skipped.
     */
    public function latestSettledApplicationForCertificate(CC_CompetencyMeta $seed, string $loginId): CC_CompetencyMeta
    {
        $class = $this->metaClassFor($seed);
        $lineageIds = $this->collectCertificateLineageIds($seed, $loginId);
        if ($lineageIds === []) {
            return $seed;
        }

        $latest = $class::whereIn('application_id', $lineageIds)
            ->where('login_id', $loginId)
            ->where(function ($q) {
                $q->whereIn('appl_type', ['N', 'R', 'D'])
                    ->orWhere(function ($q2) {
                        $q2->where('appl_type', 'A')
                            ->whereIn('app_status', ['A', 'C']);
                    });
            })
            ->orderByDesc('app_id')
            ->get()
            ->first(fn (CC_CompetencyMeta $row) => $this->isPaidStatus($row->payment_status ?? null));

        return $latest instanceof CC_CompetencyMeta ? $latest : $seed;
    }

    /**
     * @return list<string>
     */
    protected function collectCertificateLineageIds(CC_CompetencyMeta $seed, string $loginId): array
    {
        $class = $this->metaClassFor($seed);
        $ids = [];
        $seen = [];

        $current = $seed;
        while ($current) {
            $id = trim((string) ($current->application_id ?? ''));
            if ($id === '' || isset($seen[$id])) {
                break;
            }
            $seen[$id] = true;
            $ids[] = $id;
            $parentId = trim((string) ($current->old_application ?? ''));
            $current = $parentId !== ''
                ? $class::where('application_id', $parentId)->first()
                : null;
        }

        $queue = $ids;
        while ($queue !== []) {
            $id = array_shift($queue);
            $children = $class::where('login_id', $loginId)
                ->where('old_application', $id)
                ->pluck('application_id');
            foreach ($children as $childId) {
                $childId = trim((string) $childId);
                if ($childId === '' || isset($seen[$childId])) {
                    continue;
                }
                $seen[$childId] = true;
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }

        $certNo = trim((string) ($seed->certificate_no ?? ''));
        if ($certNo !== '') {
            $sameCert = $class::where('login_id', $loginId)
                ->where('certificate_no', $certNo)
                ->pluck('application_id');
            foreach ($sameCert as $certAppId) {
                $certAppId = trim((string) $certAppId);
                if ($certAppId === '' || isset($seen[$certAppId])) {
                    continue;
                }
                $seen[$certAppId] = true;
                $ids[] = $certAppId;
            }
        }

        return $ids;
    }

    protected function hasSubmittedPendingAlteration(CC_CompetencyMeta $parent, string $loginId): bool
    {
        $class = $this->metaClassFor($parent);
        $lineageIds = $this->collectCertificateLineageIds($parent, $loginId);

        $pending = $class::whereIn('old_application', $lineageIds)
            ->where('appl_type', 'A')
            ->where('login_id', $loginId)
            ->where(function ($q) {
                $q->whereIn('app_status', ['P', ''])
                    ->orWhereNull('app_status');
            })
            ->whereIn('payment_status', ['draft', 'payment', 'Y', 'y'])
            ->latest('app_id')
            ->first();

        return $pending && $this->isPaidStatus($pending->payment_status ?? null);
    }

    /** @return class-string<CC_CompetencyMeta> */
    protected function metaClassFor(CC_CompetencyMeta $row): string
    {
        $form = (string) ($row->form_name ?? 'S');

        return app(CompetencyMetaService::class)->modelClassForForm($form);
    }

    protected function findDraftForParent(CC_CompetencyMeta $parent, string $loginId): ?CC_CompetencyMeta
    {
        $class = $this->metaClassFor($parent);

        return $class::where('old_application', $parent->application_id)
            ->where('appl_type', 'A')
            ->where('login_id', $loginId)
            ->where('payment_status', 'draft')
            ->latest('app_id')
            ->first();
    }

    protected function issuedCertificateApplicationId(CC_CompetencyMeta $application): string
    {
        $certService = app(CompetencyCertificateService::class);
        $certTable = $certService->certTableForForm((string) ($application->form_name ?? 'S'))
            ?? self::FORM_S_CERT_TABLE;
        $current = $application;
        $seen = [];

        while ($current instanceof CC_CompetencyMeta) {
            $id = trim((string) ($current->application_id ?? ''));
            if ($id === '' || isset($seen[$id])) {
                break;
            }
            $seen[$id] = true;
            $details = $certService->licenseDetailsFromCertTable($certTable, $id);
            if ($details && trim((string) ($details->license_number ?? '')) !== '') {
                return $id;
            }
            $parentId = trim((string) ($current->old_application ?? ''));
            $current = $parentId !== ''
                ? app(CompetencyMetaService::class)->findModel($parentId)
                : null;
        }

        return (string) $this->workflowService->masterApplication($application)->application_id;
    }

    /**
     * Issued certificates/licences for the logged-in applicant (alteration launcher dropdown).
     *
     * @return list<array{
     *     application_id: string,
     *     certificate_no: string,
     *     date_of_issue: string|null,
     *     valid_from: string|null,
     *     valid_to: string|null,
     *     appl_type: string,
     *     label: string
     * }>
     */
    public function listIssuedCertificatesForLogin(string $loginId, string $formCode = 'S'): array
    {
        $loginId = trim($loginId);
        if ($loginId === '') {
            return [];
        }

        $formCode = strtoupper(trim($formCode));
        $certForm = match ($formCode) {
            'H' => 'WH',
            default => $formCode,
        };

        $certService = app(CompetencyCertificateService::class);
        $metaService = app(CompetencyMetaService::class);
        $certTable = $certService->certTableForForm($certForm);        
        $metaTable = $metaService->tableForForm($certForm);
        if (! $certTable || ! $metaTable) {
            return [];
        }

        $paidStatuses = ['payment', 'paid', 'Y', 'y'];
        $rows = DB::table($certTable.' as c')
            ->join($metaTable.' as m', 'm.application_id', '=', 'c.application_id')
            ->where('m.login_id', $loginId)
            ->whereIn('m.appl_type', ['N', 'R', 'D'])
            ->where(function ($q) use ($paidStatuses) {
                $q->whereIn('m.payment_status', $paidStatuses)
                    ->orWhereRaw("LOWER(TRIM(COALESCE(m.payment_status, ''))) IN ('y','payment','paid')");
            })
            ->whereNotNull('c.certificate_no')
            ->where('c.certificate_no', '!=', '')
            ->orderByDesc('c.valid_to')
            ->orderByDesc('c.dateof_issue')
            ->select(
                'c.application_id',
                'c.certificate_no',
                'c.dateof_issue',
                'c.valid_from',
                'c.valid_to',
                'm.appl_type'
            )
            ->get();

        $fmt = static function ($value): ?string {
            if ($value === null || $value === '') {
                return null;
            }
            try {
                return Carbon::parse($value)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        };

        $fmtDisplay = static function (?string $iso): string {
            if ($iso === null || $iso === '') {
                return '—';
            }
            try {
                return Carbon::parse($iso)->format('d-m-Y');
            } catch (\Throwable $e) {
                return $iso;
            }
        };

        $applLabels = ['N' => 'New', 'R' => 'Renewal', 'D' => 'Digitization', 'A' => 'Alteration'];
        $metaService = app(CompetencyMetaService::class);

        return $rows->map(function ($row) use ($fmt, $fmtDisplay, $applLabels, $metaService, $loginId) {
            $issue = $fmt($row->dateof_issue ?? null);
            $from = $fmt($row->valid_from ?? null);
            $to = $fmt($row->valid_to ?? null);
            $certNo = trim((string) ($row->certificate_no ?? ''));
            $issuedAppId = trim((string) ($row->application_id ?? ''));
            $appl = strtoupper(trim((string) ($row->appl_type ?? '')));
            $resolvedAppId = $issuedAppId;
            $seed = $issuedAppId !== '' ? $metaService->findModel($issuedAppId) : null;
            if ($seed instanceof CC_CompetencyMeta) {
                $latest = $this->latestSettledApplicationForCertificate($seed, $loginId);
                $resolvedAppId = (string) $latest->application_id;
                $appl = strtoupper(trim((string) ($latest->appl_type ?? $appl)));
            }
            $applTxt = $applLabels[$appl] ?? $appl;

            return [
                'application_id' => $resolvedAppId,
                'certificate_no' => $certNo,
                'date_of_issue' => $issue,
                'valid_from' => $from,
                'valid_to' => $to,
                'appl_type' => $appl,
                'label' => trim(
                    $certNo
                    .' ('.$applTxt.')'
                    .' — Issue '.$fmtDisplay($issue)
                    .' | From '.$fmtDisplay($from)
                    .' | To '.$fmtDisplay($to)
                ),
            ];
        })->values()->all();
    }

    /**
     * @param  array{
     *     certificate_no: string,
     *     date_of_issue: mixed,
     *     valid_from: mixed,
     *     valid_to: mixed,
     * }  $certificateDetails
     * @return array{ok: bool, message?: string, application?: CC_CompetencyMeta, certificate_not_found?: bool}
     */
    public function verifyLauncherRequest(string $loginId, string $formName, array $certificateDetails): array
    {
        $certificateNo = trim((string) ($certificateDetails['certificate_no'] ?? ''));
        $dateOfIssue = $certificateDetails['date_of_issue'] ?? null;
        $validFrom = $certificateDetails['valid_from'] ?? null;
        $validTo = $certificateDetails['valid_to'] ?? null;

        if ($certificateNo === '' || $dateOfIssue === null || $dateOfIssue === ''
            || $validFrom === null || $validFrom === ''
            || $validTo === null || $validTo === '') {
            return ['ok' => false, 'message' => 'Certificate number and validity dates are required.'];
        }

        $certTable = app(CompetencyCertificateService::class)->certTableForForm($formName)
            ?? self::FORM_S_CERT_TABLE;

        $cert = app(CompetencyCertificateService::class)->findCertByDetailsInTable(
            $certTable,
            $certificateNo,
            $dateOfIssue,
            $validFrom,
            $validTo
        );

        if (!$cert) {
            return ['ok' => false, 'message' => 'Certificate Details Not Found.', 'certificate_not_found' => true];
        }

        $applicationId = trim((string) ($cert->application_id ?? ''));
        if ($applicationId === '') {
            return ['ok' => false, 'message' => 'Certificate Details Not Found.', 'certificate_not_found' => true];
        }

        $verify = $this->verifyParentApplication($applicationId, $loginId);
        if (!$verify['ok']) {
            return ['ok' => false, 'message' => 'Certificate Details Not Found.', 'certificate_not_found' => true];
        }

        return ['ok' => true, 'application' => $verify['application']];
    }

    public function hasAlterationDraftFor(string $parentApplicationId, string $loginId): bool
    {
        $seed = $this->findParentMeta(trim($parentApplicationId), $loginId)
            ?? app(CompetencyMetaService::class)->findModel(trim($parentApplicationId));
        if (! $seed) {
            return false;
        }

        $class = $this->metaClassFor($seed);
        $lineageIds = $this->collectCertificateLineageIds($seed, $loginId);
        if ($lineageIds === []) {
            $lineageIds = [trim($parentApplicationId)];
        }

        return $class::whereIn('old_application', $lineageIds)
            ->where('appl_type', 'A')
            ->where('login_id', $loginId)
            ->where('payment_status', 'draft')
            ->exists();
    }

    public function markLauncherVerifiedForParent(string $formCode, string $applicationId): void
    {
        session([
            'competency_alt_verified' => [
                'form' => strtoupper(trim($formCode)),
                'application_id' => trim($applicationId),
                'verified_at' => time(),
            ],
        ]);
    }

    public function markLauncherVerified(string $formCode, string $applicationId, array $certificateDetails): void
    {
        session([
            'competency_alt_verified' => [
                'form' => strtoupper(trim($formCode)),
                'application_id' => trim($applicationId),
                'certificate_no' => trim((string) ($certificateDetails['certificate_no'] ?? '')),
                'date_of_issue' => $certificateDetails['date_of_issue'] ?? null,
                'valid_from' => $certificateDetails['valid_from'] ?? null,
                'valid_to' => $certificateDetails['valid_to'] ?? null,
                'verified_at' => time(),
            ],
        ]);
    }

    public function isLauncherVerifiedFor(string $formCode, string $applicationId): bool
    {
        $stored = session('competency_alt_verified');
        if (!is_array($stored)) {
            return false;
        }

        return strtoupper((string) ($stored['form'] ?? '')) === strtoupper(trim($formCode))
            && trim((string) ($stored['application_id'] ?? '')) === trim($applicationId);
    }

    /**
     * Build view payload for the alteration form after certificate verification.
     *
     * @return array<string, mixed>
     */
    public function buildAlterationFormViewData(CC_CompetencyMeta $parent, bool $editableMode = true): array
    {
        $parent = $this->normalizeParentForDisplay($parent);
        $context = $this->loadParentContext($parent);
        $masterApplicationId = (string) $this->workflowService->masterApplication($parent)->application_id;

        $applicationDetails = $this->normalizeApplicationMetaForFormDisplay(
            (object) $parent->toArray()
        );
        // Parent's own saved parts for the locked "current address" block (never the draft's).
        $parentAddressParts = $this->addressPartsForDisplay((object) $parent->toArray());

        if ($context['alterationDraft']) {
            $draft = $this->normalizeParentForDisplay($context['alterationDraft']);
            $applicationDetails->applicant_name = $draft->applicant_name;
            $address = $this->metaAddress($draft);
            $applicationDetails->applicant_address = $address;
            $applicationDetails->applicants_address = $address;
            $applicationDetails->address_parts = $this->addressPartsForDisplay((object) $draft->toArray());
        }

        $applicationDetails = $this->enrichApplicationProofFields(
            $applicationDetails,
            $context['proofApplicationId'] ?? $masterApplicationId
        );
        $applicationDetails = $this->enrichFormPEmployerOnAlterationDisplay(
            $applicationDetails,
            $parent,
            $context['alterationDraft'] ?? null
        );

        return [
            'applicationid' => $parent->application_id,
            'parent_application_id' => $parent->application_id,
            'application_details' => $applicationDetails,
            'parent_application_details' => $parent,
            'parent_address_parts' => $parentAddressParts,
            'edu_details' => $context['eduDetails'],
            'exp_details' => $context['expDetails'],
            'license_details' => $context['licenseDetails'],
            'applicant_photo' => $context['applicantPhoto'] ?? null,
            'proof_doc' => $context['proofDoc'] ?? null,
            'is_alteration_mode' => true,
            'alteration_editable_mode' => $editableMode,
            'alteration_draft' => $context['alterationDraft'],
            'fees_details' => null,
            'form_details' => [],
            'licence_name' => null,
            'queries' => collect(),
        ];
    }

    public function normalizeParentForDisplay(CC_CompetencyMeta $application): CC_CompetencyMeta
    {
        $normalized = clone $application;
        $address = $this->metaAddress($normalized);
        $normalized->applicant_address = $address;
        $normalized->applicants_address = $address;

        return $normalized;
    }

    /** Whitespace / comma-spacing insensitive form used only to decide whether an address really changed. */
    protected function normalizeAddressForCompare(string $address): string
    {
        $address = preg_replace('/\s+/u', ' ', trim($address)) ?? '';

        return trim(preg_replace('/\s*,\s*/u', ', ', $address) ?? '');
    }

    protected function metaAddress(?object $row): string
    {
        if (! $row) {
            return '';
        }

        $address = trim((string) ($row->applicant_address ?? $row->applicants_address ?? ''));

        return strcasecmp($address, 'Not provided') === 0 ? '' : $address;
    }

    protected function requestAlterationAddress(Request $request, string $fallback = ''): string
    {
        $posted = trim((string) $request->input('applicants_address', ''));
        if ($posted === '' || strcasecmp($posted, 'Not provided') === 0) {
            $posted = trim((string) $request->input('applicant_address', ''));
        }
        if ($posted === '' || strcasecmp($posted, 'Not provided') === 0) {
            return $fallback;
        }

        return $posted;
    }

    /**
     * Structured address columns (address_line1 ... pincode) of a stored row; null when empty or missing.
     *
     * @return array<string, string|null>
     */
    protected function rowAddressParts(object $row): array
    {
        $parts = [];
        foreach (ApplicantAddressParts::FIELDS as $field) {
            $value = trim((string) ($row->{$field} ?? ''));
            $parts[$field] = $value === '' ? null : $value;
        }

        return $parts;
    }

    /**
     * Address part columns for the alteration child row: the posted parts (validated) when the address is
     * altered, otherwise a copy of the parent's parts. All parts null when the address is altered through the
     * plain textarea (no part posted), so the child never keeps the parent's stale parts.
     *
     * @return array<string, string|null>
     */
    protected function alterationAddressPartsPayload(
        Request $request,
        CC_CompetencyMeta $parent,
        bool $alterAddress,
        bool $requireComplete
    ): array {
        if (! $alterAddress) {
            return $this->addressPartsForForm($this->rowAddressParts($parent), (string) ($parent->form_name ?? 'S'));
        }

        if (! ApplicantAddressParts::isPresent($request->all())) {
            return $this->addressPartsForForm(
                array_fill_keys(ApplicantAddressParts::FIELDS, null),
                (string) ($parent->form_name ?? 'S')
            );
        }

        $errors = ApplicantAddressParts::errors($request->all(), $requireComplete);
        if ($errors !== []) {
            throw new RuntimeException((string) reset($errors));
        }

        return $this->addressPartsForForm(ApplicantAddressParts::payload($request->all()), (string) ($parent->form_name ?? 'S'));
    }

    /**
     * Keep only the address part columns the form's meta table has (cc_form_{s,w,wh,p}_meta all do today).
     *
     * @param  array<string, string|null>  $parts
     * @return array<string, string|null>
     */
    protected function addressPartsForForm(array $parts, string $formName): array
    {
        if ($parts === []) {
            return [];
        }

        try {
            $class = app(CompetencyMetaService::class)->modelClassForForm($formName !== '' ? $formName : 'S');
            $table = (new $class())->getTable();
        } catch (\Throwable) {
            return [];
        }

        return $this->addressPartsForTable($parts, $table);
    }

    /**
     * Same as FormController::applicantAddressPartsForSave's column filter (listing cached per table, [] on error).
     *
     * @param  array<string, string|null>  $parts
     * @return array<string, string|null>
     */
    protected function addressPartsForTable(array $parts, string $table): array
    {
        static $columnsByTable = [];

        if ($parts === []) {
            return [];
        }

        try {
            $columnsByTable[$table] ??= array_flip(Schema::getColumnListing($table));
        } catch (\Throwable) {
            return [];
        }

        return array_intersect_key($parts, $columnsByTable[$table]);
    }

    /**
     * Saved parts in the shape the applicant-address-fields partial reads (line1 ... pincode); null when none.
     *
     * @return array<string, string>|null
     */
    protected function addressPartsForDisplay(object $row): ?array
    {
        $savedParts = ApplicantAddressParts::payload((array) $row);
        if ($savedParts === []) {
            return null;
        }

        return [
            'line1' => (string) ($savedParts['address_line1'] ?? ''),
            'line2' => (string) ($savedParts['address_line2'] ?? ''),
            'city' => (string) ($savedParts['city'] ?? ''),
            'state' => (string) ($savedParts['state'] ?? ''),
            'district' => (string) ($savedParts['district'] ?? ''),
            'pincode' => (string) ($savedParts['pincode'] ?? ''),
        ];
    }

    /**
     * Map cc_form_*_meta columns to legacy form field names used by Form S blades.
     * Q8 = previous supervisor cert (previous_scc_*), Q9 = wireman cert (wcc_*).
     */
    public function normalizeApplicationMetaForFormDisplay(object $row): object
    {
        $row = clone $row;

        $row->license_name = $row->license_name ?? $row->certificate_name ?? null;
        $address = $this->metaAddress($row);
        $row->applicant_address = $address;
        $row->applicants_address = $address;
        $row->address_parts = $this->addressPartsForDisplay($row);
        $row->previously_number = $row->previously_number ?? $row->previous_scc_no ?? null;
        $row->previously_issue_date = $row->previously_issue_date ?? $row->first_issue_date ?? null;
        $row->previously_valid_from = $row->previously_valid_from ?? $row->scc_from_date ?? null;
        $row->previously_valid_to = $row->previously_valid_to ?? $row->scc_to_date ?? null;
        $row->previously_date = $row->previously_date ?? $row->scc_to_date ?? null;
        $row->competency_certificate_no = $row->competency_certificate_no ?? $row->wcc_no ?? null;
        $row->certificate_no = $row->certificate_no ?? $row->wcc_no ?? null;
        $row->certificate_valid_to = $row->certificate_valid_to ?? $row->wcc_to ?? null;
        $row->certificate_issue_date = $row->certificate_issue_date ?? $row->wcc_issue_date ?? null;
        $row->certificate_valid_from = $row->certificate_valid_from ?? $row->wcc_from ?? null;
        $row->certificate_date = $row->certificate_date ?? $row->wcc_to ?? null;
        $row->license_verify = isset($row->license_verify)
            ? (int) $row->license_verify
            : (! empty($row->previously_number) ? 1 : 0);
        $row->cert_verify = isset($row->cert_verify)
            ? (int) $row->cert_verify
            : (! empty($row->certificate_no) ? 1 : 0);

        return $row;
    }

    public function enrichApplicationWithCertificateDetails(object $application, ?object $licenseDetails): object
    {
        $application = clone $application;

        if (!$licenseDetails) {
            return $application;
        }

        // Issued Form S certificate details are kept separate from Q8/Q9 answers.
        $certificateNo = trim((string) ($licenseDetails->license_number ?? $licenseDetails->certificate_no ?? ''));
        if ($certificateNo !== '') {
            $application->license_number = $certificateNo;
        }

        $issueDate = $licenseDetails->issued_at ?? $licenseDetails->dateof_issue ?? null;
        if ($issueDate) {
            $application->issued_certificate_issue_date = $this->formatDateValue($issueDate);
        }

        $validFrom = $licenseDetails->valid_from ?? $licenseDetails->issued_from ?? null;
        if ($validFrom) {
            $application->issued_certificate_valid_from = $this->formatDateValue($validFrom);
        }

        $validTo = $licenseDetails->valid_to ?? $licenseDetails->expires_at ?? null;
        if ($validTo) {
            $application->issued_certificate_valid_to = $this->formatDateValue($validTo);
        }

        return $application;
    }

    protected function enrichApplicationProofFields(object $application, string $masterApplicationId): object
    {
        $application = clone $application;

        $proofRows = CC_Proof_doc::where('application_id', $masterApplicationId)
            ->where('proof_type', 'pan')
            ->get();

        foreach ($proofRows as $proof) {
            $proofType = strtolower((string) ($proof->proof_type ?? ''));
            if ($proofType === 'pan') {
                if (! empty($proof->proof_no)) {
                    $application->pancard = $proof->proof_no;
                }
                if (! empty($proof->proof_doc)) {
                    $application->pan_doc = $proof->proof_doc;
                    $application->pancard_doc = $proof->proof_doc;
                }
            }
        }

        return $application;
    }

    private function formatDateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function loadParentContext(CC_CompetencyMeta $parent): array
    {
        $alterationDraft = $this->findDraftForParent($parent, (string) $parent->login_id);

        $eduOwnerId = $this->childDocumentSnapshot->preferredEducationApplicationId($parent);
        $expOwnerId = $this->childDocumentSnapshot->preferredExperienceApplicationId($parent);
        $proofOwnerId = $this->childDocumentSnapshot->preferredIdentityProofApplicationId($parent);
        if ($alterationDraft) {
            $eduOwnerId = $this->childDocumentSnapshot->preferredEducationApplicationId($alterationDraft);
            $expOwnerId = $this->childDocumentSnapshot->preferredExperienceApplicationId($alterationDraft);
            $proofOwnerId = $this->childDocumentSnapshot->preferredIdentityProofApplicationId($alterationDraft);
        }

        $eduDetails = CC_Education::where('application_id', $eduOwnerId)
            ->orderByDesc('year_of_passing')
            ->get()
            ->map(function (CC_Education $edu) {
                $row = (object) $edu->toArray();
                $row->id = $edu->edu_id;

                return $row;
            });

        $expDetails = CC_Experience::where('application_id', $expOwnerId)
            ->orderBy('exp_id')
            ->get()
            ->map(function (CC_Experience $exp) {
                $row = (object) $exp->toArray();
                $row->id = $exp->exp_id;
                $row->upload_document = $exp->support_document ?: null;
                $row->company_name = $exp->org_name ?: null;
                $row->releive_document = $exp->relieve_document ?? $exp->releive_document ?? null;

                return $row;
            });

        $parentCertTable = app(CompetencyCertificateService::class)->certTableForForm($parent->form_name ?? 'S')
            ?? self::FORM_S_CERT_TABLE;
        $licenseDetails = app(CompetencyCertificateService::class)->licenseDetailsFromCertTable(
            $parentCertTable,
            $this->issuedCertificateApplicationId($parent)
        );

        $photoSource = $alterationDraft ?: $parent;
        $applicantPhoto = $this->resolveApplicantPhoto($photoSource);
        $proofDoc = $this->resolveApplicantSign($photoSource);

        return [
            'eduDetails' => $eduDetails,
            'expDetails' => $expDetails,
            'licenseDetails' => $licenseDetails,
            'alterationDraft' => $alterationDraft,
            'applicantPhoto' => $applicantPhoto,
            'proofDoc' => $proofDoc,
            'proofApplicationId' => $proofOwnerId,
        ];
    }

    /**
     * Staff applicant detail: master education, merged work rows, media, alteration proofs.
     *
     * @return array{
     *     educationalQualifications: \Illuminate\Support\Collection,
     *     workExperience: Collection,
     *     uploadedPhoto: ?TnelbApplicantPhoto,
     *     uploadedSign: ?TnelbApplicantsSign,
     *     alterationProofs: Collection,
     *     parentApplication: CC_CompetencyMeta
     * }
     */
    public function buildStaffReviewContext(CC_CompetencyMeta $application): array
    {
        return app(CompetencyDocumentReviewService::class)->buildStaffReviewContext($application);
    }

    protected function resolveApplicantPhoto(CC_CompetencyMeta $parent): ?object
    {
        $proofService = app(FormSProofDocumentService::class);

        foreach ($this->mediaApplicationIds($parent) as $applicationId) {
            $photo = $proofService->loadPhotoForView($applicationId);
            if ($photo && trim((string) ($photo->upload_path ?? '')) !== '') {
                return $photo;
            }
        }

        return null;
    }

    protected function resolveApplicantSign(CC_CompetencyMeta $parent): ?object
    {
        $proofService = app(FormSProofDocumentService::class);

        foreach ($this->mediaApplicationIds($parent) as $applicationId) {
            $sign = $proofService->loadSignForView($applicationId);
            if ($sign && trim((string) ($sign->uploaded_doc ?? '')) !== '') {
                return $sign;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function mediaApplicationIds(CC_CompetencyMeta $parent): array
    {
        $ids = [];
        $seen = [];
        $current = $parent;

        while ($current) {
            $appId = trim((string) ($current->application_id ?? ''));
            if ($appId !== '' && !isset($seen[$appId])) {
                $ids[] = $appId;
                $seen[$appId] = true;
            }

            $oldId = trim((string) ($current->old_application ?? ''));
            if ($oldId === '' || isset($seen[$oldId])) {
                break;
            }

            $current = CC_Forms_Meta::findByApplicationId($oldId);
        }

        return $ids;
    }

    public function storeAlterationRequest(Request $request): CC_CompetencyMeta
    {
        $loginId = (string) $request->input('login_id');
        $parentId = trim((string) $request->input('parent_application_id'));

        $verify = $this->verifyParentApplication($parentId, $loginId);
        if (!$verify['ok']) {
            throw new RuntimeException($verify['message'] ?? 'Invalid parent application.');
        }

        /** @var CC_CompetencyMeta $parent */
        $parent = $verify['application'];
        $parentName = trim((string) $parent->applicant_name);
        $parentAddress = $this->metaAddress($parent);
        $newName = trim((string) $request->input('applicant_name', ''));
        $newAddress = $this->requestAlterationAddress($request);

        $alterName = $request->input('alter_name') === '1' || ($newName !== '' && $newName !== $parentName);
        $alterAddress = $request->input('alter_address') === '1'
            || ($newAddress !== '' && $this->normalizeAddressForCompare($newAddress) !== $this->normalizeAddressForCompare($parentAddress));
        $alterWork = $this->requestHasWorkAlteration($request);
        $this->assertWorkLicenceNumbers($request, $parent);

        if (!$alterName && !$alterAddress && !$alterWork) {
            throw new RuntimeException('Make at least one change before submitting the alteration.');
        }

        if ($alterName) {
            if ($newName === '') {
                throw new RuntimeException('Applicant name cannot be empty.');
            }
            $this->assertFormPAlterationApplicantName($parent, $newName);
            if (! $this->alterationHasProof($request, $parent, FormSProofDocumentService::PROOF_NAME_CHANGE, 'name_alteration_proof')) {
                throw new RuntimeException('Supporting proof document is required for name alteration.');
            }
        }

        if ($alterAddress) {
            if ($newAddress === '') {
                throw new RuntimeException('Applicant address cannot be empty.');
            }
            if (! $this->alterationHasProof($request, $parent, FormSProofDocumentService::PROOF_ADDRESS, 'address_alteration_proof')) {
                throw new RuntimeException('Supporting proof document is required for address alteration.');
            }
        }

        $addressParts = $this->alterationAddressPartsPayload($request, $parent, $alterAddress, true);

        // Date of birth always comes from the applicant's registration (tnelb_registers).
        $registeredDob = \App\Models\TnelbRegister::dateOfBirthFor($loginId);
        if ($registeredDob === null) {
            throw new RuntimeException('Your date of birth is not available in your registration. Please update your registration profile before applying.');
        }

        return DB::transaction(function () use (
            $request,
            $parent,
            $loginId,
            $registeredDob,
            $alterName,
            $alterAddress,
            $alterWork,
            $newName,
            $newAddress,
            $parentAddress,
            $addressParts
        ) {
            $child = $this->findDraftForParent($parent, $loginId);

            $formName = (string) ($parent->form_name ?? 'S');
            $certName = (string) ($parent->certificate_name ?? $parent->license_name ?? '');

            $payload = [
                'login_id' => $loginId,
                'applicant_name' => $alterName ? $newName : $parent->applicant_name,
                'fathers_name' => $parent->fathers_name,
                'applicant_email' => $this->resolveAlterationApplicantEmail($request, $parent),
                'applicant_address' => $alterAddress ? $newAddress : $parentAddress,
                ...$addressParts,
                'd_o_b' => $registeredDob,
                'age' => $parent->age,
                'previous_scc_no' => $parent->previous_scc_no ?? $parent->previously_number ?? null,
                'scc_to_date' => $parent->scc_to_date ?? $parent->previously_valid_to ?? null,
                'first_issue_date' => $parent->first_issue_date ?? $parent->previously_issue_date ?? null,
                'scc_from_date' => $parent->scc_from_date ?? $parent->previously_valid_from ?? null,
                'form_name' => $formName,
                'form_id' => $parent->form_id,
                'certificate_name' => $certName,
                'certificate_no' => $parent->certificate_no,
                ...$this->alterationWccSnapshot($parent, $request),
                ...$this->alterationQcQscSnapshot($parent),
                ...$this->alterationFormPMetaSnapshot($parent, $request),
                'appl_type' => 'A',
                'old_application' => $parent->application_id,
                'app_status' => 'P',
                'payment_status' => 'Y',
                'submitted_date' => now(),
                'updated_at' => now(),
            ];

            if ($child) {
                $child->update($payload);
            } else {
                $lastApplication = app(CompetencyMetaService::class)->latestApplicationId();
                $lastNumber = $lastApplication ? (int) substr($lastApplication, -7) : 1111110;
                $newApplicationId = 'A' . $formName . $certName . date('y')
                    . str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);

                $child = CC_Forms_Meta::createForForm($formName, array_merge($payload, [
                    'application_id' => $newApplicationId,
                    'created_at' => now(),
                ]));
            }

            $this->snapshotUnchangedParentDocumentsOntoChild($child, $loginId);

            if ($alterName) {
                if ($request->hasFile('name_alteration_proof')) {
                    $this->storeAlterationProof($child, $request->file('name_alteration_proof'), 'name_proof');
                } else {
                    app(FormSProofDocumentService::class)->syncAlterationProofFromLog($child, 'name_proof');
                }
            }

            if ($alterAddress) {
                if ($request->hasFile('address_alteration_proof')) {
                    $this->storeAlterationProof($child, $request->file('address_alteration_proof'), 'address_proof');
                } else {
                    app(FormSProofDocumentService::class)->syncAlterationProofFromLog($child, 'address_proof');
                }
            }

            if ($alterWork) {
                $this->assertFormSExperienceDateSequence($request);
                if (! FormWSchema::isFormW($formName) && ! FormWHSchema::isFormWH($formName) && ! FormPSchema::isFormP($formName)) {
                    $this->assertFormSCountableExperienceMinimum($parent, $request);
                    $this->assertFormSWorkChronologyAndBoardMeeting($request, $parent, $child, $loginId);
                }
                CC_Experience::where('application_id', $child->application_id)->delete();
                $this->storeWorkExperienceAlterationRows($request, $child, $loginId, $parent);
            } else {
                CC_Experience::where('application_id', $child->application_id)->delete();
                $this->childDocumentSnapshot->copyParentExperienceToChild($child, $loginId);
            }

            Payment::updateOrCreate(
                [
                    'login_id' => $loginId,
                    'application_id' => $child->application_id,
                ],
                [
                    'transaction_id' => 'ALT' . time(),
                    'payment_status' => 'success',
                    'amount' => 0,
                    'form_name' => $child->form_name,
                    'license_name' => $child->certificate_name ?? $child->license_name,
                    'payment_mode' => 'N/A',
                    'late_fees' => 0,
                    'late_months' => 0,
                    'transaction_date' => now()->toDateString(),
                ]
            );

            return $child->fresh();
        });
    }

    public function saveAlterationDraft(Request $request): CC_CompetencyMeta
    {
        $loginId = (string) $request->input('login_id');
        $parentId = trim((string) $request->input('parent_application_id'));

        $verify = $this->verifyParentApplication($parentId, $loginId);
        if (!$verify['ok']) {
            throw new RuntimeException($verify['message'] ?? 'Invalid parent application.');
        }

        /** @var CC_CompetencyMeta $parent */
        $parent = $verify['application'];
        $parentAddress = $this->metaAddress($parent);
        $newName = trim((string) $request->input('applicant_name', $parent->applicant_name));
        $newAddress = $this->requestAlterationAddress($request, $parentAddress);
        $this->assertFormPAlterationApplicantName($parent, $newName);
        $this->assertWorkLicenceNumbers($request, $parent);
        $alterAddress = $request->input('alter_address') === '1'
            || $this->normalizeAddressForCompare($newAddress) !== $this->normalizeAddressForCompare($parentAddress);
        // Draft: format checks only (required parts are enforced on submit).
        $addressParts = $this->alterationAddressPartsPayload($request, $parent, $alterAddress, false);

        return DB::transaction(function () use ($request, $parent, $loginId, $newName, $newAddress, $parentAddress, $addressParts) {
            $child = $this->findOrCreateAlterationDraftChild($parent, $loginId);

            $child->update(array_merge([
                'applicant_name' => $newName !== '' ? $newName : $parent->applicant_name,
                'applicant_email' => $this->resolveAlterationApplicantEmail($request, $parent),
                'applicant_address' => $newAddress !== '' ? $newAddress : $parentAddress,
                'payment_status' => 'draft',
                'app_status' => 'P',
                'updated_at' => now(),
            ], $addressParts, $this->alterationWccSnapshot($parent, $request), $this->alterationQcQscSnapshot($parent), $this->alterationFormPMetaSnapshot($parent, $request)));

            $this->snapshotUnchangedParentDocumentsOntoChild($child, $loginId);

            if ($request->hasFile('name_alteration_proof')) {
                $this->storeAlterationProof($child, $request->file('name_alteration_proof'), 'name_proof');
            }

            if ($request->hasFile('address_alteration_proof')) {
                $this->storeAlterationProof($child, $request->file('address_alteration_proof'), 'address_proof');
            }

            if ($this->requestHasWorkAlteration($request)) {
                CC_Experience::where('application_id', $child->application_id)->delete();
                try {
                    $this->storeWorkExperienceAlterationRows($request, $child, $loginId, $parent);
                } catch (RuntimeException $e) {
                    // Allow partial work rows on draft save.
                }
            } elseif (! CC_Experience::where('application_id', $child->application_id)->exists()) {
                $this->childDocumentSnapshot->copyParentExperienceToChild($child, $loginId);
            }

            return $child->fresh();
        });
    }

    /**
     * Copy parent education and identity proofs onto the alteration application.
     * Unchanged files keep the parent path; parent rows are not updated.
     */
    protected function snapshotUnchangedParentDocumentsOntoChild(CC_CompetencyMeta $child, string $loginId): void
    {
        CC_Education::where('application_id', $child->application_id)->delete();
        $this->childDocumentSnapshot->copyParentEducationToChild($child, $loginId);
        $this->childDocumentSnapshot->copyParentIdentityProofsToChild($child);
        $this->ensureFormPInstitutesOnAlterationChild($child);
    }

    /**
     * Form P training institutes live on tnelb_applicant_institute, not with education.
     * Copy the nearest ancestor rows onto the alteration. Parent rows stay unchanged.
     * If no source rows exist, child institute rows are left as they are.
     */
    public function ensureFormPInstitutesOnAlterationChild(
        CC_CompetencyMeta $child,
        ?string $parentApplicationId = null
    ): void {
        if (! $this->childIsFormPForInstitutes($child) || ! Schema::hasTable('tnelb_applicant_institute')) {
            return;
        }

        $sourceId = $this->instituteSourceApplicationId($child, $parentApplicationId);
        if ($sourceId === null) {
            return;
        }

        $rows = DB::table('tnelb_applicant_institute')
            ->where('application_id', $sourceId)
            ->where(function ($query) {
                $query->where('institute_status', 1)->orWhereNull('institute_status');
            })
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        DB::table('tnelb_applicant_institute')->where('application_id', $child->application_id)->delete();

        foreach ($rows as $row) {
            TnelbAppsInstitute::create([
                'login_id' => $child->login_id,
                'application_id' => $child->application_id,
                'institute_name_address' => $row->institute_name_address,
                'duration' => $row->duration,
                'from_date' => $row->from_date,
                'to_date' => $row->to_date,
                'upload_doc' => $row->upload_doc ?? $row->upload_document ?? null,
                'institute_status' => 1,
            ]);
        }
    }

    private function childIsFormPForInstitutes(CC_CompetencyMeta $child): bool
    {
        return FormPSchema::isFormP($child->form_name ?? null)
            || FormPSchema::isFormP($child->certificate_name ?? null)
            || (int) ($child->form_id ?? 0) === FormPSchema::FORM_ID;
    }

    private function instituteSourceApplicationId(
        CC_CompetencyMeta $child,
        ?string $parentApplicationId = null
    ): ?string {
        $queue = array_values(array_unique(array_filter([
            trim((string) $parentApplicationId),
            trim((string) ($child->old_application ?? '')),
        ])));
        $seen = [trim((string) $child->application_id) => true];

        while ($queue !== []) {
            $currentId = (string) array_shift($queue);
            if ($currentId === '' || isset($seen[$currentId])) {
                continue;
            }
            $seen[$currentId] = true;

            if ($this->applicationHasInstituteRows($currentId)) {
                return $currentId;
            }

            $nextId = $this->parentApplicationIdForInstituteWalk($currentId);
            if ($nextId !== '' && ! isset($seen[$nextId])) {
                $queue[] = $nextId;
            }
        }

        return null;
    }

    private function applicationHasInstituteRows(string $applicationId): bool
    {
        return DB::table('tnelb_applicant_institute')
            ->where('application_id', $applicationId)
            ->where(function ($query) {
                $query->where('institute_status', 1)->orWhereNull('institute_status');
            })
            ->exists();
    }

    private function parentApplicationIdForInstituteWalk(string $applicationId): string
    {
        $parent = CC_Forms_Meta::findByApplicationId($applicationId);
        if ($parent) {
            return trim((string) ($parent->old_application ?? ''));
        }

        if (Schema::hasTable('tnelb_form_p')) {
            $legacy = DB::table('tnelb_form_p')->where('application_id', $applicationId)->first();
            if ($legacy) {
                return trim((string) ($legacy->old_application ?? ''));
            }
        }

        return '';
    }

    /**
     * Match Form P new/renew: applicant name is letters and spaces only.
     * S / W / WH alteration names are unchanged.
     */
    protected function assertFormPAlterationApplicantName(CC_CompetencyMeta $parent, string $name): void
    {
        if (! FormPSchema::isFormP($parent->form_name ?? null)
            && ! FormPSchema::isFormP($parent->certificate_name ?? null)) {
            return;
        }

        $name = trim($name);
        if ($name === '') {
            return;
        }

        if (! preg_match('/^[A-Za-z\s]+$/', $name)) {
            throw new RuntimeException('Only alphabets and spaces are allowed.');
        }
    }

    /**
     * Form P “Name of the employer” lives on employer_detail (posted as employer_name).
     * Alteration create/update does not go through FormController, so copy it here.
     * Returns [] for S/W/WH so those forms are unchanged.
     *
     * @return array{employer_detail?: ?string}
     */
    protected function alterationFormPMetaSnapshot(CC_CompetencyMeta $parent, ?Request $request = null): array
    {
        if (! FormPSchema::isFormP($parent->form_name ?? null)
            && ! FormPSchema::isFormP($parent->certificate_name ?? null)) {
            return [];
        }

        if (! Schema::hasColumn(FormPSchema::META_TABLE, 'employer_detail')) {
            return [];
        }

        $posted = '';
        if ($request) {
            if ($request->exists('employer_name')) {
                $posted = trim((string) $request->input('employer_name', ''));
            } elseif ($request->exists('employer_detail')) {
                $posted = trim((string) $request->input('employer_detail', ''));
            }
        }

        $fromParent = $this->formPEmployerDetailFromSource($parent);

        return [
            'employer_detail' => $posted !== '' ? $posted : ($fromParent !== '' ? $fromParent : null),
        ];
    }

    protected function formPEmployerDetailFromSource(object $source): string
    {
        $value = trim((string) ($source->employer_detail ?? $source->employer_name ?? ''));
        if ($value !== '') {
            return $value;
        }

        $applicationId = trim((string) ($source->application_id ?? ''));
        $parentId = trim((string) ($source->old_application ?? ''));
        $ids = array_values(array_filter([$applicationId, $parentId]));
        if ($ids === []) {
            return '';
        }

        if (Schema::hasTable(FormPSchema::META_TABLE) && Schema::hasColumn(FormPSchema::META_TABLE, 'employer_detail')) {
            $value = trim((string) (DB::table(FormPSchema::META_TABLE)
                ->whereIn('application_id', $ids)
                ->orderByDesc('app_id')
                ->value('employer_detail') ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        if (Schema::hasTable('tnelb_form_p')) {
            $value = trim((string) (DB::table('tnelb_form_p')
                ->whereIn('application_id', $ids)
                ->orderByDesc('id')
                ->value('employer_detail') ?? ''));
        }

        return $value;
    }

    protected function enrichFormPEmployerOnAlterationDisplay(
        object $applicationDetails,
        CC_CompetencyMeta $parent,
        ?CC_CompetencyMeta $draft = null
    ): object {
        if (! FormPSchema::isFormP($parent->form_name ?? $applicationDetails->form_name ?? null)
            && ! FormPSchema::isFormP($parent->certificate_name ?? null)) {
            return $applicationDetails;
        }

        $employer = '';
        if ($draft) {
            $employer = $this->formPEmployerDetailFromSource($draft);
        }
        if ($employer === '') {
            $employer = $this->formPEmployerDetailFromSource($parent);
        }

        $applicationDetails->employer_detail = $employer;
        $applicationDetails->employer_name = $employer;

        return $applicationDetails;
    }

    /**
     * Point 9 WCC number posts as competency_certificate_no and is stored as wcc_no.
     * Alteration copies parent WCC details; posted values win when present.
     *
     * @return array{wcc_no: ?string, wcc_issue_date: mixed, wcc_from: mixed, wcc_to: mixed}
     */
    protected function alterationWccSnapshot(CC_CompetencyMeta $parent, ?Request $request = null): array
    {
        $postedNo = $request ? trim((string) $request->input('competency_certificate_no', '')) : '';
        $postedIssue = $request ? trim((string) $request->input('certificate_issue_date', '')) : '';
        $postedFrom = $request ? trim((string) $request->input('certificate_valid_from', '')) : '';
        $postedTo = $request ? trim((string) $request->input('certificate_valid_to', '')) : '';
        $parentNo = trim((string) ($parent->wcc_no ?? ''));

        return [
            'wcc_no' => $postedNo !== '' ? $postedNo : ($parentNo !== '' ? $parentNo : null),
            'wcc_issue_date' => $postedIssue !== ''
                ? $postedIssue
                : ($parent->wcc_issue_date ?? $parent->certificate_issue_date ?? null),
            'wcc_from' => $postedFrom !== ''
                ? $postedFrom
                : ($parent->wcc_from ?? $parent->certificate_valid_from ?? null),
            'wcc_to' => $postedTo !== ''
                ? $postedTo
                : ($parent->wcc_to ?? $parent->certificate_valid_to ?? null),
        ];
    }

    /**
     * Copy parent QC/QSC eligibility onto the alteration application.
     * Reads the parent meta chain and tnelb_cc_digitization (digitised parents
     * often have the flags only on the digitisation row).
     *
     * @return array{qc: int, qsc: int}
     */
    protected function alterationQcQscSnapshot(CC_CompetencyMeta $parent): array
    {
        return app(CompetencyQcQscService::class)->inheritedFlagsFromMeta($parent);
    }

    protected function qcEligibilityFlag(mixed $value): int
    {
        return ((int) $value === 1) ? 1 : 0;
    }

    private function resolveAlterationApplicantEmail(Request $request, CC_CompetencyMeta $parent): ?string
    {
        $posted = trim((string) $request->input('applicant_email', ''));
        if ($posted !== '') {
            return $posted;
        }

        $existing = trim((string) ($parent->applicant_email ?? ''));

        return $existing !== '' ? $existing : null;
    }

    protected function findOrCreateAlterationDraftChild(CC_CompetencyMeta $parent, string $loginId): CC_CompetencyMeta
    {
        $child = $this->findDraftForParent($parent, $loginId);

        if ($child) {
            return $child;
        }

        $formName = (string) ($parent->form_name ?? 'S');
        $certName = (string) ($parent->certificate_name ?? $parent->license_name ?? '');
        $parentAddress = $this->metaAddress($parent);

        $lastApplication = app(CompetencyMetaService::class)->latestApplicationId();
        $lastNumber = $lastApplication ? (int) substr($lastApplication, -7) : 1111110;
        $newApplicationId = 'A' . $formName . $certName . date('y')
            . str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);

        return CC_Forms_Meta::createForForm($formName, [
            'application_id' => $newApplicationId,
            'login_id' => $loginId,
            'applicant_name' => $parent->applicant_name,
            'fathers_name' => $parent->fathers_name,
            'applicant_email' => $parent->applicant_email,
            'applicant_address' => $parentAddress,
            ...$this->addressPartsForForm($this->rowAddressParts($parent), $formName),
            'd_o_b' => \App\Models\TnelbRegister::dateOfBirthFor($loginId) ?? $parent->d_o_b,
            'age' => $parent->age,
            'previous_scc_no' => $parent->previous_scc_no ?? $parent->previously_number ?? null,
            'scc_to_date' => $parent->scc_to_date ?? $parent->previously_valid_to ?? null,
            'first_issue_date' => $parent->first_issue_date ?? $parent->previously_issue_date ?? null,
            'scc_from_date' => $parent->scc_from_date ?? $parent->previously_valid_from ?? null,
            'form_name' => $formName,
            'form_id' => $parent->form_id,
            'certificate_name' => $certName,
            'certificate_no' => $parent->certificate_no,
            ...$this->alterationWccSnapshot($parent),
            ...$this->alterationQcQscSnapshot($parent),
            ...$this->alterationFormPMetaSnapshot($parent),
            'appl_type' => 'A',
            'old_application' => $parent->application_id,
            'app_status' => 'P',
            'payment_status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function storeAlterationProof(CC_CompetencyMeta $child, UploadedFile $file, string $documentType): void
    {
        app(FormSProofDocumentService::class)->saveAlterationProofUpload($child, $file, $documentType);
    }

    protected function alterationHasProof(
        Request $request,
        CC_CompetencyMeta $parent,
        string $proofName,
        string $uploadField
    ): bool {
        if ($request->hasFile($uploadField)) {
            return true;
        }

        $draft = $this->findDraftForParent($parent, (string) $parent->login_id);

        if (! $draft) {
            return false;
        }

        return app(FormSProofDocumentService::class)->hasProofDocument(
            $draft->application_id,
            $proofName,
            FormSProofDocumentService::ALTERATION_APP_TYPE
        );
    }

    /**
     * Form S / W / WH: posted contractor Licence No (work_licence_number[]) must be letters/digits, max 20.
     * Blank stays allowed; Form P (no contractor rows) is unaffected.
     */
    protected function assertWorkLicenceNumbers(Request $request, CC_CompetencyMeta $parent): void
    {
        $errors = WorkLicenceNumber::errors($request->input(), (string) ($parent->form_name ?? 'S'));
        if ($errors !== []) {
            throw new RuntimeException(reset($errors));
        }
    }

    protected function requestHasNewWorkRows(Request $request): bool
    {
        return $this->collectNewWorkRowIndexes($request) !== [];
    }

    protected function requestHasWorkAlteration(Request $request): bool
    {
        return $this->collectNewWorkRowIndexes($request) !== []
            || $this->collectChangedExistingWorkRowIndexes($request) !== [];
    }

    /**
     * @return list<int|string>
     */
    protected function collectNewWorkRowIndexes(Request $request): array
    {
        $workIds = (array) $request->input('work_id', []);
        $existingFlags = (array) $request->input('fs_alt_existing_work', []);
        $employers = $this->requestEmployers($request);
        $designations = (array) $request->input('designation', []);
        $indexes = [];

        foreach (array_keys($employers) as $key) {
            if ($this->isExistingWorkRowIndex($workIds, $existingFlags, $key)) {
                continue;
            }
            $orgName = trim((string) ($employers[$key] ?? ''));
            $designation = trim((string) ($designations[$key] ?? ''));
            if ($orgName !== '' && $designation !== '') {
                $indexes[] = $key;
            }
        }

        return $indexes;
    }

    /**
     * @return list<int|string>
     */
    protected function collectExistingWorkRowIndexes(Request $request): array
    {
        $workIds = (array) $request->input('work_id', []);
        $existingFlags = (array) $request->input('fs_alt_existing_work', []);
        $employers = $this->requestEmployers($request);
        $designations = (array) $request->input('designation', []);
        $indexes = [];

        foreach (array_keys($employers) as $key) {
            if (! $this->isExistingWorkRowIndex($workIds, $existingFlags, $key)) {
                continue;
            }
            $orgName = trim((string) ($employers[$key] ?? ''));
            $designation = trim((string) ($designations[$key] ?? ''));
            if ($orgName !== '' && $designation !== '') {
                $indexes[] = $key;
            }
        }

        return $indexes;
    }

    /**
     * Existing rows that differ from master (or include a new document upload).
     *
     * @return list<int|string>
     */
    protected function collectChangedExistingWorkRowIndexes(Request $request): array
    {
        $changed = [];
        foreach ($this->collectExistingWorkRowIndexes($request) as $key) {
            if (! $this->existingWorkRowIsTillDate($request, $key)) {
                continue;
            }
            if ($this->existingWorkRowChangedFromMaster($request, $key)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    protected function existingWorkRowIsTillDate(Request $request, int|string $key): bool
    {
        $workIds = (array) $request->input('work_id', []);
        $expId = (int) ($workIds[$key] ?? 0);
        $master = $expId > 0 ? CC_Experience::find($expId) : null;
        if ($master) {
            return $this->experienceIsTillDate($master);
        }

        $tillFlags = (array) $request->input('work_to_till_date', []);

        return FormSWorkTillDate::isChecked($tillFlags[$key] ?? '0');
    }

    protected function experienceIsTillDate(?CC_Experience $row): bool
    {
        if (! $row) {
            return false;
        }
        if ((int) ($row->work_to_till_date ?? 0) === 1) {
            return true;
        }

        return ! empty($row->from_date) && empty($row->to_date);
    }

    protected function assertExperienceToDateNotFuture(string $toDate): string
    {
        $toDate = trim($toDate);
        if ($toDate === '') {
            return '';
        }

        try {
            $parsed = Carbon::parse($toDate)->startOfDay();
        } catch (\Throwable $e) {
            throw new RuntimeException('To date is invalid.');
        }

        if ($parsed->gt(Carbon::today())) {
            throw new RuntimeException('To date cannot be a future date.');
        }

        return $parsed->toDateString();
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function requestEmployers(Request $request): array
    {
        $employers = (array) $request->input('work_employer_name', []);
        if ($employers === []) {
            $employers = (array) $request->input('work_level', []);
        }

        return $employers;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function requestOrgAddresses(Request $request): array
    {
        $addresses = (array) $request->input('work_org_address', []);
        if ($addresses === []) {
            $addresses = (array) $request->input('work_organisation_address', []);
        }

        return $addresses;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function requestNatures(Request $request): array
    {
        $natures = (array) $request->input('work_nature', []);
        if ($natures === []) {
            $natures = (array) $request->input('work_nature_of_work', []);
        }

        return $natures;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function requestVoltages(Request $request): array
    {
        $voltages = (array) $request->input('work_voltage_level', []);
        if ($voltages === []) {
            $voltages = (array) $request->input('work_voltage', []);
        }

        return $voltages;
    }

    protected function isExistingWorkRowIndex(array $workIds, array $existingFlags, int|string $key): bool
    {
        if (! empty($workIds[$key])) {
            return true;
        }

        return ! empty($existingFlags[$key]) && (string) $existingFlags[$key] === '1';
    }

    protected function existingWorkRowChangedFromMaster(Request $request, int|string $key): bool
    {
        $workIds = (array) $request->input('work_id', []);
        $expId = (int) ($workIds[$key] ?? 0);
        if ($expId <= 0) {
            return true;
        }

        $master = CC_Experience::find($expId);
        if (! $master) {
            return true;
        }

        if ($this->requestHasWorkDocumentUpload($request, $key)) {
            return true;
        }

        $employers = $this->requestEmployers($request);
        $designations = (array) $request->input('designation', []);
        $empTypes = (array) $request->input('work_employment_type', []);
        $orgAddresses = $this->requestOrgAddresses($request);
        $fromDates = (array) $request->input('work_date_from', []);
        $toDates = (array) $request->input('work_date_to', []);
        $natures = $this->requestNatures($request);
        $voltages = $this->requestVoltages($request);
        $kvas = (array) $request->input('work_transformer_kva', []);

        $norm = static function ($value): string {
            return trim((string) ($value ?? ''));
        };
        $normDate = static function ($value): string {
            $raw = trim((string) ($value ?? ''));
            if ($raw === '') {
                return '';
            }
            try {
                return Carbon::parse($raw)->toDateString();
            } catch (\Throwable $e) {
                return $raw;
            }
        };

        $masterFrom = $master->from_date ? Carbon::parse($master->from_date)->toDateString() : '';
        $masterTo = $master->to_date ? Carbon::parse($master->to_date)->toDateString() : '';

        return $norm($employers[$key] ?? '') !== $norm($master->org_name)
            || $norm($designations[$key] ?? '') !== $norm($master->designation)
            || $norm($empTypes[$key] ?? '') !== $norm($master->emp_type)
            || $norm($orgAddresses[$key] ?? '') !== $norm($master->org_address)
            || $normDate($fromDates[$key] ?? '') !== $masterFrom
            || $normDate($toDates[$key] ?? '') !== $masterTo
            || $norm($natures[$key] ?? '') !== $norm($master->nature_work)
            || $norm($voltages[$key] ?? '') !== $norm($master->voltage_level)
            || $norm($kvas[$key] ?? '') !== $norm($master->transformer_kva);
    }

    protected function requestHasWorkDocumentUpload(Request $request, int|string $key): bool
    {
        foreach (['work_document', 'work_relieving_letter'] as $field) {
            $file = $request->file($field);
            if (is_array($file) && isset($file[$key]) && $file[$key] instanceof UploadedFile && $file[$key]->isValid()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Form S §7a — consecutive experience periods in the posted previous rows must not overlap.
     * Each subsequent From date must be strictly after the previous row's To date.
     */
    /**
     * Alteration submits finalise the application straight away, so new or changed work rows must pass
     * the same checks as a new application: experience from age 18, no future dates, and the §7b board
     * meeting must match the Board records. Rows identical to ones on the user's finalised record
     * (the parent certificate's rows) are exempt. The Date of Birth cannot be altered here, so the
     * parent's is used.
     */
    protected function assertFormSWorkChronologyAndBoardMeeting(Request $request, CC_CompetencyMeta $parent, $child, string $loginId): void
    {
        $carried = FormSSubmissionGuard::carriedOverRows($loginId, (string) ($child->application_id ?? ''), false);
        $errors = FormSSubmissionGuard::chronologyErrorsForRequest($request, CalendarDate::ymd($parent->d_o_b), $carried)
            + FormSSubmissionGuard::boardErrorsForRequest($request, $carried);

        if ($errors !== []) {
            throw new RuntimeException((string) reset($errors));
        }
    }

    protected function assertFormSExperienceDateSequence(Request $request): void
    {
        $fromDates = (array) $request->input('work_date_from', []);
        $toDates = (array) $request->input('work_date_to', []);
        $tillFlags = (array) $request->input('work_to_till_date', []);
        $sections = (array) $request->input('work_exp_section', []);
        $today = Carbon::now()->startOfDay();
        $periods = [];

        foreach (array_keys($fromDates) as $key) {
            if (strtolower(trim((string) ($sections[$key] ?? ''))) === 'current') {
                continue;
            }

            $fromRaw = trim((string) ($fromDates[$key] ?? ''));
            $toRaw = trim((string) ($toDates[$key] ?? ''));
            $tillRaw = $tillFlags[$key] ?? '0';
            $isTill = FormSWorkTillDate::isChecked($tillRaw);
            if ($fromRaw === '') {
                continue;
            }
            if ($toRaw === '' && ! $isTill) {
                continue;
            }

            try {
                $from = Carbon::parse($fromRaw)->startOfDay();
                $toEff = $toRaw !== ''
                    ? $toRaw
                    : (FormSWorkTillDate::toDateString($tillRaw, $today->toDateString()) ?? $today->toDateString());
                $to = Carbon::parse($toEff)->startOfDay();
            } catch (\Throwable $e) {
                continue;
            }

            if ($to->lt($from)) {
                continue;
            }

            if (! $isTill && $to->gt($today)) {
                throw new RuntimeException('To date cannot be a future date.');
            }

            $periods[] = [
                'from' => $from,
                'to' => $to,
            ];
        }

        for ($i = 1, $n = count($periods); $i < $n; $i++) {
            $prev = $periods[$i - 1];
            $curr = $periods[$i];
            if ($curr['from']->lte($prev['to'])) {
                throw new RuntimeException(
                    'From date must be after the previous row\'s To date ('.$prev['to']->format('d-M-Y').'). Experience periods must not overlap.'
                );
            }
        }
    }

    /**
     * Combined experience total for alteration: parent (master) rows + request overrides + new rows.
     * Voltage "Up to 650V" does not count; overall countable total must be ≥ 730 inclusive days.
     */
    protected function assertFormSCountableExperienceMinimum(CC_CompetencyMeta $parent, Request $request): void
    {
        $totalDays = 0;
        $anyCountable = false;
        $anyDatedExcluded650v = false;
        $today = Carbon::now()->startOfDay();

        $masterId = $this->childDocumentSnapshot->experienceSourceApplicationId($parent);
        $existing = CC_Experience::where('application_id', $masterId)->orderBy('exp_id')->get();

        $workIds = (array) $request->input('work_id', []);
        $fromDates = (array) $request->input('work_date_from', []);
        $toDates = (array) $request->input('work_date_to', []);
        $tillFlags = (array) $request->input('work_to_till_date', []);
        $sections = (array) $request->input('work_exp_section', []);
        $voltages = $this->requestVoltages($request);
        $existingIndexes = $this->collectExistingWorkRowIndexes($request);
        $overrideByExpId = [];
        foreach ($existingIndexes as $key) {
            $expId = (int) ($workIds[$key] ?? 0);
            if ($expId > 0) {
                $overrideByExpId[$expId] = $key;
            }
        }

        foreach ($existing as $exp) {
            $expId = (int) ($exp->exp_id ?? 0);
            if (isset($overrideByExpId[$expId])) {
                $key = $overrideByExpId[$expId];
                if (strtolower(trim((string) ($sections[$key] ?? ''))) === 'current') {
                    continue;
                }
                $fromRaw = trim((string) ($fromDates[$key] ?? ''));
                $toRaw = trim((string) ($toDates[$key] ?? ''));
                $voltage = strtolower(trim((string) ($voltages[$key] ?? '')));
            } else {
                $fromRaw = trim((string) ($exp->from_date ?? ''));
                $toRaw = trim((string) ($exp->to_date ?? ''));
                $voltage = strtolower(trim((string) ($exp->voltage_level ?? '')));
            }

            if ($fromRaw === '') {
                continue;
            }

            try {
                $from = Carbon::parse($fromRaw)->startOfDay();
                $to = $toRaw !== ''
                    ? Carbon::parse($toRaw)->startOfDay()
                    : $today;
            } catch (\Throwable $e) {
                continue;
            }

            if ($to->lt($from)) {
                continue;
            }

            if ($voltage === 'up_to_650v') {
                $anyDatedExcluded650v = true;
                continue;
            }

            $anyCountable = true;
            $totalDays += $from->diffInDays($to) + 1;
        }

        $indexes = $this->collectNewWorkRowIndexes($request);

        foreach ($indexes as $key) {
            if (strtolower(trim((string) ($sections[$key] ?? ''))) === 'current') {
                continue;
            }

            $fromRaw = trim((string) ($fromDates[$key] ?? ''));
            $toRaw = trim((string) ($toDates[$key] ?? ''));
            $tillRaw = $tillFlags[$key] ?? '0';
            $isTill = FormSWorkTillDate::isChecked($tillRaw);
            if ($fromRaw === '') {
                continue;
            }
            if ($toRaw === '' && ! $isTill) {
                continue;
            }

            try {
                $from = Carbon::parse($fromRaw)->startOfDay();
                $toEff = $toRaw !== ''
                    ? $toRaw
                    : (FormSWorkTillDate::toDateString($tillRaw, $today->toDateString()) ?? $today->toDateString());
                $to = Carbon::parse($toEff)->startOfDay();
            } catch (\Throwable $e) {
                continue;
            }

            if ($to->lt($from)) {
                continue;
            }

            $voltage = strtolower(trim((string) ($voltages[$key] ?? '')));
            if ($voltage === 'up_to_650v') {
                $anyDatedExcluded650v = true;
                continue;
            }

            $anyCountable = true;
            $totalDays += $from->diffInDays($to) + 1;
        }

        $needsTwoYears = $anyCountable || $anyDatedExcluded650v;
        if ($needsTwoYears && $totalDays < 730) {
            throw new RuntimeException(
                (! $anyCountable && $anyDatedExcluded650v)
                    ? 'Experience with Voltage Level "Up to 650V" is not counted. Add experience above 650V totaling at least 2 years.'
                    : 'Minimum 2 Years Experience needed across all entries (Voltage up to 650V is not counted).'
            );
        }
    }

    /**
     * Persist a full experience snapshot on the alteration application:
     * copied parent rows (path-only) plus newly added rows (upload only if a new file was chosen).
     */
    protected function storeWorkExperienceAlterationRows(
        Request $request,
        CC_CompetencyMeta $child,
        string $loginId,
        CC_CompetencyMeta $parent
    ): void {
        $newIndexes = $this->collectNewWorkRowIndexes($request);
        $existingIndexes = $this->collectExistingWorkRowIndexes($request);
        $editedIndexes = $this->collectChangedExistingWorkRowIndexes($request);

        if ($newIndexes === [] && $editedIndexes === []) {
            throw new RuntimeException('Edit an existing work experience entry or add a new one.');
        }

        $created = 0;
        $copiedSourceIds = [];
        $this->claimedWorkUploads = [];
        $masterId = $this->childDocumentSnapshot->experienceSourceApplicationId($parent);

        foreach ($existingIndexes as $key) {
            $postedId = (int) (($request->input('work_id', [])[$key] ?? 0));
            $found = $postedId > 0 ? CC_Experience::find($postedId) : null;
            $parentExp = $this->childDocumentSnapshot->resolveParentExperienceFromPostedId($found, $masterId);
            $isTillDateRow = $parentExp && (
                (int) ($parentExp->work_to_till_date ?? 0) === 1
                || (! empty($parentExp->from_date) && empty($parentExp->to_date))
            );
            if ($parentExp && ! $isTillDateRow) {
                continue;
            }
            if ($this->createAlterationExperienceRow($request, $child, $loginId, $key, true)) {
                $created++;
                if ($parentExp) {
                    $copiedSourceIds[(int) $parentExp->exp_id] = true;
                }
            }
        }

        $parentRows = CC_Experience::where('application_id', $masterId)->orderBy('exp_id')->get();
        foreach ($parentRows as $parentExp) {
            $parentExpId = (int) ($parentExp->exp_id ?? 0);
            if ($parentExpId <= 0 || isset($copiedSourceIds[$parentExpId])) {
                continue;
            }
            if ($this->copyParentExperienceRowToChild($child, $loginId, $parentExp)) {
                $created++;
                $copiedSourceIds[$parentExpId] = true;
            }
        }

        foreach ($newIndexes as $key) {
            if ($this->createAlterationExperienceRow($request, $child, $loginId, $key, false)) {
                $created++;
            }
        }

        if ($created === 0) {
            throw new RuntimeException('Edit an existing work experience entry or add a new one.');
        }
    }

    /** @deprecated Use storeWorkExperienceAlterationRows */
    protected function storeNewExperienceRows(Request $request, CC_CompetencyMeta $child, string $loginId): void
    {
        $parent = CC_Forms_Meta::findByApplicationId((string) ($child->old_application ?? ''));
        if (! $parent) {
            throw new RuntimeException('Parent application not found for alteration.');
        }
        $this->storeWorkExperienceAlterationRows($request, $child, $loginId, $parent);
    }

    protected function copyParentExperienceRowToChild(
        CC_CompetencyMeta $child,
        string $loginId,
        CC_Experience $parentExp
    ): bool {
        $orgName = trim((string) ($parentExp->org_name ?? ''));
        $designation = trim((string) ($parentExp->designation ?? ''));
        if ($orgName === '' || $designation === '') {
            return false;
        }

        CC_Experience::create([
            'login_id' => $loginId,
            'application_id' => $child->application_id,
            'emp_type' => $parentExp->emp_type,
            'emp_cate' => $parentExp->emp_cate,
            'member_name' => $parentExp->member_name,
            'org_name' => $orgName,
            'org_address' => $parentExp->org_address,
            'designation' => $designation,
            'from_date' => $parentExp->from_date,
            'to_date' => $parentExp->to_date,
            'work_to_till_date' => (int) ($parentExp->work_to_till_date ?? 0),
            'total_y' => $parentExp->total_y,
            'total_m' => $parentExp->total_m,
            'total_d' => $parentExp->total_d,
            'total_exp' => $parentExp->total_exp,
            'nature_work' => $parentExp->nature_work,
            'voltage_level' => $parentExp->voltage_level,
            'transformer_kva' => $parentExp->transformer_kva,
            'board_meeting_details' => $parentExp->board_meeting_details,
            'board_meeting_date' => $parentExp->board_meeting_date,
            'support_document' => $parentExp->support_document,
            'relieve_document' => $parentExp->relieve_document ?? $parentExp->releive_document,
        ]);

        return true;
    }

    protected function createAlterationExperienceRow(
        Request $request,
        CC_CompetencyMeta $child,
        string $loginId,
        int|string $key,
        bool $isExistingRow
    ): bool {
        $employers = $this->requestEmployers($request);
        $designations = (array) $request->input('designation', []);
        $orgName = trim((string) ($employers[$key] ?? ''));
        $designation = trim((string) ($designations[$key] ?? ''));

        $empTypes = (array) $request->input('work_employment_type', []);
        $orgAddresses = $this->requestOrgAddresses($request);
        $fromDates = (array) $request->input('work_date_from', []);
        $toDates = (array) $request->input('work_date_to', []);
        $tillFlags = (array) $request->input('work_to_till_date', []);
        $durY = (array) $request->input('work_duration_y', []);
        $durM = (array) $request->input('work_duration_m', []);
        $durD = (array) $request->input('work_duration_d', []);
        $totals = (array) $request->input('work_experience_total', []);
        $natures = $this->requestNatures($request);
        $voltages = $this->requestVoltages($request);
        $kvas = (array) $request->input('work_transformer_kva', []);
        $workIds = (array) $request->input('work_id', []);
        $meetingDetails = (array) $request->input('work_board_meeting_details', []);
        $meetingDates = (array) $request->input('work_board_meeting_date', []);
        $contractorCats = (array) $request->input('work_contractor_category', []);
        $licenceNos = (array) $request->input('work_licence_number', []);

        $postedExpId = $isExistingRow ? (int) ($workIds[$key] ?? 0) : 0;
        $postedExp = $postedExpId > 0 ? CC_Experience::find($postedExpId) : null;
        $immediateParent = $this->workflowService->masterApplication($child);
        $parentId = $this->childDocumentSnapshot->experienceSourceApplicationId($immediateParent);
        $master = $this->childDocumentSnapshot->resolveParentExperienceFromPostedId($postedExp, $parentId);
        $isExistingTillMaster = $isExistingRow && $this->experienceIsTillDate($master);

        if ($isExistingTillMaster) {
            $orgName = trim((string) ($master->org_name ?? ''));
            $designation = trim((string) ($master->designation ?? ''));
        }

        if ($orgName === '' || $designation === '') {
            return false;
        }

        $empCate = null;
        $memberName = null;
        $cat = trim((string) ($contractorCats[$key] ?? ''));
        // Letters/digits in capitals (validated up front by assertWorkLicenceNumbers()).
        $licence = WorkLicenceNumber::normalise($licenceNos[$key] ?? '');
        $empType = strtolower(trim((string) ($empTypes[$key] ?? '')));
        if ($empType === 'board_member_tnelb') {
            $postedMember = trim((string) (((array) $request->input('work_board_member_name', []))[$key] ?? ''));
            $memberName = $postedMember !== '' ? $postedMember : null;
        } elseif ($cat !== '' || $licence !== '') {
            $empCate = $cat . ($licence !== '' ? '||' . $licence : '');
        }

        $boardDetails = trim((string) ($meetingDetails[$key] ?? ''));
        $totalY = (int) ($durY[$key] ?? 0);
        $totalM = (int) ($durM[$key] ?? 0);
        $totalD = (int) ($durD[$key] ?? 0);
        $totalExp = trim((string) ($totals[$key] ?? ''));
        if ($totalExp === '' && $master && $master->total_exp !== null && $master->total_exp !== '') {
            $totalExp = (string) $master->total_exp;
        }

        $empTypeVal = $empTypes[$key] ?? null;
        $orgAddressVal = $orgAddresses[$key] ?? null;
        $fromDateVal = $fromDates[$key] ?? null;
        $natureVal = $natures[$key] ?? null;
        $voltageVal = $voltages[$key] ?? null;
        $kvaVal = $kvas[$key] ?? null;
        $boardDetailsVal = $boardDetails !== '' ? $boardDetails : null;
        $meetingDateVal = $meetingDates[$key] ?? null;

        if ($isExistingTillMaster) {
            $empTypeVal = $master->emp_type;
            $empCate = $master->emp_cate;
            $memberName = $master->member_name;
            $orgAddressVal = $master->org_address;
            $fromDateVal = $master->from_date;
            $natureVal = $master->nature_work;
            $voltageVal = $master->voltage_level;
            $kvaVal = $master->transformer_kva;
            $boardDetailsVal = $master->board_meeting_details;
            $meetingDateVal = $master->board_meeting_date;
        }

        $toDate = trim((string) ($toDates[$key] ?? ''));
        $tillRaw = $tillFlags[$key] ?? '0';
        $workToTillDate = FormSWorkTillDate::isChecked($tillRaw) ? 1 : 0;
        if ($workToTillDate === 1) {
            $toDate = Carbon::today()->toDateString();
        } else {
            $toDate = $this->assertExperienceToDateNotFuture($toDate);
        }

        $experience = CC_Experience::create([
            'login_id' => $loginId,
            'application_id' => $child->application_id,
            'emp_type' => $empTypeVal,
            'emp_cate' => $empCate,
            'member_name' => $memberName,
            'org_name' => $orgName,
            'org_address' => $orgAddressVal,
            'designation' => $designation,
            'from_date' => $fromDateVal,
            'to_date' => ($toDate !== '' ? $toDate : null),
            'work_to_till_date' => $workToTillDate,
            'total_y' => $totalY,
            'total_m' => $totalM,
            'total_d' => $totalD,
            'total_exp' => ($totalExp !== '' ? $totalExp : null),
            'nature_work' => $natureVal,
            'voltage_level' => $voltageVal,
            'transformer_kva' => $kvaVal,
            'board_meeting_details' => $boardDetailsVal,
            'board_meeting_date' => $meetingDateVal,
            'support_document' => $master?->support_document,
            'relieve_document' => $master?->relieve_document ?? $master?->releive_document,
        ]);

        $supportFile = $isExistingTillMaster
            ? null
            : $this->uploadedWorkFileForRow($request, 'work_document', $key, ! $isExistingRow);
        if ($supportFile) {
            $path = $this->documentHandler->handleExperienceSupportUpload(
                $child,
                $experience,
                $supportFile
            );
            if ($path) {
                $experience->update(['support_document' => $path]);
            }
        }

        $relieveFile = $this->uploadedWorkFileForRow($request, 'work_relieving_letter', $key, ! $isExistingRow);
        if ($relieveFile) {
            $relievePath = $this->documentHandler->handleExperienceRelieveUpload(
                $child,
                $experience,
                $relieveFile
            );
            if ($relievePath) {
                $experience->update(['relieve_document' => $relievePath]);
            }
        }

        return true;
    }

    protected function uploadedFileAt(Request $request, string $field, int|string $key): ?UploadedFile
    {
        $file = $request->file($field);
        if (is_array($file) && isset($file[$key])) {
            $file = $file[$key];
        } elseif (! $file instanceof UploadedFile) {
            $file = null;
        }

        return ($file instanceof UploadedFile && $file->isValid()) ? $file : null;
    }

    /**
     * Bind a work file to this row. A new alteration card often posts its file at
     * index 0 because empty inputs on the earlier cards are omitted. That file is
     * used when this row's own index has no upload and no earlier row claimed it.
     */
    protected function uploadedWorkFileForRow(
        Request $request,
        string $field,
        int|string $key,
        bool $allowPackedFallback
    ): ?UploadedFile {
        $exact = $this->uploadedFileAt($request, $field, $key);
        if ($exact) {
            $this->claimedWorkUploads[$field][(string) $key] = true;

            return $exact;
        }

        if (! $allowPackedFallback) {
            return null;
        }

        $files = $request->file($field);
        if ($files instanceof UploadedFile) {
            $files = [0 => $files];
        }
        if (! is_array($files)) {
            return null;
        }

        ksort($files, SORT_NATURAL);
        foreach ($files as $fileKey => $file) {
            if (isset($this->claimedWorkUploads[$field][(string) $fileKey])) {
                continue;
            }
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $this->claimedWorkUploads[$field][(string) $fileKey] = true;

            return $file;
        }

        return null;
    }

    /**
     * @return array{0: int|null, 1: string|null}
     */
    protected function decodeAltSourceExpId(?string $boardDetails): array
    {
        $raw = trim((string) $boardDetails);
        if ($raw === '' || ! str_starts_with($raw, self::ALT_SRC_EXP_PREFIX)) {
            return [null, $boardDetails];
        }

        $rest = substr($raw, strlen(self::ALT_SRC_EXP_PREFIX));
        $parts = preg_split("/\r\n|\n|\r/", $rest, 2) ?: [];
        $idPart = trim((string) ($parts[0] ?? ''));
        $details = isset($parts[1]) ? trim((string) $parts[1]) : '';
        $expId = ctype_digit($idPart) ? (int) $idPart : null;

        return [$expId, $details !== '' ? $details : null];
    }
    /**
     * Apply approved alteration name/address to the issued certificate application
     * and registration profile. Experience is not copied back — the alteration
     * application already holds the full snapshot from submit.
     *
     * @return array{
     *     parent_application_id: string,
     *     license_number: string,
     *     issued_at: mixed,
     *     expires_at: mixed
     * }
     */
    public function applyApprovedAlterationChanges(string $alterationApplicationId, string $alterationMetaTable): array
    {
        $alterationApplicationId = trim($alterationApplicationId);
        $childRow = DB::table($alterationMetaTable)
            ->where('application_id', $alterationApplicationId)
            ->first();

        if (! $childRow) {
            throw new RuntimeException('Alteration application not found.');
        }

        $parentId = trim((string) ($childRow->old_application ?? ''));
        if ($parentId === '') {
            throw new RuntimeException('Parent application not found for alteration.');
        }

        $metaService = app(CompetencyMetaService::class);
        $parentTable = $metaService->metaTableForApplicationId($parentId);
        if (! $parentTable) {
            throw new RuntimeException('Parent application meta table not found.');
        }

        $parentRow = DB::table($parentTable)->where('application_id', $parentId)->first();
        if (! $parentRow) {
            throw new RuntimeException('Parent application record not found.');
        }

        $childModel = $metaService->findModel($alterationApplicationId);
        $certAppId = $childModel instanceof CC_CompetencyMeta
            ? $this->issuedCertificateApplicationId($childModel)
            : $parentId;

        foreach (array_values(array_unique(array_filter([$parentId, $certAppId]))) as $targetId) {
            $this->applyApprovedNameAddressToApplication($targetId, $childRow, $metaService);
        }

        $this->syncRegistrationProfile((string) ($childRow->login_id ?? ''), $childRow);
        // Experience/education/proofs stay on the alteration application_id (full snapshot at submit).

        $licenseDetails = app(CompetencyCertificateService::class)->asLicenseDetails(
            $certAppId,
            $childRow->form_name ?? null
        );

        if (! $licenseDetails || trim((string) ($licenseDetails->license_number ?? '')) === '') {
            throw new RuntimeException('Issued certificate not found for parent application.');
        }

        return [
            'parent_application_id' => $parentId,
            'license_number' => (string) $licenseDetails->license_number,
            'issued_at' => $licenseDetails->issued_at,
            'expires_at' => $licenseDetails->expires_at,
        ];
    }

    /**
     * Write the approved alteration name and address onto one application in the chain.
     * The immediate parent and the application that holds the issued certificate can differ
     * when the parent is itself an alteration.
     */
    protected function applyApprovedNameAddressToApplication(
        string $targetId,
        object $childRow,
        CompetencyMetaService $metaService
    ): void {
        $targetId = trim($targetId);
        if ($targetId === '') {
            return;
        }

        $targetTable = $metaService->metaTableForApplicationId($targetId);
        if (! $targetTable) {
            return;
        }

        $targetRow = DB::table($targetTable)->where('application_id', $targetId)->first();
        if (! $targetRow) {
            return;
        }

        $updates = ['updated_at' => now()];

        $childName = trim((string) ($childRow->applicant_name ?? ''));
        $targetName = trim((string) ($targetRow->applicant_name ?? ''));
        if ($childName !== '' && $childName !== $targetName) {
            $updates['applicant_name'] = $childName;
        }

        $childAddress = trim((string) ($childRow->applicant_address ?? ''));
        $targetAddress = trim((string) ($targetRow->applicant_address ?? ''));
        if ($childAddress !== '' && $childAddress !== $targetAddress) {
            $updates['applicant_address'] = $childAddress;
            // Parts follow the joined address (null parts clear the target's, so they never contradict it).
            $updates = array_merge($updates, $this->addressPartsForTable($this->rowAddressParts($childRow), $targetTable));
        }

        if (strtoupper(trim((string) ($childRow->form_name ?? $targetRow->form_name ?? ''))) === 'S') {
            $mergedFlags = app(CompetencyQcQscService::class)->mergeFlags($targetRow, [
                'qc' => $childRow->qc ?? 0,
                'qsc' => $childRow->qsc ?? 0,
            ]);
            if ((int) ($targetRow->qc ?? 0) !== $mergedFlags['qc']) {
                $updates['qc'] = $mergedFlags['qc'];
            }
            if ((int) ($targetRow->qsc ?? 0) !== $mergedFlags['qsc']) {
                $updates['qsc'] = $mergedFlags['qsc'];
            }
        }

        if (count($updates) > 1) {
            DB::table($targetTable)->where('application_id', $targetId)->update($updates);
        }

        $this->syncLegacyApplicationProfile($targetId, $updates);
    }

    protected function syncLegacyApplicationProfile(string $parentApplicationId, array $parentUpdates): void
    {
        $parentTable = app(CompetencyMetaService::class)->metaTableForApplicationId($parentApplicationId);
        if ($parentTable !== 'cc_form_s_meta') {
            return;
        }

        if (! DB::getSchemaBuilder()->hasTable('cc_form_s_meta')) {
            return;
        }

        $legacyUpdate = array_intersect_key(
            $parentUpdates,
            array_flip(['applicant_name', 'applicant_address', 'applicants_address', ...ApplicantAddressParts::FIELDS, 'updated_at'])
        );

        if (count($legacyUpdate) <= 1) {
            return;
        }

        DB::table('cc_form_s_meta')
            ->where('application_id', $parentApplicationId)
            ->update($legacyUpdate);
    }

    protected function syncRegistrationProfile(string $loginId, object $childRow): void
    {
        $loginId = trim($loginId);
        if ($loginId === '' || ! DB::getSchemaBuilder()->hasTable('tnelb_registers')) {
            return;
        }

        $register = DB::table('tnelb_registers')->where('login_id', $loginId)->first();
        if (! $register) {
            return;
        }

        $update = ['updated_at' => now()];

        $fullName = trim((string) ($childRow->applicant_name ?? ''));
        if ($fullName !== '') {
            [$salutation, $firstName, $lastName] = $this->parseApplicantNameForRegistration($fullName);
            if ($salutation !== null) {
                $update['salutation'] = $salutation;
            }
            if ($firstName !== '') {
                $update['first_name'] = $firstName;
            }
            if ($lastName !== '') {
                $update['last_name'] = $lastName;
            }
        }

        $address = trim((string) ($childRow->applicant_address ?? $childRow->applicant_address ?? ''));
        if ($address !== '') {
            $update['address'] = $address;
            $update = array_merge($update, $this->registrationAddressParts($childRow));
        }

        if (count($update) > 1) {
            DB::table('tnelb_registers')->where('login_id', $loginId)->update($update);
        }
    }

    /**
     * The child's address parts for tnelb_registers. address_line1, city, state, district and pincode are
     * NOT NULL there, so parts are written only when the core ones are present; an empty district is stored
     * as '0' like RegisterController does. [] (leave the profile parts alone) otherwise.
     *
     * @return array<string, string|null>
     */
    protected function registrationAddressParts(object $childRow): array
    {
        $parts = $this->rowAddressParts($childRow);
        foreach (['address_line1', 'city', 'state', 'pincode'] as $required) {
            if ($parts[$required] === null) {
                return [];
            }
        }
        $parts['district'] ??= '0';

        return $this->addressPartsForTable($parts, 'tnelb_registers');
    }

    /**
     * @return array{0: ?string, 1: string, 2: string}
     */
    protected function parseApplicantNameForRegistration(string $fullName): array
    {
        $salutations = ['Mr', 'Mrs', 'Ms', 'Dr'];
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return [null, '', ''];
        }

        $first = rtrim($parts[0], '.');
        if (in_array($first, $salutations, true)) {
            $salutation = $first;
            $nameParts = array_slice($parts, 1);
        } else {
            $salutation = null;
            $nameParts = $parts;
        }

        if ($nameParts === []) {
            return [$salutation, '', ''];
        }

        if (count($nameParts) === 1) {
            return [$salutation, $nameParts[0], ''];
        }

        $lastName = (string) array_pop($nameParts);

        return [$salutation, implode(' ', $nameParts), $lastName];
    }

    /**
     * @deprecated Experience is stored on the alteration application at submit and is not merged back.
     */
    protected function mergeApprovedWorkExperienceToMaster(object $childRow, string $parentApplicationId): void
    {
        $childApplicationId = trim((string) ($childRow->application_id ?? ''));
        if ($childApplicationId === '') {
            return;
        }

        $parentMeta = CC_Forms_Meta::findByApplicationId($parentApplicationId);
        if (! $parentMeta) {
            return;
        }

        $masterApplicationId = (string) $this->workflowService->masterApplication($parentMeta)->application_id;
        $newRows = CC_Experience::where('application_id', $childApplicationId)->get();

        foreach ($newRows as $row) {
            [$sourceExpId, $boardDetails] = $this->decodeAltSourceExpId($row->board_meeting_details ?? null);

            $payload = [
                'login_id' => $row->login_id ?: ($childRow->login_id ?? null),
                'emp_type' => $row->emp_type,
                'emp_cate' => $row->emp_cate,
                'member_name' => $row->member_name,
                'org_name' => $row->org_name,
                'org_address' => $row->org_address,
                'designation' => $row->designation,
                'from_date' => $row->from_date,
                'to_date' => $row->to_date,
                'work_to_till_date' => (int) ($row->work_to_till_date ?? 0),
                'total_y' => $row->total_y,
                'total_m' => $row->total_m,
                'total_d' => $row->total_d,
                'nature_work' => $row->nature_work,
                'voltage_level' => $row->voltage_level,
                'transformer_kva' => $row->transformer_kva,
                'support_document' => $row->support_document,
                'relieve_document' => $row->relieve_document ?? $row->releive_document ?? null,
                'board_meeting_details' => $boardDetails,
                'board_meeting_date' => $row->board_meeting_date,
            ];

            if ($sourceExpId) {
                $masterRow = CC_Experience::where('application_id', $masterApplicationId)
                    ->where('exp_id', $sourceExpId)
                    ->first();
                if ($masterRow) {
                    $masterRow->update($payload);
                    continue;
                }
            }

            CC_Experience::create(array_merge($payload, [
                'application_id' => $masterApplicationId,
            ]));
        }
    }
}
