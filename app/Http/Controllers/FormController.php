<?php

namespace App\Http\Controllers;

use App\Models\Admin\LicenceCategory;
use App\Models\Admin\TnelbFee;
use App\Models\Admin\SupervisorModel;
use App\Models\MstLicence;
use App\Models\TnelbApplicantPhoto;
use App\Models\TnelbApplicantsSign;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Casts\CalendarDate;
use App\Helpers\RoleHelper;
use App\Models\CC_Board_Details;
use App\Models\CC_Doc_Log;
use App\Models\CC_Education;
use App\Models\CC_Experience;
use App\Models\CC_Forms_Meta;
use App\Models\TnelbRegister;
use App\Models\CC_Proof_doc;
use App\Models\Competency\CC_CompetencyMeta;
use App\Services\ApplicationOwnerResolver;
use App\Services\ReturnedApplicationEditScope;
use App\Services\ReturnedApplicationPayloadMerge;
use App\Services\CcDigitizationLinkService;
use App\Services\FormS\FormSDocumentUploadHandler;
use App\Services\FormS\FormSApplicationWorkflowService;
use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\CompetencyMetaService;
use App\Services\Competency\CompetencyQcQscService;
use App\Services\Competency\CompetencySchema;
use App\Services\Competency\FormWExperienceRules;
use App\Services\Competency\FormWSchema;
use App\Services\Competency\FormWHSchema;
use App\Services\Competency\FormWHApplicantRules;
use App\Services\Competency\SelfEmployedWorkRows;
use App\Services\Competency\WorkLicenceNumber;
use App\Services\Competency\FormPSchema;
use App\Services\Competency\FormPChronology;
use App\Services\Competency\FormPApplicantRules;
use App\Services\Competency\FormPPaymentStatusRules;
use App\Services\FormS\FormSCertificateNumberRules;
use App\Services\FormS\FormSApplicantRules;
use App\Services\FormS\FormSChildDocumentSnapshotService;
use App\Services\FormS\FormSSubmissionGuard;
use App\Services\FormS\FormSProofDocumentService;
use App\Services\FormS\FormSWorkTillDate;
use App\Services\FormS\SensitiveProofCryptService;
use App\Services\DocumentVersion\DocumentStorageService;
use App\Services\Competency\ApplicantAddressParts;
use App\Services\Competency\CertificateDateRules;
use App\Services\Competency\OldRowChecker;
use App\Services\Competency\OldRowFlags;
use App\Services\Competency\CompetencyApplicationService;
use App\Services\Competency\CompetencyDocumentReviewService;
use App\Services\Competency\CompetencyWorkflowService;
use App\Models\Tnelb_CC_Digitization;
use App\Models\TnelbAppsInstitute;
use App\Models\TnelbFormP;
use App\Support\DashboardApplicationTimeline;
use App\Support\FormSExperiencePartition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class FormController extends BaseController
{

    protected $today,$dbNow;
    public function __construct()
    {
        parent::__construct();
        $this->middleware('web');
        $this->today = Carbon::today()->toDateString();
        $this->dbNow  = DB::selectOne("SELECT date_trunc('second', NOW()::timestamp) AS db_now")->db_now;


    }

    private function getApplicableFee($certLicenceId)
    {
        return TnelbFee::where('cert_licence_id', $certLicenceId)
        ->whereDate('start_date', '<=', $this->today)
        ->select('fees', 'start_date')
        ->orderBy('start_date', 'desc')
        ->first();
    }

    /** Competency forms S / W / WH / P — meta is per-form; edu/exp/proof use shared cc_* tables. */
    private function isCompetencyForm(?string $formName): bool
    {
        return in_array($formName, ['S', 'W', 'WH', 'P'], true);
    }

    /**
     * Form W / WH HTTP entry is FormWController / FormWHController. Keep /form/* as aliases.
     *
     * @return mixed
     */
    private function dispatchFormWIfNeeded(Request $request, string $method, ...$args)
    {
        if (FormWHSchema::isFormWH($request->form_name ?? $request->input('form_name'))) {
            if ($request->attributes->get(FormWHSchema::VIA_CONTROLLER_ATTR)) {
                return null;
            }

            return app(FormWHController::class)->{$method}($request, ...$args);
        }

        if (FormPSchema::isFormP($request->form_name ?? $request->input('form_name'))) {
            if ($request->attributes->get(FormPSchema::VIA_CONTROLLER_ATTR)) {
                return null;
            }

            return app(FormPController::class)->{$method}($request, ...$args);
        }

        if (! FormWSchema::isFormW($request->form_name ?? $request->input('form_name'))) {
            return null;
        }

        if ($request->attributes->get(FormWSchema::VIA_CONTROLLER_ATTR)) {
            return null;
        }

        return app(FormWController::class)->{$method}($request, ...$args);
    }

    private function prepareFormPRequest(Request $request): void
    {
        if (! FormPSchema::isFormP($request->form_name ?? $request->input('form_name'))) {
            return;
        }

        if ($request->input('month_of_passing') === null && $request->exists('month_passing')) {
            $request->merge(['month_of_passing' => (array) $request->input('month_passing', [])]);
        }
        if (! $request->filled('form_id')) {
            $request->merge(['form_id' => FormPSchema::FORM_ID]);
        }
        if (! $request->filled('license_name')) {
            $request->merge(['license_name' => FormPSchema::LICENSE_NAME]);
        }
        if (! $request->filled('form_name')) {
            $request->merge(['form_name' => FormPSchema::FORM_NAME]);
        }

        // Question 7 date is the previous-application date. Form P stores it in first_issue_date.
        if ($request->exists('previously_date')) {
            $request->merge([
                'previously_issue_date' => $request->input('previously_date'),
            ]);
        }
    }

    private function persistFormPMetaExtras(string $applicationId, Request $request): void
    {
        if ($applicationId === '' || ! FormPSchema::isFormP($request->form_name ?? $request->input('form_name'))) {
            return;
        }

        $table = FormPSchema::META_TABLE;
        $payload = [];
        // Form posts employer_name; legacy + views persist/read employer_detail.
        if (Schema::hasColumn($table, 'employer_detail')
            && ($request->exists('employer_name') || $request->exists('employer_detail'))) {
            $payload['employer_detail'] = $request->input('employer_name', $request->input('employer_detail'));
        }
        if (Schema::hasColumn($table, 'previously_number') && $request->exists('previously_number')) {
            $payload['previously_number'] = $request->input('previously_number');
        }
        if (Schema::hasColumn($table, 'previously_date') && $request->exists('previously_date')) {
            $payload['previously_date'] = $request->input('previously_date');
        }
        if ($payload === []) {
            return;
        }
        $payload['updated_at'] = $this->dbNow;
        DB::table($table)->where('application_id', $applicationId)->update($payload);
    }

    /** Form P education month/certificate_no are optional; other competency forms still require month. */
    private function educationRowMissingRequiredFields(Request $request, $key, $level): bool
    {
        if (empty($level)
            || empty($request->institute_name[$key] ?? null)
            || empty($request->year_of_passing[$key] ?? null)
        ) {
            return true;
        }
        if (FormPSchema::isFormP($request->form_name ?? '')) {
            return false;
        }

        return empty($request->month_of_passing[$key] ?? null);
    }

    private function formSDocumentHandler(): FormSDocumentUploadHandler
    {
        return app(FormSDocumentUploadHandler::class);
    }

    private function proofDocumentService(): FormSProofDocumentService
    {
        return app(FormSProofDocumentService::class);
    }

    private function childDocumentSnapshotService(): FormSChildDocumentSnapshotService
    {
        return app(FormSChildDocumentSnapshotService::class);
    }

    private function loadApplicantPhotoForView(string $applicationId): ?object
    {
        return $this->proofDocumentService()->loadPhotoForView($applicationId);
    }

    private function loadApplicantSignForView(string $applicationId): ?object
    {
        return $this->proofDocumentService()->loadSignForView($applicationId);
    }

    private function saveCompetencyProofDocuments(
        Request $request,
        CC_CompetencyMeta $workflowForm,
        ?string $formName
    ): void {
        if (! $this->isCompetencyForm($formName)) {
            return;
        }

        $snapshotOnChild = $this->shouldSnapshotChildDocuments($workflowForm, $formName);
        if ($snapshotOnChild) {
            $this->childDocumentSnapshotService()->copyParentIdentityProofsToChild($workflowForm);
        }

        $ownerApplicationId = $snapshotOnChild
            ? (string) $workflowForm->application_id
            : $this->resolveFormSMasterApplicationId($workflowForm, $formName);
        $appType = (string) ($workflowForm->appl_type ?? '');
        $proofService = $this->proofDocumentService();
        // Form S renewal DRAFT (draft_renewal_submit only): the PAN number is read-only (carried over from the
        // parent), and so is the PAN document once one is on record; a posted value / file for them is ignored.
        // A returned renewal (draft_update) is NOT locked: the officer may ask for a corrected PAN document.
        $isFormSRenewal = strtoupper(trim((string) $formName)) === 'S'
            && $request->attributes->get('renewal_draft_lock') === true;
        $panLocked = $isFormSRenewal;
        $panDocLocked = $isFormSRenewal
            && $proofService->loadIdentityDocumentPathForView($ownerApplicationId, FormSProofDocumentService::PROOF_PAN) !== null;

        if ($this->isCompetencyForm($formName) && ! $panLocked && $request->filled('pancard')) {
            $proofService->syncProofNumber(
                $ownerApplicationId,
                $appType,
                FormSProofDocumentService::PROOF_PAN,
                $request->pancard
            );
        }

        if ($this->isCompetencyForm($formName) && ! $panDocLocked && $request->hasFile('pancard_doc')) {
            $proofService->saveProofUpload(
                $workflowForm,
                $ownerApplicationId,
                $appType,
                FormSProofDocumentService::PROOF_PAN,
                $request->file('pancard_doc'),
                $panLocked ? null : $request->pancard,
                $formName
            );
        }

        if ($request->hasFile('upload_photo')) {
            $photoFile = $request->file('upload_photo');
            if (! $photoFile->isValid()) {
                throw new \RuntimeException('Photo upload failed: ' . $photoFile->getErrorMessage());
            }

            $sizeKb = $photoFile->getSize() / 1024;
            if ($sizeKb > 50) {
                throw new \RuntimeException('Photo size permitted up to 50 KB.');
            }

            $proofService->saveProofUpload(
                $workflowForm,
                $ownerApplicationId,
                $appType,
                FormSProofDocumentService::PROOF_PHOTO,
                $photoFile,
                null,
                $formName
            );
        }

        if ($request->hasFile('upload_sign')) {
            $signFile = $request->file('upload_sign');
            if (! $signFile->isValid()) {
                throw new \RuntimeException('Signature upload failed: ' . $signFile->getErrorMessage());
            }

            $sizeKb = $signFile->getSize() / 1024;
            if ($sizeKb > 50) {
                throw new \RuntimeException('Signature size permitted up to 50 KB.');
            }

            $proofService->saveProofUpload(
                $workflowForm,
                $ownerApplicationId,
                $appType,
                FormSProofDocumentService::PROOF_SIGN,
                $signFile,
                null,
                $formName
            );
        }

        $proofService->ensureProofDocumentEncryptedAtRest(
            $ownerApplicationId,
            FormSProofDocumentService::PROOF_PAN
        );
    }

    /**
     * Certificate number from the request. An empty post means the applicant cleared it.
     * Fall back to the saved value only when that field was not posted.
     */
    private function postedOptionalCertificateNumber(Request $request, string $key, mixed $existing): ?string
    {
        $value = $request->exists($key) ? $request->input($key) : $existing;
        $value = trim((string) ($value ?? ''));
        if ($value === '' || $value === '0') {
            return null;
        }

        return $value;
    }

    /**
     * Questions 8 and 9. No clears the number and the three dates.
     * An empty number is not written back from the previous save.
     *
     * @return array<string, mixed>
     */
    private function competencyCertificateFieldsForSave(Request $request, ?object $existingForm = null): array
    {
        $declineSupervisor = strtolower(trim((string) $request->input('previous_license', ''))) === 'no';
        $declineWireman = strtolower(trim((string) $request->input('previous_certificate', ''))) === 'no';

        return [
            'previous_scc_no' => $declineSupervisor
                ? null
                : $this->postedOptionalCertificateNumber($request, 'previously_number', $existingForm->previous_scc_no ?? null),
            'first_issue_date' => $declineSupervisor ? null : $this->calendarDateYmd($request->previously_issue_date),
            'scc_from_date' => $declineSupervisor ? null : $this->calendarDateYmd($request->previously_valid_from),
            'scc_to_date' => $declineSupervisor
                ? null
                : $this->calendarDateYmd($request->previously_valid_to ?: ($request->previously_date ?: null)),
            'wcc_no' => $declineWireman
                ? null
                : $this->postedOptionalCertificateNumber($request, 'competency_certificate_no', $existingForm->wcc_no ?? null),
            'wcc_to' => $declineWireman
                ? null
                : $this->calendarDateYmd($request->certificate_valid_to ?: ($request->certificate_date ?: null)),
            'wcc_issue_date' => $declineWireman ? null : $this->calendarDateYmd($request->certificate_issue_date),
            'wcc_from' => $declineWireman ? null : $this->calendarDateYmd($request->certificate_valid_from),
        ];
    }

    private function buildCcFormsMetaPayload(
        Request $request,
        string $applicationId,
        ?CC_CompetencyMeta $existingForm = null,
        array $overrides = []
    ): array {
        $payload = array_merge([
            'login_id'            => $request->login_id,
            'application_id'      => $applicationId,
            'applicant_name'      => $this->resolveApplicantName($request, $existingForm),
            'fathers_name'        => $request->fathers_name ?? $request->Fathers_Name ?? $existingForm?->fathers_name,
            'applicant_email'     => $this->resolveApplicantEmail($request, $existingForm),
            'applicant_address'   => $this->resolveApplicantAddress($request, $existingForm),
            'd_o_b'               => $this->calendarDateYmd($request->d_o_b ?? $request->dob ?? $existingForm?->d_o_b),
            'age'                 => $request->age ?? $existingForm?->age,
            'form_name'           => $request->form_name,
            'form_id'             => $request->form_id,
            'certificate_name'    => $request->license_name ?? $existingForm?->certificate_name,
            'appl_type'           => $request->appl_type ?? $existingForm?->appl_type,
            'app_status'          => 'P',
            'old_application'     => $existingForm?->old_application ?? $request->input('old_application'),
            'submitted_date'      => $this->dbNow,
            'updated_at'          => $this->dbNow,
        ],
            $this->applicantAddressPartsForSave($request, $request->form_name ?? $existingForm?->form_name),
            $this->competencyCertificateFieldsForSave($request, $existingForm),
            $overrides
        );

        $ownId = trim((string) ($payload['application_id'] ?? ''));
        $oldId = trim((string) ($payload['old_application'] ?? ''));
        if ($oldId === '' || ($ownId !== '' && strcasecmp($oldId, $ownId) === 0)) {
            $payload['old_application'] = null;
        }

        return $payload;
    }

    private function formSMasterApplicationId(CC_CompetencyMeta $workflowForm): string
    {
        return app(FormSApplicationWorkflowService::class)
            ->masterApplication($workflowForm)
            ->application_id;
    }

    private function resolveFormSMasterApplicationId(CC_CompetencyMeta $workflowForm, ?string $formName): string
    {
        if ($this->isCompetencyForm($formName)) {
            return $this->formSMasterApplicationId($workflowForm);
        }

        return $workflowForm->application_id;
    }

    private function resolveFormSMasterApplicationIdFromWorkflow(
        ?CC_CompetencyMeta $workflowForm,
        ?string $formName,
        string $fallbackApplicationId
    ): string {
        if ($workflowForm instanceof CC_CompetencyMeta) {
            return $this->resolveFormSMasterApplicationId($workflowForm, $formName);
        }

        return $fallbackApplicationId;
    }

    /**
     * @return class-string<CC_Experience>
     */
    private function resolveExperienceModelClass(?CC_CompetencyMeta $workflowForm, ?string $formName): string
    {
        return CC_Experience::class;
    }

    /**
     * Resolve education certificate upload for versioned document storage only.
     *
     * @return array{path: ?string, pending_file: ?UploadedFile}
     */
    private function resolveEducationDocumentForSave(
        Request $request,
        $key,
        ?CC_CompetencyMeta $workflowForm,
        ?string $formName,
        CC_Education|null $existingEducation,
        bool $isFileRemoved
    ): array {
        $file = $this->resolveEducationUploadFileFromRequest($request, $key);

        if ($isFileRemoved && ! $file) {
            return ['path' => null, 'pending_file' => null];
        }

        if ($file) {
            return [
                'path' => $existingEducation?->upload_document,
                'pending_file' => $file,
            ];
        }

        $existingInput = $request->input('existing_document.'.$key);
        if ($existingInput !== null && $existingInput !== ''
            && $this->isValidCompetencyEducationDocPath($existingInput)) {
            return ['path' => $existingInput, 'pending_file' => null];
        }

        return [
            'path' => $existingEducation?->upload_document,
            'pending_file' => null,
        ];
    }

    private function resolveEducationUploadFileFromRequest(Request $request, $key): ?UploadedFile
    {
        $keys = array_values(array_unique([$key, (int) $key, (string) $key], SORT_REGULAR));

        foreach ($keys as $fileKey) {
            $directFile = $request->file('education_document.'.$fileKey);
            if ($directFile instanceof UploadedFile && $directFile->isValid()) {
                return $directFile;
            }
        }

        $indexed = $request->file('education_document');
        if (is_array($indexed)) {
            foreach ($keys as $fileKey) {
                $candidate = $indexed[$fileKey] ?? null;
                if ($candidate instanceof UploadedFile && $candidate->isValid()) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function isValidCompetencyEducationDocPath(?string $path): bool
    {
        return $this->isValidCompetencyAjaxDocPath($path, 'education');
    }

    private function applyPendingFormSEducationUpload(
        Request $request,
        $key,
        CC_CompetencyMeta $workflowForm,
        CC_Education $education,
        UploadedFile $file
    ): ?string {
        $reasons = $request->input('education_replacement_reason');
        $reason = is_array($reasons)
            ? ($reasons[$key] ?? null)
            : $request->input('education_replacement_reason.' . $key);

        return $this->formSDocumentHandler()->handleEducationUpload(
            $workflowForm,
            $education,
            $file,
            $reason
        );
    }

    private function seedFormSDocumentsIfRenewal(CC_CompetencyMeta $workflowForm, ?string $formName): void
    {
        if (! $this->isCompetencyForm($formName)) {
            return;
        }

        $this->formSDocumentHandler()->seedCarriedForwardIfRenewal($workflowForm);
    }

    /**
     * Fresh drafts may prune experience rows removed from the form.
     * Renewal/alteration must never delete master (parent) experience rows that
     * were not posted (UI may show only a subset / max 3, etc.).
     */
    private function shouldPruneUnclaimedWorkExperience(
        ?CC_CompetencyMeta $workflowForm,
        string $workflowApplicationId,
        string $masterApplicationId
    ): bool {
        if ($workflowForm && app(FormSApplicationWorkflowService::class)->isChildWorkflow($workflowForm)) {
            return false;
        }

        return (string) $workflowApplicationId === (string) $masterApplicationId;
    }

    private function formErrorResponse(\Throwable $e, string $message = 'Something went wrong. Please try again!', int $status = 500)
    {
        Log::error($message, [
            'exception' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ]);

        return response()->json([
            'status' => 'error',
            'message' => $message,
        ], $status);
    }

    private const FORM_S_BOARD_MEMBER_EMP_TYPE = 'board_member_tnelb';

    private const BOARD_MEETING_MISMATCH_MESSAGE = 'Date of Meeting and Meeting details do not match the Board records.';

    private function isFormSBoardMemberSwitchYes(Request $request): bool
    {
        if (strtoupper((string) ($request->form_name ?? '')) !== 'S') {
            return false;
        }

        return strtolower(trim((string) $request->input('current_work_board_member', 'no'))) === 'yes';
    }

    private function requestHasFormSBoardMemberWorkExperience(Request $request): bool
    {
        if (! $this->isFormSBoardMemberSwitchYes($request)) {
            return false;
        }

        $types = $request->input('work_employment_type', []);
        if (! is_array($types)) {
            return false;
        }

        foreach ($types as $type) {
            if (strtolower(trim((string) $type)) === self::FORM_S_BOARD_MEMBER_EMP_TYPE) {
                return true;
            }
        }

        return false;
    }

    private function isFormSBoardMemberFeeExempt(Request $request): bool
    {
        $applType = strtoupper(trim((string) ($request->appl_type ?? '')));
        if (! in_array($applType, ['N', 'R'], true)) {
            return false;
        }

        return $this->requestHasFormSBoardMemberWorkExperience($request);
    }

    /** @deprecated Use isFormSBoardMemberFeeExempt */
    private function isFormSRenewalBoardMemberFeeExempt(Request $request): bool
    {
        return $this->isFormSBoardMemberFeeExempt($request);
    }

    /**
     * Server-side validation for board member work rows (Form S).
     */
    private function validateFormSBoardMemberWorkRows(Request $request): ?string
    {
        if (! $this->isFormSBoardMemberSwitchYes($request)) {
            return null;
        }

        foreach ($this->getWorkRowIndexes($request) as $key) {
            $empType = strtolower(trim((string) ($request->work_employment_type[$key] ?? '')));
            if ($empType !== self::FORM_S_BOARD_MEMBER_EMP_TYPE) {
                continue;
            }

            if (trim((string) ($request->work_board_meeting_details[$key] ?? '')) === '') {
                return 'Details of the meeting is required when Board member employment type is selected.';
            }

            if (trim((string) ($request->work_board_meeting_date[$key] ?? '')) === '') {
                return 'Date of Meeting is required when Board member employment type is selected.';
            }

            if (trim((string) ($request->work_board_member_name[$key] ?? '')) === '') {
                return 'Name of member is required when Board member employment type is selected.';
            }

            $masterErr = $this->validateFormSBoardRowAgainstMaster($request, $key);
            if ($masterErr !== null) {
                return $masterErr;
            }
        }

        return null;
    }

    /**
     * Form S §7b: the typed meeting date + number must exist in the board meeting master
     * (`cc_board_details`), and the organisation / member must belong to that meeting.
     * Rows already on the user's record and posted unchanged (renewal / alteration / digitisation /
     * returned) are exempt; see FormSSubmissionGuard.
     *
     * @param  array|false|null  $carried  false = work it out from the request; null = strict
     */
    private function validateFormSBoardRowAgainstMaster(Request $request, $key, $carried = false): ?string
    {
        if (strtoupper(trim((string) ($request->form_name ?? ''))) !== 'S') {
            return null;
        }

        $scalar = static fn ($v): string => is_string($v) || is_numeric($v) ? trim((string) $v) : '';
        $date = $this->calendarDateYmd($scalar($request->work_board_meeting_date[$key] ?? '')) ?? '';
        $no = CC_Board_Details::normalizeMeetingNo($scalar($request->work_board_meeting_details[$key] ?? ''));
        $org = $scalar($request->work_employer_name[$key] ?? $request->work_level[$key] ?? '');
        $member = $scalar($request->work_board_member_name[$key] ?? '');

        if ($carried === false) {
            $carried = $this->formSCarriedOverForRequest($request);
        }
        if (isset($carried['board'][FormSSubmissionGuard::boardKey($date, $no, $org, $member)])) {
            return null;
        }

        return FormSSubmissionGuard::boardRowError($date, $no, $org, $member);
    }

    /** Application id of the request (route param or posted), if any. */
    private function currentApplicationIdFromRequest(Request $request): ?string
    {
        foreach (['appl_id', 'id', 'applicationId', 'application_id'] as $param) {
            $value = $request->route($param);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }
        $posted = $request->input('application_id');

        return is_scalar($posted) && trim((string) $posted) !== '' ? trim((string) $posted) : null;
    }

    /**
     * Options for the Form S submit guards.
     *  same            - returned application: compare with what is saved under this application
     *  excludeCurrent  - leave the request's own application out of the "on record" rows
     *                    (false for renewal submit, where the route id is the finalised PARENT)
     *  type            - appl_type decided by the route (renewal submit => 'R'), not by the client
     *  effective       - a draft-flagged save of an already finalised (paid / fee-exempt) application
     *                    is treated as a submit
     */
    private function formSGuardOptions(array $options = []): array
    {
        return $options + ['same' => false, 'excludeCurrent' => true, 'type' => null, 'effective' => true];
    }

    /** Draft-flagged saves of a finalised application (payment Y/B, not draft / returned) are real submits. */
    private function formSGuardAction(Request $request, $action, array $options)
    {
        if ((string) $action !== 'draft' || ! $options['effective'] || $options['same']) {
            return $action;
        }

        $appId = $this->currentApplicationIdFromRequest($request);
        $existing = $appId ? CC_Forms_Meta::findByApplicationId($appId) : null;
        if (! $existing) {
            return $action;
        }

        $paid = in_array(strtoupper(trim((string) ($existing->payment_status ?? ''))), FormSSubmissionGuard::FINALISED_PAYMENT_STATUSES, true);
        $status = strtoupper(trim((string) ($existing->app_status ?? '')));

        return ($paid && ! in_array($status, ['D', 'QU', ''], true)) ? 'submit' : $action;
    }

    /**
     * Rows this submit may carry over unchanged, or null for a strict check (new applications).
     * The appl_type comes from the route or the STORED application, never only from the client.
     */
    private function formSCarriedOverForRequest(Request $request, array $options = []): ?array
    {
        $options = $this->formSGuardOptions($options);
        $appId = $this->currentApplicationIdFromRequest($request);

        $applType = $options['type'];
        if ($applType === null) {
            $existing = $appId ? CC_Forms_Meta::findByApplicationId($appId) : null;
            $applType = $existing ? ($existing->appl_type ?? null) : $request->input('appl_type');
        }

        if (! $options['same'] && ! FormSSubmissionGuard::allowsCarryOver($applType)) {
            return null;
        }

        $loginId = trim((string) (Auth::user()->login_id ?? ''));
        if ($loginId === '') {
            return null;
        }

        $cacheKey = 'fs_carried_'.md5(json_encode([$appId, $options['same'], $options['excludeCurrent']]));
        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $carried = FormSSubmissionGuard::carriedOverRows(
            $loginId,
            $options['excludeCurrent'] || $options['same'] ? $appId : null,
            (bool) $options['same'],
            // Form WH reuses the Form S chronology guard; its carried-over rows come from Form WH applications.
            FormWHSchema::isFormWH($request->form_name ?? '') ? FormWHSchema::FORM_NAME : 'S'
        );
        $request->attributes->set($cacheKey, $carried);

        return $carried;
    }

    /**
     * Form S §7b gate: confirm a typed meeting date + number against the board meeting master.
     * Returns only that meeting's organisations and members, never the whole table.
     */
    public function verifyBoardMeeting(Request $request)
    {
        $rawDate = $request->query('date');
        $rawNo = $request->query('no');
        $date = is_string($rawDate) ? ($this->calendarDateYmd($rawDate) ?? '') : '';
        $no = is_string($rawNo) ? CC_Board_Details::normalizeMeetingNo($rawNo) : '';

        $meeting = ($date !== '' && $no !== '' && strlen($no) <= 6)
            ? CC_Board_Details::lookupMeeting($date, $no)
            : null;

        if ($meeting === null) {
            return response()->json([
                'valid' => false,
                'message' => self::BOARD_MEETING_MISMATCH_MESSAGE,
            ]);
        }

        return response()->json(['valid' => true, 'orgs' => $meeting]);
    }

    /**
     * Form S §7b: on a real submit (not a draft) reject board-member rows whose meeting date / number /
     * organisation / member do not match the Board records. Every row whose employment type is
     * board_member_tnelb is checked; the client-side Yes/No switch is ignored.
     */
    private function rejectIfFormSBoardMeetingMismatch(Request $request, $action, array $options = [])
    {
        if ($request->attributes->get('skip_form_s_board_check') === true) {
            return null;
        }

        if (! is_string($request->form_name ?? null) || strtoupper(trim($request->form_name)) !== 'S') {
            return null;
        }

        $options = $this->formSGuardOptions($options);
        if ((string) $this->formSGuardAction($request, $action, $options) === 'draft') {
            return null;
        }

        $errors = FormSSubmissionGuard::boardErrorsForRequest($request, $this->formSCarriedOverForRequest($request, $options));
        if ($errors === []) {
            return null;
        }

        return response()->json(['status' => 'error', 'message' => reset($errors), 'errors' => $errors], 422);
    }

    /**
     * Form S: chronological sanity checks between Date of Birth, year of passing and experience.
     * See FormSSubmissionGuard::chronologyErrors for the rules.
     *
     * @return array<string, string>  [field key => message]
     */
    private function collectFormSChronologyErrors(Request $request, ?array $carried, ?int $minExperienceAge = null): array
    {
        $dobRaw = $request->d_o_b ?? $request->dob ?? null;
        $dobYmd = is_scalar($dobRaw) ? $this->calendarDateYmd($dobRaw) : null;

        return FormSSubmissionGuard::chronologyErrorsForRequest($request, $dobYmd, $carried, $minExperienceAge);
    }

    /**
     * appl_type for the Form S guards: the route option (renewal passes 'R'), else the STORED application,
     * else the posted value (a brand-new application has no row yet). Same order as formSCarriedOverForRequest.
     */
    private function formSApplTypeForRequest(Request $request, array $options = []): ?string
    {
        $options = $this->formSGuardOptions($options);
        if ($options['type'] !== null) {
            return (string) $options['type'];
        }

        $appId = $this->currentApplicationIdFromRequest($request);
        $existing = $appId ? CC_Forms_Meta::findByApplicationId($appId) : null;
        $type = $existing ? ($existing->appl_type ?? null) : $request->input('appl_type');

        return is_scalar($type) ? (string) $type : null;
    }

    /**
     * Submit only (drafts may stay incomplete): reject impossible DOB / passing / experience dates.
     * Form S: FormSSubmissionGuard::chronologyErrors. Form WH: FormWHApplicantRules::chronologyErrors
     * (passing >= birth year + 18 with "Up to 8th Standard" exempt; experience from age 18 and not before
     * the latest year / month of passing). Both share the carried-over-row exemption.
     */
    private function rejectIfFormSChronologyInvalid(Request $request, $action, array $options = [])
    {
        if (! is_string($request->form_name ?? null)) {
            return null;
        }
        $isFormWH = FormWHSchema::isFormWH($request->form_name);
        if (! $isFormWH && strtoupper(trim($request->form_name)) !== 'S') {
            return null;
        }

        $options = $this->formSGuardOptions($options);
        if ((string) $this->formSGuardAction($request, $action, $options) === 'draft') {
            return null;
        }

        if ($isFormWH) {
            $dobRaw = $request->d_o_b ?? $request->dob ?? null;
            $errors = FormWHApplicantRules::chronologyErrorsForRequest(
                $request,
                is_scalar($dobRaw) ? $this->calendarDateYmd($dobRaw) : null,
                $this->formSCarriedOverForRequest($request, $options)
            );
        } else {
            $errors = $this->collectFormSChronologyErrors(
                $request,
                $this->formSCarriedOverForRequest($request, $options),
                FormSSubmissionGuard::minExperienceStartAge($this->formSApplTypeForRequest($request, $options))
            );
        }
        if ($errors === []) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => reset($errors),
            'errors' => $errors,
        ], 422);
    }

    private function rejectIfFormSSubmitInvalid(Request $request, $action)
    {

        if ((string) $action === 'draft') {
            return null;
        }

        $boardMemberErr = $this->validateFormSBoardMemberWorkRows($request);

        if ($boardMemberErr !== null) {
            return response()->json(['status' => 'error', 'message' => $boardMemberErr], 422);
        }

        $contractorErr = $this->checkContractorExperience($request);

        if ($contractorErr !== null) {
            return response()->json(['status' => 'error', 'message' => $contractorErr], 422);
        }

        return null;
    }

    private function checkContractorExperience(Request $request): ?string
    {

        if (strtoupper((string) ($request->appl_type ?? '')) !== 'D') {
            return null;
        }
        $formName = FormWHSchema::canonical($request->form_name ?? '');
        if (! in_array($formName, ['S', 'W', 'WH'], true)) {
            return null;
        }

        $loginId = Auth::user()->login_id ?? $request->login_id;
        $tempAppId = trim((string) $request->input('cc_digitization_temp_id', ''));
        $applicationId = trim((string) $request->input('application_id', ''));


        $query = Tnelb_CC_Digitization::where('login_id', $loginId);
        if ($applicationId !== '') {
            $query->where('application_id', $applicationId);
        } elseif ($tempAppId !== '') {
            $query->where('temp_app_id', $tempAppId);
        } else {
            $query->where('form_name', $formName);
        }

        $row = $query->orderByDesc('id')->first();
        if (! $row || $row->licence_no === null || trim((string) $row->licence_no) === '') {
            return null;
        }

        $wantCat = strtoupper(trim((string) $row->cl_type));
        // Both sides normalised (letters/digits, upper case) so digit-only legacy values still match.
        $wantLic = WorkLicenceNumber::normalise($row->licence_no);
        $wantOrg = strtolower(trim(preg_replace('/\s+/', ' ', (string) $row->contractor_name)));

        $sections = $request->input('work_exp_section', []);
        $types = $request->input('work_employment_type', []);
        $cats = $request->input('work_contractor_category', []);
        $lics = $request->input('work_licence_number', []);
        $orgs = $request->input('work_employer_name', []);
        $tillFlags = $request->input('work_to_till_date', []);
        if (! is_array($tillFlags)) {
            $tillFlags = [];
        }

        $hasContractorRow = false;
        $matchedLicence = false;
        foreach ($this->getWorkRowIndexes($request) as $key) {
            if (strtolower(trim((string) ($sections[$key] ?? ''))) === 'current') {
                continue;
            }
            if (strtolower(trim((string) ($types[$key] ?? ''))) !== 'electrical_contractor') {
                continue;
            }

            $hasContractorRow = true;

            $cat = strtoupper(trim((string) ($cats[$key] ?? '')));
            $lic = WorkLicenceNumber::normalise($lics[$key] ?? '');
            $org = strtolower(trim(preg_replace('/\s+/', ' ', (string) ($orgs[$key] ?? ''))));
            $orgOk = $wantOrg === '' || $org === $wantOrg;
            $catOk = $wantCat === '' || $cat === $wantCat;
            $licOk = $wantLic === '' || $lic === $wantLic;

            if ($catOk && $licOk && $orgOk && ($wantCat !== '' || $wantLic !== '')) {
                $matchedLicence = true;
                if (! FormSWorkTillDate::isChecked($tillFlags[$key] ?? '0')) {
                    return 'The given licence number must be a Till date (currently working) experience row.';
                }

                return null;
            }
        }

        if (! $hasContractorRow) {
            return 'Please add a work experience as Electrical Contractor with details already provided.';
        }

        if (! $matchedLicence) {
            return 'The Given Licence Number of Contractor must exist in the experience details.';
        }

        return null;
    }

    private function hasWorkExperiencePayload(Request $request): bool
    {
        return $request->has('work_level')
            || $request->has('work_employer_name')
            || $request->has('work_employment_type')
            || $request->has('designation');
    }

    /**
     * When 7b switch is "No", hidden 7b/current row inputs may still post empty
     * legacy fields. Prune those indexes before validator/persist run.
     */
    private function pruneHiddenFormSCurrentSectionLegacyRows(Request $request): void
    {
        $formName = strtoupper((string) ($request->form_name ?? ''));
        if (! in_array($formName, ['S', 'W', 'WH'], true)) {
            return;
        }
        if (strtolower(trim((string) $request->input('current_work_board_member', 'no'))) === 'yes') {
            return;
        }

        $sections = $request->input('work_exp_section', []);
        if (!is_array($sections) || empty($sections)) {
            return;
        }

        $skipIndexes = [];
        foreach ($sections as $idx => $section) {
            if (strtolower(trim((string) $section)) === 'current') {
                $skipIndexes[] = $idx;
            }
        }
        if (empty($skipIndexes)) {
            return;
        }

        foreach ([
            'work_level',
            'experience',
            'designation',
            'work_employer_name',
            'work_employment_type',
            'work_organisation_address',
            'work_contractor_category',
            'work_licence_number',
            'work_date_from',
            'work_date_to',
            'work_to_till_date',
            'work_exp_section',
            'work_board_meeting_details',
            'work_board_meeting_date',
            'work_board_member_name',
            'work_experience_total',
            'work_id',
            'existing_work_document',
            'existing_work_relieving_document',
            'removed_document_work',
            'removed_document_work_relieving',
        ] as $field) {
            $values = $request->input($field, null);
            if (!is_array($values)) {
                continue;
            }
            foreach ($skipIndexes as $idx) {
                unset($values[$idx]);
            }
            $request->merge([$field => array_values($values)]);
        }
    }

    /**
     * §7b board-member rows have no duration UI but still post empty experience[].
     * Form S store requires experience.* numeric — fill 0 so 7b does not fail 7a year rules.
     */
    private function fillBoardMemberExperienceYearPlaceholders(Request $request): void
    {
        $formName = strtoupper((string) ($request->form_name ?? ''));
        if (! in_array($formName, ['S', 'W'], true)) {
            return;
        }
        if (strtolower(trim((string) $request->input('current_work_board_member', 'no'))) !== 'yes') {
            return;
        }

        $types = $request->input('work_employment_type', []);
        $sections = $request->input('work_exp_section', []);
        $exps = is_array($request->input('experience')) ? $request->input('experience') : [];
        $totals = is_array($request->input('work_experience_total')) ? $request->input('work_experience_total') : [];
        $changed = false;

        foreach ($this->getWorkRowIndexes($request) as $i) {
            $isBoard = strtolower(trim((string) ($types[$i] ?? ''))) === self::FORM_S_BOARD_MEMBER_EMP_TYPE;
            $isCurrent = strtolower(trim((string) ($sections[$i] ?? ''))) === 'current';
            if (! $isBoard && ! $isCurrent) {
                continue;
            }
            if (trim((string) ($exps[$i] ?? '')) === '') {
                $exps[$i] = '0';
                $changed = true;
            }
            if (trim((string) ($totals[$i] ?? '')) === '') {
                $totals[$i] = '0';
                $changed = true;
            }
        }

        if ($changed) {
            $request->merge([
                'experience' => $exps,
                'work_experience_total' => $totals,
            ]);
        }
    }

    private function getWorkRowIndexes(Request $request): array
    {
        $indexes = [];
        foreach ([
            'work_level',
            'work_employer_name',
            'work_employment_type',
            'work_organisation_address',
            'work_contractor_category',
            'work_nature_of_work',
            'work_board_meeting_details',
            'work_board_meeting_date',
            'work_board_member_name',
            'work_date_from',
            'designation',
            'experience',
            'work_experience_total',
        ] as $field) {
            $values = $request->input($field, []);
            if (is_array($values)) {
                $indexes = array_merge($indexes, array_keys($values));
            }
        }

        $indexes = array_values(array_unique($indexes, SORT_REGULAR));
        usort($indexes, static function ($a, $b) {
            return (int) $a <=> (int) $b;
        });

        return $indexes;
    }

    /** Calendar Y-m-d for date-only fields (DOB, licence dates, experience) — no UTC day-shift. */
    private function calendarDateYmd(mixed $value): ?string
    {
        return CalendarDate::ymd($value);
    }

    /**
     * Forms S, P, W and WH: date of birth cannot be earlier than 1 Jan 1935, and the age computed from it
     * must be 18 or above ("Minimum age should be 18 years and above.").
     * Accepts DD-MM-YYYY, DD/MM/YYYY and YYYY-MM-DD (via CalendarDate::ymd).
     *
     * @return list<\Closure>
     */
    private function dobMinYearRule(mixed $formName): array
    {
        // Form WH may be posted as 'WH' or the licence code 'H'.
        if (is_string($formName) && FormWHSchema::isFormWH($formName)) {
            $formName = FormWHSchema::FORM_NAME;
        }

        if (! in_array($formName, ['S', 'P', 'W', 'WH'], true)) {
            return [];
        }

        // Form S, Form P, Form W and Form WH: the age comes from the DOB itself, not the posted (client-computed) `age`.
        // Form P uses the same limits and wording (FormPApplicantRules::dobError mirrors this closure).
        $checkAge = in_array($formName, ['S', 'P', 'W', 'WH'], true);

        return [
            function (string $attribute, mixed $value, \Closure $fail) use ($checkAge): void {
                $ymd = is_scalar($value) ? $this->calendarDateYmd($value) : null;
                if ($ymd !== null && $ymd < FormSApplicantRules::MIN_DOB) {
                    $fail('Year of birth cannot be earlier than 1935.');

                    return;
                }
                if ($checkAge && $ymd !== null
                    && ($error = FormSApplicantRules::dobAgeError($ymd, now()->toDateString())) !== null) {
                    $fail($error);
                }
            },
        ];
    }

    private function applicantEmailValidationRule(bool $required, ?string $formName): string
    {
        $max = FormPSchema::isFormP($formName) ? 50 : 191;

        return ($required ? 'required' : 'nullable').'|email|max:'.$max;
    }

    /** Start-of-day Carbon in app timezone from a date-only value. */
    private function calendarDateStartOfDay(mixed $value): ?Carbon
    {
        $ymd = CalendarDate::ymd($value);
        if ($ymd === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $ymd, (string) config('app.timezone'))->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Inclusive calendar Y/M/D for Form S work experience (aligned with front-end `calendarDiffYMD`).
     * Both From and To count: e.g. 01-07-2020 → 30-06-2021 = 1y 0m 0d; → 01-07-2021 = 1y 0m 1d.
     *
     * @return array{y:int,m:int,d:int}|null
     */
    private function workExperienceCalendarYmd(?string $fromRaw, ?string $toRaw): ?array
    {
        if ($fromRaw === null || $fromRaw === '' || $toRaw === null || $toRaw === '') {
            return null;
        }

        try {
            $from = $this->calendarDateStartOfDay($fromRaw);
            $to = $this->calendarDateStartOfDay($toRaw);
            if ($from === null || $to === null) {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        if ($to->lt($from)) {
            return null;
        }

        $end = $to->copy()->addDay();

        $y = $end->year - $from->year;
        $m = $end->month - $from->month;
        $d = $end->day - $from->day;

        if ($d < 0) {
            $m--;
            $d += Carbon::create($end->year, $end->month, 1)->subDay()->day;
        }
        if ($m < 0) {
            $y--;
            $m += 12;
        }
        if ($d < 0) {
            $m--;
            if ($m < 0) {
                $y--;
                $m += 12;
            }
            $d += Carbon::create($end->year, $end->month, 1)->subDay()->day;
        }

        return [
            'y' => (int) $y,
            'm' => (int) $m,
            'd' => (int) $d,
        ];
    }

    /**
     * Duration columns for `tnelb_applicants_exp`: Form S calendar Y/M/D (when flagged);
     * `total_exp` for Form S, W, WH, and P when flagged and the column exists.
     *
     * @param  array  $workRow  Output of mapWorkExperienceRow()
     * @return array<string, mixed>
     */
    private function mstExperienceDurationForDb(array $workRow): array
    {
        static $hasTotalExpColumn = null;
        if ($hasTotalExpColumn === null) {
            $hasTotalExpColumn = Schema::hasColumn('tnelb_applicants_exp', 'total_exp');
        }

        $out = [];
        if (!empty($workRow['store_work_duration_ymd'])) {
            $out['total_y'] = $workRow['total_y'];
            $out['total_m'] = $workRow['total_m'];
            $out['total_d'] = $workRow['total_d'];
        }
        if ($hasTotalExpColumn && !empty($workRow['store_total_exp'])) {
            $out['total_exp'] = numeric_total_exp_years($workRow['total_exp']);
        }

        return $out;
    }

    /**
     * Form S contractor category + licence share `emp_cate` (no separate licence column).
     *
     * @return array{category: ?string, licence: ?string}
     */
    private function decodeFormSContractorEmpCate(?string $stored): array
    {
        $decoded = form_s_decode_contractor_emp_cate($stored);

        return [
            'category' => $decoded['category'] !== '' ? $decoded['category'] : null,
            'licence' => $decoded['licence'] !== '' ? $decoded['licence'] : null,
        ];
    }

    private function encodeFormSContractorEmpCate(?string $category, ?string $licence): ?string
    {
        return form_s_encode_contractor_emp_cate($category, $licence);
    }

    /**
     * @return array<string, mixed>
     */
    private function mstExperienceRowToDbPayload(array $workRow, array $documents = []): array
    {
        $orgName = $workRow['org_name'] ?? $workRow['company_name'] ?? null;

        $payload = [
            'emp_type' => $workRow['emp_type'] ?? null,
            'emp_cate' => $workRow['emp_cate'] ?? null,
            'member_name' => $workRow['member_name'] ?? null,
            'org_name' => ($orgName !== null && $orgName !== '') ? $orgName : null,
            'org_address' => $workRow['org_address'] ?? null,
            'from_date' => $workRow['from_date'] ?? null,
            'to_date' => $workRow['to_date'] ?? null,
            'work_to_till_date' => (int) ($workRow['work_to_till_date'] ?? 0),
            'designation' => ($workRow['designation'] ?? '') !== '' ? $workRow['designation'] : null,
            'nature_work' => $workRow['nature_work'] ?? null,
            'voltage_level' => $workRow['voltage_level'] ?? null,
            'transformer_kva' => $workRow['transformer_kva'] ?? null,
            ...$this->mstExperienceDurationForDb($workRow),
        ];

        if (Schema::hasColumn('tnelb_applicants_exp', 'intimation_date')
            && array_key_exists('intimation_date', $workRow)) {
            $payload['intimation_date'] = $workRow['intimation_date'];
        }

        if (Schema::hasColumn('tnelb_applicants_exp', 'board_meeting_details')
            && array_key_exists('board_meeting_details', $workRow)) {
            $payload['board_meeting_details'] = $workRow['board_meeting_details'];
        }
        if (Schema::hasColumn('tnelb_applicants_exp', 'board_meeting_date')
            && array_key_exists('board_meeting_date', $workRow)) {
            $payload['board_meeting_date'] = $workRow['board_meeting_date'];
        }

        if (array_key_exists('support_document', $documents)) {
            $payload['support_document'] = $documents['support_document'];
        }
        if (array_key_exists('releive_document', $documents)) {
            $payload['releive_document'] = $documents['releive_document'];
        }

        return $payload;
    }

    /**
     * File inputs are posted as work_document[0], work_document[2], … so a file on
     * card 2 is not packed as work_document[0].
     */
    private function requestWorkRowFile(Request $request, string $field, $key): ?UploadedFile
    {
        $files = $request->file($field);
        if ($files instanceof UploadedFile) {
            return ((string) $key === '0' || (int) $key === 0) ? $files : null;
        }
        if (! is_array($files)) {
            $named = $request->file($field.'.'.$key);
            return $named instanceof UploadedFile ? $named : null;
        }

        $file = $files[$key] ?? $files[(string) $key] ?? $files[(int) $key] ?? null;

        return $file instanceof UploadedFile ? $file : null;
    }

    /**
     * @return array{support_document: ?string, releive_document: ?string, pending_support_upload: ?UploadedFile, pending_relieve_upload: ?UploadedFile}
     */
    private function resolveWorkRowDocuments(
        Request $request,
        $key,
        CC_Experience|null $existing,
        bool $supportRemoved,
        bool $relieveRemoved,
        ?CC_CompetencyMeta $workflowForm = null,
        ?string $formName = null
    ): array {
        $useVersioned = $workflowForm
            && $this->formSDocumentHandler()->usesVersionedStorage($formName);
        $pendingSupportUpload = null;
        $pendingRelieveUpload = null;

        $support = null;
        $existingSupport = $request->existing_work_document[$key] ?? null;
        if (! $supportRemoved && $existingSupport !== null && $existingSupport !== ''
            && $this->isValidCompetencyAjaxDocPath($existingSupport, 'work')) {
            $support = $existingSupport;
        }
        $uploadedSupport = $this->requestWorkRowFile($request, 'work_document', $key);
        if ($uploadedSupport && $uploadedSupport->isValid()) {
            $file = $uploadedSupport;
            if ($useVersioned) {
                $pendingSupportUpload = $file;
                if ($support === null && $existing !== null && ! $supportRemoved) {
                    $support = $existing->support_document ?? $existing->upload_document;
                }
            } else {
                $filename = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
                $file->move(public_path('work_experience'), $filename);
                $support = 'work_experience/'.$filename;
            }
        }
        if ($support === null && $existing !== null && ! $supportRemoved) {
            $support = $existing->support_document ?? $existing->upload_document;
        }

        $relieve = null;
        $existingRelieve = $request->existing_work_relieving_document[$key] ?? null;
        if (! $relieveRemoved && $existingRelieve !== null && $existingRelieve !== ''
            && $this->isValidCompetencyAjaxDocPath($existingRelieve, 'work')) {
            $relieve = $existingRelieve;
        }
        $uploadedRelieve = $this->requestWorkRowFile($request, 'work_relieving_letter', $key);
        $hasNewRelieve = $uploadedRelieve && $uploadedRelieve->isValid();
        if ($hasNewRelieve) {
            $file = $uploadedRelieve;
            if ($useVersioned) {
                $pendingRelieveUpload = $file;
                if ($relieve === null && $existing !== null && ! $relieveRemoved) {
                    $relieve = $existing->releive_document;
                }
            } else {
                $filename = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
                $file->move(public_path('work_experience'), $filename);
                $relieve = 'work_experience/'.$filename;
            }
        }
        if ($relieve === null && $existing !== null && ! $relieveRemoved) {
            $relieve = $existing->releive_document;
        }

        return [
            'support_document' => $supportRemoved ? null : $support,
            'releive_document' => ($relieveRemoved && ! $hasNewRelieve) ? null : $relieve,
            'pending_support_upload' => $pendingSupportUpload,
            'pending_relieve_upload' => $pendingRelieveUpload,
        ];
    }

    private function applyPendingFormSExperienceRelieveUpload(
        Request $request,
        $key,
        CC_CompetencyMeta $workflowForm,
        CC_Experience $experience,
        UploadedFile $file
    ): ?string {
        $reasons = $request->input('experience_replacement_reason');
        $reason = is_array($reasons)
            ? ($reasons[$key] ?? null)
            : $request->input('experience_replacement_reason.' . $key);

        return $this->formSDocumentHandler()->handleExperienceRelieveUpload(
            $workflowForm,
            $experience,
            $file,
            $reason
        );
    }

    private function applyPendingFormSExperienceDocumentUploads(
        Request $request,
        $key,
        CC_CompetencyMeta $workflowForm,
        CC_Experience $experience,
        array $documents
    ): void {
        if (! empty($documents['pending_support_upload'])) {
            $path = $this->applyPendingFormSExperienceSupportUpload(
                $request,
                $key,
                $workflowForm,
                $experience,
                $documents['pending_support_upload']
            );
            if ($path !== null
                && trim((string) $path) !== trim((string) ($experience->support_document ?? ''))
            ) {
                $experience->update(['support_document' => $path]);
            }
        }

        if (! empty($documents['pending_relieve_upload'])) {
            $path = $this->applyPendingFormSExperienceRelieveUpload(
                $request,
                $key,
                $workflowForm,
                $experience,
                $documents['pending_relieve_upload']
            );
            if ($path !== null
                && trim((string) $path) !== trim((string) ($experience->relieve_document ?? $experience->releive_document ?? ''))
            ) {
                $experience->update(['releive_document' => $path]);
            }
        }
    }

    private function applyPendingFormSExperienceSupportUpload(
        Request $request,
        $key,
        CC_CompetencyMeta $workflowForm,
        CC_Experience $experience,
        UploadedFile $file
    ): ?string {
        $reasons = $request->input('experience_replacement_reason');
        $reason = is_array($reasons)
            ? ($reasons[$key] ?? null)
            : $request->input('experience_replacement_reason.' . $key);

        return $this->formSDocumentHandler()->handleExperienceSupportUpload(
            $workflowForm,
            $experience,
            $file,
            $reason
        );
    }

    private function mapWorkExperienceRow(Request $request, $key, ?string $formName): array
    {
        $normalizedForm = strtoupper((string) $formName);
        $isFormS = $normalizedForm === 'S';
        $isFormW = FormWSchema::isFormW($normalizedForm);
        $isFormWH = FormWHSchema::isFormWH($normalizedForm);
        $isCardWorkForm = $isFormS || $isFormW || $isFormWH;
        /** Form S, W, WH, P: persist decimal years to `total_exp` (uses `work_experience_total[]` first). */
        $storesTotalExp = in_array($normalizedForm, ['S', 'W', 'WH', 'P'], true);

        $orgName = $isCardWorkForm
            ? trim((string) ($request->work_employer_name[$key] ?? $request->work_level[$key] ?? ''))
            : trim((string) ($request->work_level[$key] ?? ''));

        $orgAddress = $isCardWorkForm
            ? trim((string) ($request->work_organisation_address[$key] ?? ''))
            : '';

        $experience = $storesTotalExp
            ? trim((string) ($request->work_experience_total[$key] ?? $request->experience[$key] ?? ''))
            : trim((string) ($request->experience[$key] ?? ''));

        $designation = trim((string) ($request->designation[$key] ?? ''));
        $empType = trim((string) ($request->work_employment_type[$key] ?? ''));
        $fromDate = trim((string) ($request->work_date_from[$key] ?? ''));
        $toDate = trim((string) ($request->work_date_to[$key] ?? ''));
        $intimationDate = trim((string) ($request->work_intimation_date[$key] ?? ''));
        $boardMeetingDetails = '';
        $boardMeetingDate = '';
        if ($isCardWorkForm && strtolower($empType) === self::FORM_S_BOARD_MEMBER_EMP_TYPE) {
            $boardMeetingDetails = trim((string) ($request->work_board_meeting_details[$key] ?? ''));
            $boardMeetingDate = trim((string) ($request->work_board_meeting_date[$key] ?? ''));
        }

        $natureWork = $isFormS ? trim((string) ($request->work_nature_of_work[$key] ?? '')) : '';
        $voltageLevel = $isFormS ? trim((string) ($request->work_voltage_level[$key] ?? '')) : '';
        $kvaList = $request->input('work_transformer_kva', []);
        if (! is_array($kvaList)) {
            $kvaList = ($kvaList !== null && $kvaList !== '') ? [(string) $kvaList] : [];
        }
        $kvaRaw = $isFormS ? trim((string) ($kvaList[$key] ?? '')) : '';
        /* Up to 650V never stores kVA. */
        if ($isFormS && strtolower($voltageLevel) === 'up_to_650v') {
            $kvaRaw = '';
        }

        $empCate = null;
        $memberName = null;
        if ($isCardWorkForm && strtolower($empType) === 'electrical_contractor') {
            $empCate = $this->encodeFormSContractorEmpCate(
                trim((string) ($request->work_contractor_category[$key] ?? '')),
                trim((string) ($request->work_licence_number[$key] ?? ''))
            );
        } elseif ($isCardWorkForm && strtolower($empType) === self::FORM_S_BOARD_MEMBER_EMP_TYPE) {
            $postedMember = trim((string) ($request->work_board_member_name[$key] ?? ''));
            $memberName = $postedMember !== '' ? $postedMember : null;
        } elseif (! $isCardWorkForm && $orgName !== '') {
            $empCate = $orgName;
        }

        $workToTillDate = 0;
        // Form P also has the "Till date (currently working)" tick, without the S/W/WH-only card fields.
        if ($isCardWorkForm || $normalizedForm === 'P') {
            $tillFlags = $request->work_to_till_date ?? [];
            $tillRaw = is_array($tillFlags) ? ($tillFlags[$key] ?? '0') : '0';
            $workToTillDate = FormSWorkTillDate::isChecked($tillRaw) ? 1 : 0;
            if ($workToTillDate === 1) {
                $toDate = $this->today;
            }
        }
        if ($isCardWorkForm) {
            $intimationDate = '';
        } elseif (strtolower($empType) !== 'contractor') {
            $intimationDate = '';
        }

        $ymd = $isCardWorkForm
            ? $this->workExperienceCalendarYmd(
                $fromDate !== '' ? $fromDate : null,
                $toDate !== '' ? $toDate : null
            )
            : null;


        return [
            'org_name' => $orgName,
            'org_address' => ($orgAddress !== '' ? $orgAddress : null),
            'company_name' => $orgName,
            'experience' => $experience,
            'designation' => $designation,
            'emp_type' => ($empType !== '' ? $empType : null),
            'emp_cate' => $empCate,
            'member_name' => $memberName,
            'nature_work' => ($natureWork !== '' ? $natureWork : null),
            'voltage_level' => ($voltageLevel !== '' ? $voltageLevel : null),
            'transformer_kva' => ($kvaRaw !== '' ? $kvaRaw : null),
            'from_date' => ($fromDate !== '' ? CalendarDate::ymd($fromDate) : null),
            'to_date' => ($toDate !== '' ? CalendarDate::ymd($toDate) : null),
            'work_to_till_date' => $workToTillDate,
            'intimation_date' => ($intimationDate !== '' ? CalendarDate::ymd($intimationDate) : null),
            'board_meeting_details' => ($boardMeetingDetails !== '' ? $boardMeetingDetails : null),
            'board_meeting_date' => ($boardMeetingDate !== '' ? CalendarDate::ymd($boardMeetingDate) : null),
            'total_exp' => ($experience !== '' ? $experience : null),
            'total_y' => $isCardWorkForm ? ($ymd['y'] ?? null) : null,
            'total_m' => $isCardWorkForm ? ($ymd['m'] ?? null) : null,
            'total_d' => $isCardWorkForm ? ($ymd['d'] ?? null) : null,
            'store_work_duration_ymd' => $isCardWorkForm,
            'store_total_exp' => $storesTotalExp,
            'is_empty' => ($orgName === '' && $experience === '' && $designation === ''),
        ];
    }

    /**
     * Upsert one work-experience row for draft saves. When work_id[] is absent (apply-form-s after
     * preview), match an existing row by natural key so Save as Draft does not insert duplicates.
     */
    private function upsertWorkExperienceDraftRow(
        Request $request,
        $key,
        string $loginId,
        string $applicationId,
        array $workRow,
        array &$claimedWorkIds,
        bool $requireAllFields = true,
        ?CC_CompetencyMeta $workflowForm = null,
        ?string $formName = null
    ): void {
        $experienceModel = $this->resolveExperienceModelClass($workflowForm, $formName);
        $masterApplicationId = $this->resolveFormSMasterApplicationIdFromWorkflow(
            $workflowForm,
            $formName,
            $applicationId
        );

        $orgName = trim((string) ($workRow['org_name'] ?? $workRow['company_name'] ?? ''));
        $expYears = trim((string) ($workRow['experience'] ?? ''));
        $designation = trim((string) ($workRow['designation'] ?? ''));
        $expYearsEmpty = $expYears === '' || (is_numeric($expYears) && (float) $expYears == 0.0);

        if ($requireAllFields) {
            if ($orgName === '' || $expYearsEmpty || $designation === '') {
                return;
            }
        } elseif ($orgName === '' && $designation === '') {
            /* Placeholder 7a/7b cards often post duration 0 — do not insert a blank row. */
            return;
        }

        $workId = trim((string) ($request->work_id[$key] ?? ''));
        $work = ($workId !== '') ? $experienceModel::find($workId) : null;
        if ($work && (string) $work->application_id !== (string) $masterApplicationId) {
            $work = null;
        }

        $supportRemoved = isset($request->removed_document_work[$key]) && $request->removed_document_work[$key] == '1';
        $relieveRemoved = isset($request->removed_document_work_relieving[$key])
            && $request->removed_document_work_relieving[$key] == '1';

        $documents = $this->resolveWorkRowDocuments(
            $request,
            $key,
            $work,
            $supportRemoved,
            $relieveRemoved,
            $workflowForm,
            $formName
        );
        $rowPayload = $this->mstExperienceRowToDbPayload($workRow);

        if ($work) {
            $claimedWorkIds[] = (int) $work->getKey();
            $updateDocs = [];
            if ($documents['support_document'] !== null || $supportRemoved) {
                $updateDocs['support_document'] = $documents['support_document'];
            }
            if ($documents['releive_document'] !== null || $relieveRemoved) {
                $updateDocs['releive_document'] = $documents['releive_document'];
            }
            $work->update(array_merge($rowPayload, $updateDocs));

            if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
                if ($workflowForm && $work instanceof CC_Experience) {
                    $this->applyPendingFormSExperienceDocumentUploads(
                        $request,
                        $key,
                        $workflowForm,
                        $work->fresh(),
                        $documents
                    );
                }
            }

            return;
        }

        $existing = null;
        $matchOrg = $workRow['org_name'] ?? $workRow['company_name'] ?? null;
        if ($matchOrg !== null && $matchOrg !== '') {
            $matchQuery = $experienceModel::where('login_id', $loginId)
                ->where('application_id', $masterApplicationId)
                ->where('org_name', $matchOrg);

            if ($workRow['emp_type'] !== null) {
                $matchQuery->where('emp_type', $workRow['emp_type']);
            }
            if ($workRow['from_date'] !== null) {
                $matchQuery->whereDate('from_date', $workRow['from_date']);
            }
            if ($workRow['to_date'] !== null) {
                $matchQuery->whereDate('to_date', $workRow['to_date']);
            }
            if (! empty($claimedWorkIds)) {
                $matchQuery->whereNotIn('exp_id', $claimedWorkIds);
            }

            $existing = $matchQuery->first();
        }

        if ($existing) {
            $claimedWorkIds[] = (int) $existing->getKey();
            $updateDocs = [];
            if ($documents['support_document'] !== null) {
                $updateDocs['support_document'] = $documents['support_document'];
            } elseif ($supportRemoved) {
                $updateDocs['support_document'] = null;
            } elseif (! $supportRemoved && $existing->support_document) {
                $updateDocs['support_document'] = $existing->support_document;
            } elseif (! $supportRemoved && $existing->upload_document) {
                $updateDocs['support_document'] = $existing->upload_document;
            }
            if ($documents['releive_document'] !== null) {
                $updateDocs['releive_document'] = $documents['releive_document'];
            } elseif ($relieveRemoved) {
                $updateDocs['releive_document'] = null;
            } elseif (! $relieveRemoved && $existing->releive_document) {
                $updateDocs['releive_document'] = $existing->releive_document;
            }

            $existing->update(array_merge($rowPayload, $updateDocs));

            if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
                if ($workflowForm && $existing instanceof CC_Experience) {
                    $this->applyPendingFormSExperienceDocumentUploads(
                        $request,
                        $key,
                        $workflowForm,
                        $existing->fresh(),
                        $documents
                    );
                }
            }

            return;
        }

        $created = $experienceModel::create(array_merge(
            $rowPayload,
            [
                'login_id' => $loginId,
                'application_id' => $masterApplicationId,
                'support_document' => $documents['support_document'],
                'releive_document' => $documents['releive_document'],
            ]
        ));

        $claimedWorkIds[] = (int) $created->getKey();

        if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
            if ($workflowForm && $created instanceof CC_Experience) {
                $this->applyPendingFormSExperienceDocumentUploads(
                    $request,
                    $key,
                    $workflowForm,
                    $created->fresh(),
                    $documents
                );
            }
        }
    }

    /**
     * Renewal / competency flows that upsert work rows by natural key (org + dates for Form S).
     */
    private function persistWorkExperienceUpdateOrCreate(
        Request $request,
        string $loginId,
        string $applicationId,
        ?string $formName,
        ?CC_CompetencyMeta $workflowForm = null
    ): void {
        if ($this->shouldSnapshotChildDocuments($workflowForm, $formName)) {
            $this->persistChildExperienceSnapshot($request, $workflowForm, $loginId, $formName);

            return;
        }

        if (! $this->hasWorkExperiencePayload($request)) {
            return;
        }

        $isFormS = strtoupper((string) $formName) === 'S';
        $isCardWorkForm = $isFormS || FormWSchema::isFormW($formName) || FormWHSchema::isFormWH($formName);
        $experienceModel = $this->resolveExperienceModelClass($workflowForm, $formName);
        $masterApplicationId = $this->resolveFormSMasterApplicationIdFromWorkflow(
            $workflowForm,
            $formName,
            $applicationId
        );

        foreach ($this->getWorkRowIndexes($request) as $key) {
            $workRow = $this->mapWorkExperienceRow($request, $key, $formName);
            $orgName = $workRow['org_name'] ?? $workRow['company_name'] ?? '';
            $expYears = $workRow['experience'] ?? '';
            $designation = $workRow['designation'] ?? '';

            $supportRemoved = isset($request->removed_document_work[$key]) && $request->removed_document_work[$key] == '1';
            $relieveRemoved = isset($request->removed_document_work_relieving[$key])
                && $request->removed_document_work_relieving[$key] == '1';

            $existingRow = null;
            $workId = trim((string) ($request->work_id[$key] ?? ''));
            if ($workId !== '') {
                $existingRow = $experienceModel::find($workId);
                if ($existingRow && (string) $existingRow->application_id !== (string) $masterApplicationId) {
                    $existingRow = null;
                }
            }

            $documents = $this->resolveWorkRowDocuments(
                $request,
                $key,
                $existingRow,
                $supportRemoved,
                $relieveRemoved,
                $workflowForm,
                $formName
            );

            $hasAnyData = $orgName !== '' || $designation !== ''
                || ! empty($documents['support_document']) || ! empty($documents['releive_document']);
            if (! $hasAnyData) {
                continue;
            }

            $identity = [
                'login_id' => $loginId,
                'application_id' => $masterApplicationId,
            ];

            if ($workId !== '' && $existingRow) {
                $identity = ['exp_id' => $existingRow->getKey()];
            } elseif ($isCardWorkForm && $orgName !== '') {
                $identity['org_name'] = $orgName;
                if (! empty($workRow['from_date'])) {
                    $identity['from_date'] = $workRow['from_date'];
                }
            } elseif ($orgName !== '') {
                $identity['emp_cate'] = $orgName;
            } elseif (! empty($workRow['emp_cate'])) {
                $identity['emp_cate'] = $workRow['emp_cate'];
            }

            $experience = $experienceModel::updateOrCreate(
                $identity,
                $this->mstExperienceRowToDbPayload($workRow, $documents)
            );

            if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
                if ($workflowForm && $experience instanceof CC_Experience) {
                    $this->applyPendingFormSExperienceDocumentUploads(
                        $request,
                        $key,
                        $workflowForm,
                        $experience->fresh(),
                        $documents
                    );
                }
            }
        }
    }

    private function shouldSnapshotChildDocuments(?CC_CompetencyMeta $workflowForm, ?string $formName): bool
    {
        return $this->shouldSnapshotExperienceOnChild($workflowForm, $formName);
    }

    private function shouldSnapshotExperienceOnChild(?CC_CompetencyMeta $workflowForm, ?string $formName): bool
    {
        if (! $workflowForm instanceof CC_CompetencyMeta || ! $this->isCompetencyForm($formName)) {
            return false;
        }

        return app(FormSApplicationWorkflowService::class)->isRenewalApplication($workflowForm);
    }

    /**
     * Existing till-date rows may only change Till date, To date, Relieving, and duration.
     *
     * @param  array<string, mixed>  $workRow
     * @return array<string, mixed>
     */
    private function overlayLockedTillDateExperienceFromParent(array $workRow, CC_Experience $parentExp): array
    {
        $workRow['emp_type'] = $parentExp->emp_type;
        $workRow['emp_cate'] = $parentExp->emp_cate;
        $workRow['member_name'] = $parentExp->member_name;
        $workRow['org_name'] = $parentExp->org_name;
        $workRow['company_name'] = $parentExp->org_name;
        $workRow['org_address'] = $parentExp->org_address;
        $workRow['designation'] = $parentExp->designation;
        $workRow['from_date'] = $this->calendarDateYmd($parentExp->from_date);
        $workRow['nature_work'] = $parentExp->nature_work;
        $workRow['voltage_level'] = $parentExp->voltage_level;
        $workRow['transformer_kva'] = $parentExp->transformer_kva;
        $workRow['board_meeting_details'] = $parentExp->board_meeting_details;
        $workRow['board_meeting_date'] = $this->calendarDateYmd($parentExp->board_meeting_date);

        return $workRow;
    }

    /**
     * Returned renewal: an old (copied) finished experience row is fully locked, so every text value,
     * the To date and the duration come from the parent row. Documents keep their own replace flow.
     *
     * @param  array<string, mixed>  $workRow
     * @return array<string, mixed>
     */
    private function useParentExperienceValues(array $workRow, CC_Experience $parentExp): array
    {
        $workRow = $this->overlayLockedTillDateExperienceFromParent($workRow, $parentExp);
        $workRow['to_date'] = $this->calendarDateYmd($parentExp->to_date);
        $workRow['work_to_till_date'] = (int) ($parentExp->work_to_till_date ?? 0);
        $workRow['store_work_duration_ymd'] = true;
        $workRow['total_y'] = $parentExp->total_y;
        $workRow['total_m'] = $parentExp->total_m;
        $workRow['total_d'] = $parentExp->total_d;
        $workRow['store_total_exp'] = true;
        $workRow['total_exp'] = $parentExp->total_exp;

        return $workRow;
    }

    /**
     * A returned (QU) renewal of Form S / W / WH / P is being saved again: old rows copied from the
     * previous certificate must keep the parent values (see persistChild*Snapshot). Set once per request
     * by draft_update / update; never set for the first renewal submit or for N / D / A applications.
     */
    private function markReturnedRenewalSave(Request $request, $form): void
    {
        if (! $form || ! $this->isCompetencyForm(strtoupper(trim((string) ($form->form_name ?? ''))))) {
            return;
        }
        if (strtoupper(trim((string) ($form->appl_type ?? ''))) !== 'R') {
            return;
        }
        if (strtoupper(trim((string) ($form->app_status ?? ''))) !== 'QU') {
            return;
        }

        $request->attributes->set('returned_renewal_save', true);
    }

    private function isReturnedRenewalSave(Request $request): bool
    {
        return $request->attributes->get('returned_renewal_save') === true;
    }

    /**
     * Renewal submit: store a full experience snapshot on the renewal application_id.
     * Copied parent rows keep the parent document path (no re-upload). Newly chosen files
     * are stored under FORM_S/RENEWAL/…. Parent cc_exp is not updated.
     */
    private function persistChildExperienceSnapshot(
        Request $request,
        CC_CompetencyMeta $child,
        string $loginId,
        ?string $formName
    ): void {
        $workflow = app(FormSApplicationWorkflowService::class);
        $parent = $workflow->masterApplication($child);
        $parentId = $this->childDocumentSnapshotService()->experienceSourceApplicationId($parent);
        $childId = (string) $child->application_id;
        $renewalCreatedAt = $child->getRawOriginal('created_at');
        $returnedRenewal = $this->isReturnedRenewalSave($request);
        // This renewal's own rows before they are replaced: a posted work_id of a row the applicant added
        // keeps that row's original created_at, so it stays a new row after every re-save.
        $priorChildExp = CC_Experience::where('application_id', $childId)->orderBy('exp_id')->get()
            ->keyBy(fn ($row) => (string) $row->exp_id);

        CC_Experience::where('application_id', $childId)->delete();

        $copiedSourceIds = [];
        $usedPriorIds = [];

        foreach ($this->getWorkRowIndexes($request) as $key) {
            $workRow = $this->mapWorkExperienceRow($request, $key, $formName);
            $workId = trim((string) ($request->work_id[$key] ?? ''));
            $priorRow = $workId !== '' ? $priorChildExp->get($workId) : null;
            if ($priorRow) {
                $usedPriorIds[$workId] = true;
            }
            $parentExp = null;
            if ($workId !== '') {
                $found = CC_Experience::find($workId);
                // Returned renewal: the posted work_id is this renewal's own (just deleted) row, so find
                // its parent from the saved row, not from the posted (possibly changed) values.
                if (! $found && $returnedRenewal) {
                    $found = $priorRow;
                }
                $parentExp = $this->childDocumentSnapshotService()
                    ->resolveParentExperienceFromPostedId($found, $parentId);
                if (! $parentExp && $returnedRenewal && $priorRow) {
                    $parentExp = $this->matchParentExperienceFromPostedRow($parentId, [
                        'org_name' => $priorRow->org_name,
                        'designation' => $priorRow->designation,
                        'from_date' => $this->calendarDateYmd($priorRow->from_date),
                        'to_date' => $this->calendarDateYmd($priorRow->to_date),
                    ], $copiedSourceIds);
                }
            }
            // Returned renewal: the same old row posted twice (e.g. a repeated work_id) is copied once only;
            // the repeat is handled as a NEW row.
            if ($returnedRenewal && $parentExp && isset($copiedSourceIds[(int) $parentExp->exp_id])) {
                $parentExp = null;
            }
            if (! $parentExp) {
                $parentExp = $this->matchParentExperienceFromPostedRow($parentId, $workRow, $copiedSourceIds);
            }

            // Returned renewal: an old row whose parent has a blank organisation / address / designation /
            // From date is fully editable on the page, so the posted row is saved as a NEW row. Its parent is
            // still marked as handled so the bare parent copy is not restored next to it.
            $parentHasBlank = $returnedRenewal && $parentExp && $this->parentExperienceHasBlank($parentExp, $formName);
            if ($parentHasBlank) {
                $copiedSourceIds[(int) $parentExp->exp_id] = true;
                $parentExp = null;
            }

            // created_at: an old row keeps the parent row's date, a row added in this renewal keeps its
            // original date, a brand-new row gets now() (Eloquent default).
            $keepCreatedAt = null;
            if ($parentExp) {
                $keepCreatedAt = OldRowChecker::keepParentCreatedDate(
                    $parentExp->getRawOriginal('created_at'),
                    $renewalCreatedAt
                );
            } elseif ($priorRow) {
                $keepCreatedAt = OldRowChecker::toDateText($priorRow->getRawOriginal('created_at'));
                // A blank-parent row saved earlier with the parent's (old) date now becomes new: now().
                if ($parentHasBlank && OldRowChecker::isOldRow($keepCreatedAt, $renewalCreatedAt)) {
                    $keepCreatedAt = null;
                }
            }
            $createdAtPayload = $keepCreatedAt !== null ? ['created_at' => $keepCreatedAt] : [];

            $isTillDateRow = $parentExp && (
                (int) ($parentExp->work_to_till_date ?? 0) === 1
                || (! empty($parentExp->from_date) && empty($parentExp->to_date))
            );
            if ($isTillDateRow) {
                $workRow = $this->overlayLockedTillDateExperienceFromParent($workRow, $parentExp);
                if ($returnedRenewal) {
                    // Old till-date row: duration from the final (parent) From date and the posted To date,
                    // not from the client's work_experience_total[].
                    $workRow = $this->recountExperienceDuration($workRow);
                }
            } elseif ($parentExp && $returnedRenewal) {
                $workRow = $this->useParentExperienceValues($workRow, $parentExp);
            }

            $orgName = trim((string) ($workRow['org_name'] ?? $workRow['company_name'] ?? ''));
            $designation = trim((string) ($workRow['designation'] ?? ''));
            $isFormPWork = FormPSchema::isFormP($formName);
            if ($isFormPWork) {
                if ($orgName === '' && $designation === '') {
                    continue;
                }
            } elseif ($orgName === '' || $designation === '') {
                continue;
            }

            if ($parentExp) {
                $pendingDocs = $this->resolveWorkRowDocuments(
                    $request,
                    $key,
                    $parentExp,
                    isset($request->removed_document_work[$key]) && $request->removed_document_work[$key] == '1',
                    isset($request->removed_document_work_relieving[$key])
                        && $request->removed_document_work_relieving[$key] == '1',
                    $child,
                    $formName
                );
                $hasPendingUpload = ! empty($pendingDocs['pending_support_upload'])
                    || ! empty($pendingDocs['pending_relieve_upload']);
                if (! $isTillDateRow && ! $hasPendingUpload) {
                    $copiedSourceIds[(int) $parentExp->exp_id] = true;
                    // Returned renewal: keep documents already replaced on this renewal's saved row.
                    $this->copyOldExperienceRow(
                        $parentExp,
                        $returnedRenewal ? $priorRow : null,
                        $loginId,
                        $childId,
                        $createdAtPayload
                    );
                    continue;
                }
            }

            $supportRemoved = isset($request->removed_document_work[$key]) && $request->removed_document_work[$key] == '1';
            $relieveRemoved = isset($request->removed_document_work_relieving[$key])
                && $request->removed_document_work_relieving[$key] == '1';

            $documents = $this->resolveWorkRowDocuments(
                $request,
                $key,
                $parentExp,
                $supportRemoved,
                $relieveRemoved,
                $child,
                $formName
            );

            if ($parentExp) {
                if (empty($documents['pending_support_upload']) && empty($documents['support_document']) && ! $supportRemoved) {
                    $documents['support_document'] = $parentExp->support_document ?? $parentExp->upload_document;
                }
                if (empty($documents['pending_relieve_upload']) && empty($documents['releive_document']) && ! $relieveRemoved) {
                    $documents['releive_document'] = $parentExp->relieve_document ?? $parentExp->releive_document;
                }
            }

            if ($isTillDateRow && $parentExp) {
                $documents['pending_support_upload'] = null;
                $documents['support_document'] = $parentExp->support_document ?? $parentExp->upload_document;
            }

            $sourceExpId = $parentExp ? (int) $parentExp->exp_id : 0;
            if ($sourceExpId > 0) {
                $copiedSourceIds[$sourceExpId] = true;
            }

            $created = CC_Experience::create(array_merge(
                $this->mstExperienceRowToDbPayload($workRow, $documents),
                [
                    'login_id' => $loginId,
                    'application_id' => $childId,
                ],
                $createdAtPayload
            ));

            if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
                $this->applyPendingFormSExperienceDocumentUploads(
                    $request,
                    $key,
                    $child,
                    $created->fresh(),
                    $documents
                );
            }
        }

        // Returned renewal: old rows can be absent from the POST (their inputs are disabled on the page).
        // Keep this renewal's own saved copy of such a row (dates / relieving / replaced documents) instead
        // of re-copying the bare parent row below.
        $savedByParent = [];
        if ($returnedRenewal) {
            // Old saved rows first, so a removed NEW row that looks like a parent row never wins. A saved row
            // that is NEW by its date is only used when the dates cannot tell (renewal saved before dates
            // were kept, see OldRowChecker::needParentMatch).
            $savedDatesUnclear = OldRowChecker::needParentMatch(
                $priorChildExp->map(fn ($row) => $row->getRawOriginal('created_at'))->all(),
                $renewalCreatedAt
            );
            foreach ($this->savedRowsOldFirst($priorChildExp, $renewalCreatedAt) as $savedId => $savedRow) {
                if (isset($usedPriorIds[(string) $savedId])) {
                    continue;
                }
                if (! $savedDatesUnclear
                    && ! OldRowChecker::isOldRow($savedRow->getRawOriginal('created_at'), $renewalCreatedAt)
                ) {
                    continue;
                }
                $savedParent = $this->childDocumentSnapshotService()
                    ->resolveParentExperienceFromPostedId($savedRow, $parentId)
                    ?? $this->matchParentExperienceFromPostedRow($parentId, [
                        'org_name' => $savedRow->org_name,
                        'designation' => $savedRow->designation,
                        'from_date' => $this->calendarDateYmd($savedRow->from_date),
                        'to_date' => $this->calendarDateYmd($savedRow->to_date),
                    ], []);
                $savedParentId = $savedParent ? (int) $savedParent->exp_id : 0;
                if ($savedParentId > 0 && ! isset($savedByParent[$savedParentId])) {
                    $savedByParent[$savedParentId] = $savedRow;
                }
            }
        }

        foreach (CC_Experience::where('application_id', $parentId)->orderBy('exp_id')->get() as $parentExp) {
            $parentExpId = (int) ($parentExp->exp_id ?? 0);
            if ($parentExpId <= 0 || isset($copiedSourceIds[$parentExpId])) {
                continue;
            }

            $orgName = trim((string) ($parentExp->org_name ?? ''));
            $designation = trim((string) ($parentExp->designation ?? ''));
            if ($orgName === '' || $designation === '') {
                continue;
            }

            $oldRowCreatedAt = OldRowChecker::keepParentCreatedDate(
                $parentExp->getRawOriginal('created_at'),
                $renewalCreatedAt
            );
            if ($returnedRenewal) {
                $this->copyOldExperienceRow(
                    $parentExp,
                    $savedByParent[$parentExpId] ?? null,
                    $loginId,
                    $childId,
                    $oldRowCreatedAt !== null ? ['created_at' => $oldRowCreatedAt] : []
                );
                continue;
            }

            CC_Experience::create([
                'login_id' => $loginId,
                'application_id' => $childId,
                'emp_type' => $parentExp->emp_type,
                'emp_cate' => $parentExp->emp_cate,
                'member_name' => $parentExp->member_name,
                'org_name' => $orgName,
                'org_address' => $parentExp->org_address,
                'designation' => $designation,
                'from_date' => $this->calendarDateYmd($parentExp->from_date),
                'to_date' => $this->calendarDateYmd($parentExp->to_date),
                'work_to_till_date' => (int) ($parentExp->work_to_till_date ?? 0),
                'total_y' => $parentExp->total_y,
                'total_m' => $parentExp->total_m,
                'total_d' => $parentExp->total_d,
                'total_exp' => numeric_total_exp_years($parentExp->total_exp) ?? $parentExp->total_exp,
                'nature_work' => $parentExp->nature_work,
                'voltage_level' => $parentExp->voltage_level,
                'transformer_kva' => $parentExp->transformer_kva,
                'board_meeting_details' => $parentExp->board_meeting_details,
                'board_meeting_date' => $this->calendarDateYmd($parentExp->board_meeting_date),
                'support_document' => $parentExp->support_document,
                'relieve_document' => $parentExp->relieve_document ?? $parentExp->releive_document,
            ] + ($oldRowCreatedAt !== null ? ['created_at' => $oldRowCreatedAt] : []));
        }
    }

    /**
     * Parent education row with a blank level / institute / month / year / certificate no (OldRowChecker).
     */
    private function parentEducationHasBlank(CC_Education $parentEdu): bool
    {
        return OldRowChecker::hasBlankEducationField([
            'educational_level' => $parentEdu->educational_level,
            'institute_name' => $parentEdu->institute_name,
            'month_passing' => $parentEdu->month_passing,
            'year_of_passing' => $parentEdu->year_of_passing,
            'certificate_no' => $parentEdu->certificate_no,
        ]);
    }

    /**
     * Parent experience row with a blank organisation / designation / From date, or (Forms S / W / WH) a
     * blank organisation address (OldRowChecker). Form P stores no address, so it is not checked there.
     */
    private function parentExperienceHasBlank(CC_Experience $parentExp, ?string $formName): bool
    {
        return OldRowChecker::hasBlankExperienceField([
            'org_name' => $parentExp->org_name,
            'emp_cate' => $parentExp->emp_cate,
            'org_address' => $parentExp->org_address,
            'designation' => $parentExp->designation,
            'from_date' => $this->calendarDateYmd($parentExp->from_date),
        ], ! FormPSchema::isFormP($formName));
    }

    /**
     * This renewal's saved rows (keyed by id, already in id order) with rows older than the renewal start
     * (old rows, see OldRowChecker) first; id order is kept inside each group.
     *
     * @param  \Illuminate\Support\Collection<string, \Illuminate\Database\Eloquent\Model>  $savedRows
     * @return array<string, \Illuminate\Database\Eloquent\Model>
     */
    private function savedRowsOldFirst($savedRows, mixed $renewalCreatedAt): array
    {
        $old = [];
        $other = [];
        foreach ($savedRows as $id => $row) {
            if (OldRowChecker::isOldRow($row->getRawOriginal('created_at'), $renewalCreatedAt)) {
                $old[(string) $id] = $row;
            } else {
                $other[(string) $id] = $row;
            }
        }

        return $old + $other;
    }

    /**
     * Old till-date experience row: recount total_y / total_m / total_d and total_exp on the server from the
     * final From date and To date (Till date = today), with the same helpers the normal save uses
     * (workExperienceCalendarYmd, numeric_total_exp_years). Unchanged when the dates cannot be counted.
     *
     * @param  array<string, mixed>  $workRow
     * @return array<string, mixed>
     */
    private function recountExperienceDuration(array $workRow): array
    {
        $from = $this->calendarDateYmd($workRow['from_date'] ?? null);
        $to = $this->calendarDateYmd($workRow['to_date'] ?? null);
        if ($to === null && (int) ($workRow['work_to_till_date'] ?? 0) === 1) {
            $to = $this->calendarDateYmd($this->today);
        }

        $ymd = $this->workExperienceCalendarYmd($from, $to);
        if ($ymd === null) {
            return $workRow;
        }

        $workRow['total_y'] = $ymd['y'];
        $workRow['total_m'] = $ymd['m'];
        $workRow['total_d'] = $ymd['d'];
        $total = numeric_total_exp_years($ymd['y'].'.'.$ymd['m'].'.'.$ymd['d']);
        $workRow['total_exp'] = $total;
        $workRow['experience'] = $total ?? '';

        return $workRow;
    }

    /**
     * Insert an old (copied) experience row on the renewal: text values from the parent row. When this
     * renewal's own saved copy is given, its documents are kept, and for a till-date parent row also the
     * editable Till date / To date / duration (the only fields the applicant may change on an old row).
     *
     * @param  array<string, string>  $createdAtPayload
     */
    private function copyOldExperienceRow(
        CC_Experience $parentExp,
        ?CC_Experience $savedRow,
        string $loginId,
        string $childId,
        array $createdAtPayload
    ): CC_Experience {
        $payload = [
            'login_id' => $loginId,
            'application_id' => $childId,
            'emp_type' => $parentExp->emp_type,
            'emp_cate' => $parentExp->emp_cate,
            'member_name' => $parentExp->member_name,
            'org_name' => $parentExp->org_name,
            'org_address' => $parentExp->org_address,
            'designation' => $parentExp->designation,
            'from_date' => $this->calendarDateYmd($parentExp->from_date),
            'to_date' => $this->calendarDateYmd($parentExp->to_date),
            'work_to_till_date' => (int) ($parentExp->work_to_till_date ?? 0),
            'total_y' => $parentExp->total_y,
            'total_m' => $parentExp->total_m,
            'total_d' => $parentExp->total_d,
            'total_exp' => numeric_total_exp_years($parentExp->total_exp) ?? $parentExp->total_exp,
            'nature_work' => $parentExp->nature_work,
            'voltage_level' => $parentExp->voltage_level,
            'transformer_kva' => $parentExp->transformer_kva,
            'board_meeting_details' => $parentExp->board_meeting_details,
            'board_meeting_date' => $this->calendarDateYmd($parentExp->board_meeting_date),
            'support_document' => $parentExp->support_document,
            'relieve_document' => $parentExp->relieve_document ?? $parentExp->releive_document,
        ];

        if ($savedRow) {
            $savedSupport = trim((string) ($savedRow->support_document ?? ''));
            if ($savedSupport !== '') {
                $payload['support_document'] = $savedRow->support_document;
            }
            $savedRelieve = trim((string) ($savedRow->relieve_document ?? ''));
            if ($savedRelieve !== '') {
                $payload['relieve_document'] = $savedRow->relieve_document;
            }

            $parentIsTillDate = (int) ($parentExp->work_to_till_date ?? 0) === 1
                || (! empty($parentExp->from_date) && empty($parentExp->to_date));
            if ($parentIsTillDate) {
                $payload['to_date'] = $this->calendarDateYmd($savedRow->to_date);
                $payload['work_to_till_date'] = (int) ($savedRow->work_to_till_date ?? 0);
                $payload['total_y'] = $savedRow->total_y;
                $payload['total_m'] = $savedRow->total_m;
                $payload['total_d'] = $savedRow->total_d;
                $payload['total_exp'] = numeric_total_exp_years($savedRow->total_exp) ?? $savedRow->total_exp;
            }
        }

        return CC_Experience::create($payload + $createdAtPayload);
    }

    /**
     * When locked renewal rows omit work_id[], match the parent row by org/dates
     * so the snapshot does not insert a posted copy and then copy the parent again.
     *
     * @param  array<int, bool>  $copiedSourceIds
     */
    private function matchParentExperienceFromPostedRow(
        string $parentId,
        array $workRow,
        array $copiedSourceIds
    ): ?CC_Experience {
        $orgName = trim((string) ($workRow['org_name'] ?? $workRow['company_name'] ?? ''));
        $designation = trim((string) ($workRow['designation'] ?? ''));
        if ($orgName === '' || $designation === '') {
            return null;
        }

        $query = CC_Experience::where('application_id', $parentId)
            ->where('org_name', $orgName)
            ->where('designation', $designation);

        $claimed = array_keys(array_filter($copiedSourceIds));
        if ($claimed !== []) {
            $query->whereNotIn('exp_id', $claimed);
        }

        $from = $this->calendarDateYmd($workRow['from_date'] ?? null);
        if ($from !== null) {
            $query->whereDate('from_date', $from);
        }

        $candidates = $query->orderBy('exp_id')->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        $to = $this->calendarDateYmd($workRow['to_date'] ?? null);
        if ($to !== null) {
            $byTo = $candidates->first(function ($row) use ($to) {
                return $this->calendarDateYmd($row->to_date) === $to;
            });
            if ($byTo) {
                return $byTo;
            }
        }

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        return null;
    }

    /**
     * Renewal submit: store a full education snapshot on the renewal application_id.
     * Copied parent rows keep the parent document path (no re-upload). Newly chosen files
     * are stored under FORM_S/RENEWAL/…. Parent cc_edu is not updated.
     */
    private function persistChildEducationSnapshot(
        Request $request,
        CC_CompetencyMeta $child,
        string $loginId,
        ?string $formName
    ): void {
        $snapshot = $this->childDocumentSnapshotService();
        $workflow = app(FormSApplicationWorkflowService::class);
        $parent = $workflow->masterApplication($child);
        $parentId = $snapshot->educationSourceApplicationId($parent);
        $childId = (string) $child->application_id;
        $renewalCreatedAt = $child->getRawOriginal('created_at');
        // Rows stay locked on two flows: the Form S renewal draft (draft_renewal_submit, renewal_draft_lock) and
        // a returned (QU) renewal of Form S / W / WH / P (markReturnedRenewalSave). The first renewal submit of
        // W / WH / P and every N / D / A application are not locked.
        $returnedRenewal = $this->isReturnedRenewalSave($request);
        $renewalDraftLock = (strtoupper(trim((string) $formName)) === 'S'
            && $request->attributes->get('renewal_draft_lock') === true)
            || $returnedRenewal;
        // This renewal's own rows before they are replaced: a posted edu_id still identifies an old (copied)
        // row, and a row the applicant added keeps its original created_at.
        $priorChildEdu = CC_Education::where('application_id', $childId)->orderBy('edu_id')->get()
            ->keyBy(fn ($row) => (string) $row->edu_id);

        CC_Education::where('application_id', $childId)->delete();

        $copiedSourceIds = [];

        foreach ($request->educational_level ?? [] as $key => $level) {
            $levelName = trim((string) ($level ?? ''));
            $institute = trim((string) ($request->institute_name[$key] ?? ''));
            $monthRaw = $request->month_of_passing[$key] ?? $request->month_passing[$key] ?? null;
            $year = $request->year_of_passing[$key] ?? null;
            $certificateNo = $request->certificate_no[$key] ?? null;
            $removed = isset($request->removed_document[$key]) && $request->removed_document[$key] == '1';

            $eduId = trim((string) ($request->edu_id[$key] ?? ''));
            $postedEdu = $eduId !== '' ? CC_Education::find($eduId) : null;
            $priorRow = $eduId !== '' ? $priorChildEdu->get($eduId) : null;
            // Returned renewal: the posted edu_id is this renewal's own (just deleted) row, so find its parent
            // from the saved row (level + institute), not from the posted (possibly changed) level.
            $parentEdu = $snapshot->resolveParentEducationFromPostedId(
                $postedEdu ?? ($returnedRenewal ? $priorRow : null),
                $parentId,
                $levelName
            );
            // Form S renewal draft: a carried-over row is read-only on the page, so its recorded text values win
            // over the post (a blank recorded value may still be filled in). Documents keep their own replace flow.
            // Carried over = the posted edu_id is the parent row itself, or a row (e.g. this draft's own, already
            // replaced above) with the parent row's level + institute. A row matched only by the posted
            // educational_level (no / unknown edu_id) is left as posted.
            // isOldRow (any renewal) decides the created_at kept on the copy; the parent values are only
            // forced on the locked flows ($renewalDraftLock).
            $isOldRow = false;
            if ($parentEdu && $eduId !== '') {
                $sourceRow = $postedEdu ?? $priorRow;
                $isOldRow = $sourceRow
                    && ((string) $sourceRow->edu_id === (string) $parentEdu->edu_id
                        || (strcasecmp(trim((string) $sourceRow->educational_level), trim((string) $parentEdu->educational_level)) === 0
                            && strcasecmp(trim((string) $sourceRow->institute_name), trim((string) $parentEdu->institute_name)) === 0));
            }
            $parentHasBlank = false;
            if ($returnedRenewal) {
                // The same old row posted twice is copied once only; the repeat is a NEW row.
                if ($isOldRow && isset($copiedSourceIds[(int) $parentEdu->edu_id])) {
                    $isOldRow = false;
                }
                // Form P: an old row whose parent has any blank of level / institute / month / year /
                // certificate no is fully editable on the page, so all posted values are kept (NEW row). Its
                // parent is still marked as handled so the bare parent copy is not restored next to it.
                if ($isOldRow && FormPSchema::isFormP($formName) && $this->parentEducationHasBlank($parentEdu)) {
                    $copiedSourceIds[(int) $parentEdu->edu_id] = true;
                    $isOldRow = false;
                    $parentHasBlank = true;
                }
                // A row that is not really old (blank / fake edu_id, or matched only by level) is a NEW row:
                // it must not claim the parent row (so the real old row is restored below) or borrow its values.
                if (! $isOldRow) {
                    $parentEdu = null;
                }
            }
            $carriedOver = $renewalDraftLock && $isOldRow;
            if ($carriedOver && $returnedRenewal && trim((string) ($parentEdu->educational_level ?? '')) !== '') {
                $levelName = trim((string) $parentEdu->educational_level);
            }
            if ($carriedOver) {
                // Only a non-blank parent value wins; a blank parent value (or month outside 1-12, year 0)
                // takes the posted value, so the applicant can fill it in.
                $institute = trim((string) ($parentEdu->institute_name ?? '')) !== ''
                    ? trim((string) $parentEdu->institute_name) : $institute;
                $parentMonth = (int) ltrim(trim((string) ($parentEdu->month_passing ?? '')), '0');
                $monthRaw = ($parentMonth >= 1 && $parentMonth <= 12) ? $parentEdu->month_passing : $monthRaw;
                $parentYear = trim((string) ($parentEdu->year_of_passing ?? ''));
                $year = ($parentYear !== '' && $parentYear !== '0') ? $parentEdu->year_of_passing : $year;
                $certificateNo = trim((string) ($parentEdu->certificate_no ?? '')) !== ''
                    ? $parentEdu->certificate_no : $certificateNo;
            }

            $monthVal = null;
            if ($monthRaw !== null && $monthRaw !== '') {
                $m = (int) ltrim((string) $monthRaw, '0');
                if ($m >= 1 && $m <= 12) {
                    $monthVal = $m;
                }
            }

            $hasAnyData = $levelName !== '' || $institute !== '' || $monthVal !== null
                || ($year !== null && $year !== '' && $year !== '0')
                || ($certificateNo !== null && $certificateNo !== '')
                || $parentEdu
                || $removed
                || $this->resolveEducationUploadFileFromRequest($request, $key);

            if (! $hasAnyData) {
                continue;
            }

            if ($levelName === '') {
                continue;
            }

            $docResolution = $this->resolveEducationDocumentForSave(
                $request,
                $key,
                $child,
                $formName,
                $parentEdu,
                $removed
            );
            $filePath = $docResolution['path'];
            $pendingEduFile = $docResolution['pending_file'];

            $uploadToStore = $filePath;
            if ($uploadToStore === null && $parentEdu && $parentEdu->upload_document && ! $removed) {
                $uploadToStore = $parentEdu->upload_document;
            }

            // created_at: an old row keeps the parent row's date, a row added in this renewal keeps its
            // original date, a brand-new row gets now() (Eloquent default).
            $keepCreatedAt = null;
            if ($isOldRow) {
                $keepCreatedAt = OldRowChecker::keepParentCreatedDate(
                    $parentEdu->getRawOriginal('created_at'),
                    $renewalCreatedAt
                );
            } elseif ($priorRow) {
                $keepCreatedAt = OldRowChecker::toDateText($priorRow->getRawOriginal('created_at'));
                // A blank-parent row saved earlier with the parent's (old) date now becomes new: now().
                if ($parentHasBlank && OldRowChecker::isOldRow($keepCreatedAt, $renewalCreatedAt)) {
                    $keepCreatedAt = null;
                }
            }

            $education = CC_Education::create(($keepCreatedAt !== null ? ['created_at' => $keepCreatedAt] : []) + [
                'login_id' => $loginId,
                'application_id' => $childId,
                'educational_level' => $levelName,
                'institute_name' => $institute !== '' ? $institute : $parentEdu?->institute_name,
                'month_passing' => $monthVal ?? $parentEdu?->month_passing ?? $monthRaw,
                'year_of_passing' => ($year !== null && $year !== '' && $year !== '0')
                    ? $year
                    : $parentEdu?->year_of_passing,
                'certificate_no' => ($certificateNo !== null && $certificateNo !== '')
                    ? $certificateNo
                    : $parentEdu?->certificate_no,
                'upload_document' => $uploadToStore,
                'status' => $parentEdu?->status,
            ]);

            if ($parentEdu) {
                $copiedSourceIds[(int) $parentEdu->edu_id] = true;
            }

            if ($pendingEduFile) {
                $approvedPath = $this->applyPendingFormSEducationUpload(
                    $request,
                    $key,
                    $child,
                    $education->fresh(),
                    $pendingEduFile
                );
                if ($approvedPath !== null && trim((string) $approvedPath) !== '') {
                    $education->update(['upload_document' => $approvedPath]);
                }
            }
        }

        // Returned renewal: an old row missing from the POST keeps this renewal's saved copy (parent text values,
        // its own replaced document) instead of the bare parent row copied below.
        if ($returnedRenewal) {
            $postedEduIds = array_flip(array_map(
                static fn ($v) => trim((string) $v),
                array_values((array) ($request->edu_id ?? []))
            ));
            // Old saved rows first; a saved row that is NEW by its date is only used when the dates cannot tell.
            $savedDatesUnclear = OldRowChecker::needParentMatch(
                $priorChildEdu->map(fn ($row) => $row->getRawOriginal('created_at'))->all(),
                $renewalCreatedAt
            );
            foreach ($this->savedRowsOldFirst($priorChildEdu, $renewalCreatedAt) as $savedId => $savedRow) {
                if (isset($postedEduIds[(string) $savedId])) {
                    continue;
                }
                if (! $savedDatesUnclear
                    && ! OldRowChecker::isOldRow($savedRow->getRawOriginal('created_at'), $renewalCreatedAt)
                ) {
                    continue;
                }
                $savedParent = $snapshot->resolveParentEducationFromPostedId(
                    $savedRow,
                    $parentId,
                    (string) ($savedRow->educational_level ?? '')
                );
                if (! $savedParent || isset($copiedSourceIds[(int) $savedParent->edu_id])
                    || strcasecmp(trim((string) $savedRow->educational_level), trim((string) $savedParent->educational_level)) !== 0
                    || strcasecmp(trim((string) $savedRow->institute_name), trim((string) $savedParent->institute_name)) !== 0
                ) {
                    continue;
                }
                $keepCreatedAt = OldRowChecker::keepParentCreatedDate(
                    $savedParent->getRawOriginal('created_at'),
                    $renewalCreatedAt
                );
                CC_Education::create(($keepCreatedAt !== null ? ['created_at' => $keepCreatedAt] : []) + [
                    'login_id' => $loginId,
                    'application_id' => $childId,
                    'educational_level' => $savedParent->educational_level,
                    'institute_name' => $savedParent->institute_name,
                    'month_passing' => $savedParent->month_passing,
                    'year_of_passing' => $savedParent->year_of_passing,
                    'certificate_no' => $savedParent->certificate_no,
                    'upload_document' => trim((string) ($savedRow->upload_document ?? '')) !== ''
                        ? $savedRow->upload_document
                        : $savedParent->upload_document,
                    'status' => $savedParent->status,
                ]);
                $copiedSourceIds[(int) $savedParent->edu_id] = true;
            }
        }

        $snapshot->copyParentEducationToChild($child, $loginId, $copiedSourceIds, true);
    }

    /**
     * Form W / WH / P — work experience is optional; if any field in a row is filled, require the full row including dates.
     */
    private function validateOptionalCompetencyWorkRows(Request $request, \Illuminate\Validation\Validator $validator): void
    {
        if (FormWSchema::isFormW($request->form_name ?? '')) {
            app(FormWExperienceRules::class)->validatePostedRows($request, $validator);

            return;
        }
        if (FormWHSchema::isFormWH($request->form_name ?? '')) {
            app(FormWExperienceRules::class)->validatePostedRows($request, $validator);

            return;
        }
        if (FormPSchema::isFormP($request->form_name ?? '')) {
            app(FormWExperienceRules::class)->validatePostedRows($request, $validator);

            return;
        }

        $levels = is_array($request->work_level ?? null) ? $request->work_level : [];
        $exps = is_array($request->experience ?? null) ? $request->experience : [];
        $designations = is_array($request->designation ?? null) ? $request->designation : [];
        $fromDates = is_array($request->work_date_from ?? null) ? $request->work_date_from : [];
        $toDates = is_array($request->work_date_to ?? null) ? $request->work_date_to : [];

        $sections = is_array($request->work_exp_section ?? null) ? $request->work_exp_section : [];
        $boardMemberGate = strtolower((string) ($request->input('current_work_board_member') ?? 'no'));

        $max = max(
            count($levels),
            count($exps),
            count($designations),
            count($fromDates),
            count($toDates),
            count($sections)
        );

        for ($i = 0; $i < $max; $i++) {
            $section = strtolower(trim((string) ($sections[$i] ?? '')));
            // 7b row exists in DOM even when board-member gate is "No".
            // Ignore that hidden "current" row entirely in this mode.
            if (($request->form_name ?? '') === 'S' && $boardMemberGate !== 'yes' && $section === 'current') {
                continue;
            }

            $wl = trim((string) ($levels[$i] ?? ''));
            $ex = trim((string) ($exps[$i] ?? ''));
            $des = trim((string) ($designations[$i] ?? ''));
            $from = trim((string) ($fromDates[$i] ?? ''));
            $to = trim((string) ($toDates[$i] ?? ''));
            $isFormSCurrent = (($request->form_name ?? '') === 'S' && $section === 'current');

            $any = ($wl !== '' || $ex !== '' || $des !== '' || $from !== '' || $to !== '');
            if (! $any) {
                continue;
            }

            if ($wl === '') {
                $validator->errors()->add("work_level.$i", 'Work level is required.');
            }
            if ($des === '') {
                $validator->errors()->add("designation.$i", 'Designation is required.');
            }
            if (! $isFormSCurrent) {
                if ($from === '') {
                    $validator->errors()->add("work_date_from.$i", 'From date is required.');
                }
                if ($to === '') {
                    $validator->errors()->add("work_date_to.$i", 'To date is required.');
                }
            }
            if ($ex === '') {
                $validator->errors()->add("experience.$i", 'Experience (in years) is required.');
            }

            if (! $isFormSCurrent && $from !== '' && $to !== '') {
                $fromC = $this->calendarDateStartOfDay($from);
                $toC = $this->calendarDateStartOfDay($to);
                if ($fromC !== null && $toC !== null) {
                    if ($toC->lt($fromC)) {
                        $validator->errors()->add("work_date_to.$i", 'To date must be greater than or equal to From date.');
                    } elseif (($request->form_name ?? '') !== 'S') {
                        // Form S uses combined inclusive total (validateFormSWorkExperienceMinimumYears).
                        $minimumToDate = $fromC->copy()->addYears(2);
                        if ($toC->lt($minimumToDate)) {
                            $validator->errors()->add("work_date_to.$i", 'Minimum 2 Years Experience needed');
                        }
                    }
                }
            }
        }
    }

     /**
     * Form S 7a — work experience: combined duration across ALL countable rows must be at least 2 calendar years (730 days).
     * Rows with Voltage Level "Up to 650V" are excluded from this total (New / Renewal / Digitization / Alteration).
     * (Per-row check was replaced with a combined-total check so that multiple short stints can add up.)
     *
     * "Till date" rows (work_to_till_date[$key] is "1") use today when To-date is blank.
     * Previous: work_to_till_date[$key] was Y-m-d (or legacy "1") and that date was used as To.
     */
    private function validateFormSWorkExperienceMinimumYears(Request $request, \Illuminate\Validation\Validator $validator): void
    {
        if (($request->form_name ?? '') !== 'S') {
            return;
        }

        $fromDates = $request->input('work_date_from', []);
        $toDates = $request->input('work_date_to', []);
        $tillFlags = $request->input('work_to_till_date', []);
        $sections = $request->input('work_exp_section', []);
        $voltages = $request->input('work_voltage_level', []);
        if (! is_array($fromDates)) {
            return;
        }
        if (! is_array($tillFlags)) {
            $tillFlags = [];
        }
        if (! is_array($sections)) {
            $sections = [];
        }
        if (! is_array($voltages)) {
            $voltages = [];
        }

        $totalDays = 0;
        $anyFilled = false;
        $anyCountable = false;
        $anyDatedExcluded650v = false;
        $firstFilledKey = null;
        $today = Carbon::now()->startOfDay();

        foreach (array_keys($fromDates) as $key) {
            if (strtolower(trim((string) ($sections[$key] ?? ''))) === 'current') {
                continue;
            }

            $fromRaw = trim((string) ($fromDates[$key] ?? ''));
            $toRaw = trim((string) ($toDates[$key] ?? ''));
            $tillRaw = $tillFlags[$key] ?? '0';
            $isTill = FormSWorkTillDate::isChecked($tillRaw);

            $isUpTo650v = strtolower(trim((string) ($voltages[$key] ?? ''))) === 'up_to_650v';


            if ($fromRaw === '') {
                continue;
            }
            if ($toRaw === '' && ! $isTill) {
                continue;
            }

            $from = $this->calendarDateStartOfDay($fromRaw);
            $toEff = $toRaw !== ''
                ? $toRaw
                : (FormSWorkTillDate::toDateString($tillRaw, $today->toDateString()) ?? $today->toDateString());
            $to = $this->calendarDateStartOfDay($toEff);
            if ($from === null || $to === null) {
                continue;
            }

            // Skip invalid date ordering — caller / other rules report the row-level error.
            if ($to->lt($from)) {
                continue;
            }

            // Up to 650V does not count toward the combined experience total.
            if ($isUpTo650v) {
                $anyDatedExcluded650v = true;
                if ($firstFilledKey === null) {
                    $firstFilledKey = $key;
                }
                continue;
            }

            $anyCountable = true;






            // Inclusive of From and To (+1 day), matching front-end duration.
            $totalDays += $from->diffInDays($to) + 1;
            if ($firstFilledKey === null) {
                $firstFilledKey = $key;
            }
        }

         // 2 calendar years ≈ 730 inclusive days. Fail when only Up to 650V exists (0 countable days).
         $needsTwoYears = $anyCountable || $anyDatedExcluded650v;
         if ($needsTwoYears && $totalDays < 730) {
             $message = (! $anyCountable && $anyDatedExcluded650v)
                 ? 'Experience with Voltage Level "Up to 650V" is not counted. Add experience above 650V totaling at least 2 years.'
                 : 'Minimum 2 Years Experience needed across all entries (Voltage up to 650V is not counted).';
             $validator->errors()->add(
                 'work_date_to.'.($firstFilledKey ?? 0),
                 $message
             );
         }
    }

    /**
     * Form S §7a — consecutive experience periods must not overlap.
     * Each subsequent From date must be strictly after the previous row's To date.
     */
    private function validateFormSWorkExperienceDateSequence(Request $request, \Illuminate\Validation\Validator $validator): void
    {
        if (($request->form_name ?? '') !== 'S') {
            return;
        }

        $fromDates = $request->input('work_date_from', []);
        $toDates = $request->input('work_date_to', []);
        $tillFlags = $request->input('work_to_till_date', []);
        $sections = $request->input('work_exp_section', []);
        if (! is_array($fromDates)) {
            return;
        }
        if (! is_array($toDates)) {
            $toDates = [];
        }
        if (! is_array($tillFlags)) {
            $tillFlags = [];
        }
        if (! is_array($sections)) {
            $sections = [];
        }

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

            $from = $this->calendarDateStartOfDay($fromRaw);
            $toEff = $toRaw !== ''
                ? $toRaw
                : (FormSWorkTillDate::toDateString($tillRaw, $today->toDateString()) ?? $today->toDateString());
            $to = $this->calendarDateStartOfDay($toEff);
            if ($from === null || $to === null) {
                continue;
            }

            if ($to->lt($from)) {
                continue;
            }

            $periods[] = [
                'key' => $key,
                'from' => $from,
                'to' => $to,
            ];
        }

        for ($i = 1, $n = count($periods); $i < $n; $i++) {
            $prev = $periods[$i - 1];
            $curr = $periods[$i];
            if ($curr['from']->lte($prev['to'])) {
                $validator->errors()->add(
                    'work_date_from.'.$curr['key'],
                    'From date must be after the previous row\'s To date ('.$prev['to']->format('d-M-Y').'). Experience periods must not overlap.'
                );
            }
        }
    }

    /**
     * Form P institute training From/To dates.
     * Submit: every started row needs both dates, and To must be on/after From.
     * Draft: dates stay optional; if either date is given, both must be valid and ordered.
     */
    private function validateFormPInstituteDates(Request $request, \Illuminate\Validation\Validator $validator, bool $requireComplete): void
    {
        if (! FormPSchema::isFormP($request->form_name ?? '')) {
            return;
        }

        $names = (array) $request->input('institute_name_address', []);
        $fromDates = (array) $request->input('from_date', []);
        $toDates = (array) $request->input('to_date', []);

        $completeRows = 0;
        foreach ($names as $key => $name) {
            $name = trim((string) ($name ?? ''));
            $fromYmd = calendar_date_ymd($fromDates[$key] ?? null);
            $toYmd = calendar_date_ymd($toDates[$key] ?? null);
            $rowStarted = $name !== '' || $fromYmd !== '' || $toYmd !== '';
            if (! $rowStarted) {
                continue;
            }

            $mustHaveDates = $requireComplete || $fromYmd !== '' || $toYmd !== '';
            if (! $mustHaveDates) {
                continue;
            }

            if ($fromYmd === '') {
                $validator->errors()->add('from_date.'.$key, 'From date is required.');
            }
            if ($toYmd === '') {
                $validator->errors()->add('to_date.'.$key, 'To date is required.');
            }
            if ($fromYmd === '' || $toYmd === '') {
                continue;
            }

            $from = $this->calendarDateStartOfDay($fromYmd);
            $to = $this->calendarDateStartOfDay($toYmd);
            if ($from === null) {
                $validator->errors()->add('from_date.'.$key, 'From date is required.');
                continue;
            }
            if ($to === null) {
                $validator->errors()->add('to_date.'.$key, 'To date is required.');
                continue;
            }
            if ($to->lt($from)) {
                $validator->errors()->add(
                    'to_date.'.$key,
                    'To date must be greater than or equal to From date.'
                );
                continue;
            }

            $completeRows++;
        }

        if ($requireComplete && $completeRows === 0) {
            $validator->errors()->add(
                'institute_name_address.0',
                'Please add at least one institute entry with From Date and To Date.'
            );
        }
    }

    private function assertFormPInstituteDates(Request $request, bool $requireComplete): void
    {
        $validator = Validator::make($request->all(), []);
        $this->validateFormPInstituteDates($request, $validator, $requireComplete);
        $this->validateFormPWorkExperienceDates($request, $validator, $requireComplete);
        $this->validateFormPChronology($request, $validator);
        if ($validator->fails()) {
            throw \Illuminate\Validation\ValidationException::withMessages($validator->errors()->toArray());
        }
    }

    /**
     * Form P power-station dates — same From/To rules as Form S experience.
     */
    private function validateFormPWorkExperienceDates(Request $request, \Illuminate\Validation\Validator $validator, bool $requireComplete): void
    {
        if (! FormPSchema::isFormP($request->form_name ?? '')) {
            return;
        }

        $levels = is_array($request->work_level ?? null) ? $request->work_level : [];
        $exps = is_array($request->experience ?? null) ? $request->experience : [];
        $designations = is_array($request->designation ?? null) ? $request->designation : [];
        $fromDates = is_array($request->work_date_from ?? null) ? $request->work_date_from : [];
        $toDates = is_array($request->work_date_to ?? null) ? $request->work_date_to : [];

        $tillFlags = is_array($request->work_to_till_date ?? null) ? $request->work_to_till_date : [];
        $isRenewal = strtoupper((string) ($request->appl_type ?? '')) === 'R';

        $max = max(count($levels), count($exps), count($designations), count($fromDates), count($toDates));
        for ($i = 0; $i < $max; $i++) {
            $wl = trim((string) ($levels[$i] ?? ''));
            $ex = trim((string) ($exps[$i] ?? ''));
            $des = trim((string) ($designations[$i] ?? ''));
            $fromYmd = calendar_date_ymd($fromDates[$i] ?? null);
            $isTill = FormSWorkTillDate::isChecked($tillFlags[$i] ?? '0');
            // "Till date (currently working)": To date is today, never typed.
            $toYmd = $isTill ? $this->today : calendar_date_ymd($toDates[$i] ?? null);
            $rowStarted = $wl !== '' || $ex !== '' || $des !== '' || $fromYmd !== '' || $toYmd !== '';
            if (! $rowStarted) {
                continue;
            }

            // Submit only: Appointment/Experience letter always; Relieving letter unless Till date.
            // Renewal rows carried over from the parent (work_id set) predate these documents, so skip them.
            $isCarriedRenewalRow = $isRenewal && trim((string) ($request->work_id[$i] ?? '')) !== '';
            if ($requireComplete && ! $isCarriedRenewalRow) {
                $this->validateFormPWorkRowDocuments($request, $validator, $i, $isTill);
            }

            $mustHaveDates = $requireComplete || $fromYmd !== '' || $toYmd !== '';
            if (! $mustHaveDates) {
                continue;
            }

            if ($fromYmd === '') {
                $validator->errors()->add('work_date_from.'.$i, 'From date is required.');
            }
            if ($toYmd === '') {
                $validator->errors()->add('work_date_to.'.$i, 'To date is required.');
            }
            if ($fromYmd === '' || $toYmd === '') {
                continue;
            }

            $from = $this->calendarDateStartOfDay($fromYmd);
            $to = $this->calendarDateStartOfDay($toYmd);
            if ($from === null || $to === null) {
                continue;
            }
            if ($to->lt($from)) {
                $validator->errors()->add(
                    'work_date_to.'.$i,
                    'To date must be greater than or equal to From date.'
                );
            }
        }
    }

    /**
     * Form P power-station row documents: Appointment / Experience letter is required; the
     * Relieving / Self-Relieving letter is required unless the row is "Till date".
     * A document counts when a valid file is posted, or an existing one is kept (not removed).
     */
    private function validateFormPWorkRowDocuments(Request $request, \Illuminate\Validation\Validator $validator, int $i, bool $isTill): void
    {
        $hasDoc = function (string $fileField, string $existingField, string $removedField) use ($request, $i): bool {
            $file = $this->requestWorkRowFile($request, $fileField, $i);
            if ($file && $file->isValid()) {
                return true;
            }
            $existing = $request->input($existingField, []);
            $removed = $request->input($removedField, []);
            $kept = is_array($existing) ? trim((string) ($existing[$i] ?? '')) : '';
            $isRemoved = is_array($removed) && (string) ($removed[$i] ?? '0') === '1';

            return $kept !== '' && ! $isRemoved;
        };

        if (! $hasDoc('work_document', 'existing_work_document', 'removed_document_work')) {
            $validator->errors()->add('work_document.'.$i, 'Appointment / Experience letter is required.');
        }
        if (! $isTill && ! $hasDoc('work_relieving_letter', 'existing_work_relieving_document', 'removed_document_work_relieving')) {
            $validator->errors()->add('work_relieving_letter.'.$i, 'Relieving letter / Self-relieving letter is required.');
        }
    }

    /**
     * Form P: Date of Birth / year of passing / training / power-station chronology
     * (see App\Services\Competency\FormPChronology). Runs on every save path, drafts included.
     */
    private function validateFormPChronology(Request $request, \Illuminate\Validation\Validator $validator): void
    {
        if (! FormPSchema::isFormP($request->form_name ?? '')) {
            return;
        }

        foreach (FormPChronology::errorsForInput($request->all()) as $field => $message) {
            $validator->errors()->add($field, $message);
        }
    }

    private function decryptPanForDisplay($applicationDetails): void
    {
        if (!$applicationDetails || !isset($applicationDetails->pancard) || $applicationDetails->pancard === null || $applicationDetails->pancard === '') {
            return;
        }

        try {
            $applicationDetails->pancard = Crypt::decryptString((string) $applicationDetails->pancard);
        } catch (\Throwable $e) {
            // Keep legacy/plain values as-is when not encrypted.
        }
    }

    /**
     * Merge locked parts of the competency payload from DB before draft_update (partial returned-application submit).
     *
     * @param  list<string>  $editableSections  Keys from ReturnedApplicationEditScope (never SECTION_FULL here)
     */
    private function mergeReturnedCompetencyRequestFromDb(Request $request, string $applicationId, array $editableSections): void
    {
        if (ReturnedApplicationEditScope::isFullUnlock($editableSections)) {
            return;
        }

        $existingForm = CC_Forms_Meta::findByApplicationId($applicationId);
        if (! $existingForm) {
            return;
        }

        $editable = array_flip($editableSections);
        $formName = strtoupper((string) ($request->input('form_name') ?: $existingForm->form_name));
        $snapshot = $this->childDocumentSnapshotService();
        $eduAppId = $snapshot->preferredEducationApplicationId($existingForm);
        $expAppId = $snapshot->preferredExperienceApplicationId($existingForm);
        $proofAppId = $snapshot->preferredIdentityProofApplicationId($existingForm);
        $proofCrypt = app(SensitiveProofCryptService::class);

        $panPlain = $proofCrypt->decryptProofNumber(
            CC_Proof_doc::where('application_id', $proofAppId)
                ->where('proof_name', FormSProofDocumentService::PROOF_PAN)
                ->value('proof_no')
        );

        $fmtDate = static function ($v): ?string {
            return CalendarDate::ymd($v);
        };

        if (! isset($editable[ReturnedApplicationEditScope::SECTION_APPLICANT])) {
            $request->merge([
                'applicant_name' => $existingForm->applicant_name,
                'fathers_name' => $existingForm->fathers_name,
                'applicant_email' => $existingForm->applicant_email,
                'applicants_address' => $existingForm->applicant_address,
                'd_o_b' => $fmtDate($existingForm->d_o_b) ?? '',
                'age' => $existingForm->age,
                'previously_number' => $existingForm->previous_scc_no,
                'previously_valid_to' => $fmtDate($existingForm->scc_to_date ?? null),
                'previously_issue_date' => $fmtDate($existingForm->first_issue_date),
                'previously_valid_from' => $fmtDate($existingForm->scc_from_date ?? null),
                'competency_certificate_no' => $existingForm->wcc_no,
                'certificate_valid_to' => $fmtDate($existingForm->wcc_to ?? null),
                'certificate_issue_date' => $fmtDate($existingForm->wcc_issue_date),
                'certificate_valid_from' => $fmtDate($existingForm->wcc_from ?? null),
                // Locked section: the saved Q8/Q9 numbers are kept as they are (no Yes/No flag means
                // competencyCertificateFieldsForSave keeps them and FormSCertificateNumberRules skips them),
                // and the saved address parts are not touched.
                'previous_license' => null,
                'previous_certificate' => null,
            ] + array_fill_keys(ApplicantAddressParts::FIELDS, null));
        }

        if (! isset($editable[ReturnedApplicationEditScope::SECTION_PAN_DOC])) {
            $request->merge([
                'pancard' => $panPlain !== null && $panPlain !== '' ? strtoupper(preg_replace('/\s+/', '', (string) $panPlain)) : null,
            ]);
        }

        if (! isset($editable[ReturnedApplicationEditScope::SECTION_EDUCATION])) {
            $request->files->remove('education_document');
            ReturnedApplicationPayloadMerge::mergeEducationArraysIntoRequest($request, $eduAppId);
        }

        if (! isset($editable[ReturnedApplicationEditScope::SECTION_EXPERIENCE])) {
            $request->files->remove('work_document');
            ReturnedApplicationPayloadMerge::mergeExperienceArraysIntoRequest($request, $expAppId, $formName);
        }

        if (! isset($editable[ReturnedApplicationEditScope::SECTION_PHOTO])) {
            $request->files->remove('upload_photo');
        }
        if (! isset($editable[ReturnedApplicationEditScope::SECTION_SIGNATURE])) {
            $request->files->remove('upload_sign');
        }
        if (! isset($editable[ReturnedApplicationEditScope::SECTION_PAN_DOC])) {
            $request->files->remove('pancard_doc');
        }
    }

    private function competencyCertificateService(): CompetencyCertificateService
    {
        return app(CompetencyCertificateService::class);
    }

    private function loadIssuedCertificateForView(string $applicationId, ?string $formName = null): ?object
    {
        $cert = $this->competencyCertificateService()->asLicenseDetails($applicationId, $formName);
        if ($cert) {
            return $cert;
        }

        $meta = CC_Forms_Meta::findByApplicationId($applicationId, $formName);
        if ($meta) {
            try {
                $masterId = (string) app(FormSApplicationWorkflowService::class)
                    ->masterApplication($meta)
                    ->application_id;
                if ($masterId !== '' && $masterId !== $applicationId) {
                    $cert = $this->competencyCertificateService()->asLicenseDetails($masterId, $formName);
                    if ($cert) {
                        return $cert;
                    }
                }
            } catch (\Throwable $e) {
                // fall through
            }

            $parentId = trim((string) ($meta->old_application ?? ''));
            if ($parentId !== '' && $parentId !== $applicationId) {
                $cert = $this->competencyCertificateService()->asLicenseDetails($parentId, $formName);
                if ($cert) {
                    return $cert;
                }
            }
        }

        return DB::table('cl_forma_lic')
            ->where('application_id', $applicationId)
            ->select('*')
            ->first();
    }

    /**
     * Issued competency Certificate No for renewal fee calc / meta.certificate_no.
     * Not education certificate_no[].
     */
    private function resolveIssuedCertificateNoForRenewal(
        ?Request $request = null,
        ?CC_CompetencyMeta $form = null,
        ?string $parentApplicationId = null,
        ?string $formName = null
    ): ?string {
        $normalize = static function ($value): ?string {
            $t = trim((string) ($value ?? ''));
            if ($t === '' || $t === '0') {
                return null;
            }

            return $t;
        };

        $candidates = [
            $request?->input('license_number'),
            $request?->input('previously_number'),
            $form?->certificate_no,
            $form?->wcc_no,
            $form?->previous_scc_no,
        ];
        foreach ($candidates as $candidate) {
            $issued = $normalize($candidate);
            if ($issued !== null) {
                return $issued;
            }
        }

        $lookupIds = [];
        $parentId = trim((string) ($parentApplicationId
            ?? $form?->old_application
            ?? $request?->input('old_application')
            ?? ''));
        if ($parentId !== '') {
            $lookupIds[] = $parentId;
        }
        if ($form) {
            try {
                $masterId = (string) app(FormSApplicationWorkflowService::class)
                    ->masterApplication($form)
                    ->application_id;
                if ($masterId !== '') {
                    $lookupIds[] = $masterId;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $resolvedFormName = $formName ?? $form?->form_name ?? $request?->input('form_name');
        foreach (array_unique($lookupIds) as $lookupId) {
            $parent = CC_Forms_Meta::findByApplicationId($lookupId, $resolvedFormName);
            if ($parent) {
                foreach ([$parent->certificate_no, $parent->wcc_no, $parent->previous_scc_no] as $candidate) {
                    $issued = $normalize($candidate);
                    if ($issued !== null) {
                        return $issued;
                    }
                }
            }

            $cert = $this->competencyCertificateService()->asLicenseDetails($lookupId, $resolvedFormName);
            if ($cert) {
                $issued = $normalize($cert->license_number ?? $cert->certificate_no ?? null);
                if ($issued !== null) {
                    return $issued;
                }
            }
        }

        return null;
    }

    /**
     * Populate issued Certificate No for renewal fee AJAX when cert row has no number yet.
     */
    private function enrichLicenseDetailsForRenewal($appl_id, $application_details, $license_details)
    {
        if (!$application_details) {
            return $license_details;
        }
        $issued = $license_details ? trim((string) ($license_details->license_number ?? $license_details->certificate_no ?? '')) : '';
        if ($issued === '' || $issued === '0') {
            $issued = trim((string) ($application_details->license_number
                ?? $application_details->certificate_no
                ?? $application_details->wcc_no
                ?? $application_details->previous_scc_no
                ?? ''));
        }
        if ($issued === '' || $issued === '0') {
            $compRow = CC_Forms_Meta::findByApplicationId($appl_id);
            $issued = (string) ($this->resolveIssuedCertificateNoForRenewal(
                null,
                $compRow,
                trim((string) ($application_details->old_application ?? $compRow?->old_application ?? '')),
                $application_details->form_name ?? null
            ) ?? '');
        }
        if ($issued === '' || $issued === '0') {
            return $license_details;
        }
        if (!$license_details) {
            return (object) [
                'license_number' => $issued,
                'certificate_no' => $issued,
                'cert' => $issued,
            ];
        }
        if (trim((string) ($license_details->license_number ?? '')) === '') {
            $license_details->license_number = $issued;
        }
        if (trim((string) ($license_details->certificate_no ?? '')) === '') {
            $license_details->certificate_no = $issued;
        }

        return $license_details;
    }

    /** Dashboard/edit views expect draft|payment labels (not raw N/Y). */
    private function normalizeCcPaymentStatusForEdit(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'n', 'draft', '' => 'draft',
            'b' => 'payment',
            'y', 'payment', 'paid', 'success' => 'payment',
            default => $normalized !== '' ? $normalized : 'draft',
        };
    }

    /**
     * Form save/submit must not mark N/R as paid. Paid status is set only after
     * PayU/cc_payments success (or on fee-exempt D/A finalize).
     * Form S board-member New/Renewal submit stores B and does not write cc_payments.
     */
    private function resolveCompetencyPaymentStatusOnSave(
        string $action,
        ?string $applType,
        ?string $existingPaymentStatus = null,
        ?Request $request = null
    ): string {
        $existing = strtoupper(trim((string) $existingPaymentStatus));

        if (in_array($existing, ['Y', 'B'], true)) {
            return $existing;
        }

        if (strtolower(trim($action)) === 'draft') {
            return 'N';
        }

        $type = strtoupper(trim((string) $applType));
        if (in_array($type, ['D', 'A'], true)) {
            return 'Y';
        }

        if ($request && $this->isFormSBoardMemberFeeExempt($request)) {
            return 'B';
        }

        return 'N';
    }

    /**
     * Form P stays a draft (D) until its payment succeeds: an unpaid save never submits it
     * (FormPPaymentStatusRules::statusOnUnpaidSave). Other forms, and paid / fee-exempt Form P saves,
     * keep $defaultStatus.
     */
    private function formPAppStatusOnSave(
        ?string $formName,
        ?string $existingAppStatus,
        ?string $paymentStatus,
        string $defaultStatus
    ): string {
        if (! FormPSchema::isFormP($formName) || FormPPaymentStatusRules::isPaid($paymentStatus)) {
            return $defaultStatus;
        }

        return FormPPaymentStatusRules::statusOnUnpaidSave($existingAppStatus, $paymentStatus);
    }

    /** Map cc_form_s_meta columns to legacy edit_application field names. */
    private function normalizeCcMetaRowForEdit(object $row): object
    {
        $row->license_name = $row->license_name ?? $row->certificate_name ?? null;
        $row->status = $row->status ?? $row->app_status ?? null;
        $row->applicants_address = $row->applicants_address ?? $row->applicant_address ?? null;
        // Saved structured address (address_line1 ... pincode columns) for the edit views; null for rows saved
        // before the parts were stored (the partial then parses the composed applicants_address).
        $savedParts = ApplicantAddressParts::payload((array) $row);
        $row->address_parts = $savedParts !== []
            ? ['line1' => (string) ($savedParts['address_line1'] ?? ''), 'line2' => (string) ($savedParts['address_line2'] ?? ''),
                'city' => (string) ($savedParts['city'] ?? ''), 'state' => (string) ($savedParts['state'] ?? ''),
                'district' => (string) ($savedParts['district'] ?? ''), 'pincode' => (string) ($savedParts['pincode'] ?? '')]
            : null;
        $row->previous_scc_no = $row->previous_scc_no ?? null;
        $row->first_issue_date = $row->first_issue_date ?? null;
        $row->scc_from_date = $row->scc_from_date ?? null;
        $row->scc_to_date = $row->scc_to_date ?? null;
        
        
        $row->certificate_no = $row->wcc_no ?? null;
        $row->certificate_valid_to = $row->wcc_to ?? null;
        $row->certificate_issue_date = $row->wcc_issue_date ?? null;
        $row->certificate_valid_from = $row->wcc_from ?? null;
        
        $row->payment_status = $this->normalizeCcPaymentStatusForEdit($row->payment_status ?? null);
        $row->id = $row->id ?? $row->app_id ?? null;
        $row->form_id = $row->form_id ?? null;
        $row->license_verify = isset($row->license_verify)
            ? (int) $row->license_verify
            : (! empty($row->previous_scc_no) ? 1 : 0);
        $row->cert_verify = isset($row->cert_verify)
            ? (int) $row->cert_verify
            : (! empty($row->certificate_no) ? 1 : 0);

        foreach ([
            'd_o_b',
            'first_issue_date',
            'scc_from_date',
            'scc_to_date',
            'wcc_issue_date',
            'wcc_from',
            'wcc_to',
            'previously_issue_date',
            'previously_valid_from',
            'previously_valid_to',
            'previously_date',
            'certificate_valid_to',
            'certificate_issue_date',
            'certificate_valid_from',
            'certificate_date',
        ] as $dateKey) {
            if (! isset($row->{$dateKey}) || $row->{$dateKey} === null || $row->{$dateKey} === '') {
                continue;
            }
            $ymd = $this->calendarDateYmd($row->{$dateKey});
            if ($ymd !== null) {
                $row->{$dateKey} = $ymd;
            }
        }

        return $row;
    }

    private function enrichCcMetaProofFieldsForEdit(object $applicationDetails, string $masterApplicationId): object
    {
        $proofService = app(FormSProofDocumentService::class);
        $startId = trim((string) ($applicationDetails->application_id ?? $masterApplicationId));

        $panNo = $proofService->loadIdentityProofNumberForView($startId, FormSProofDocumentService::PROOF_PAN);
        $panDoc = $proofService->loadIdentityDocumentPathForView($startId, FormSProofDocumentService::PROOF_PAN);

        if ($panNo) {
            $applicationDetails->pancard = $panNo;
        }
        if ($panDoc) {
            $applicationDetails->pan_doc = $panDoc;
            $applicationDetails->pancard_doc = $panDoc;
        }

        return $applicationDetails;
    }

    /**
     * Load Form S / W / WH / P draft edit data from CC tables
     * (per-form cc_form_*_meta + shared cc_edu, cc_exp, cc_proof_doc).
     *
     * @return array{application_details: object, edu_details: \Illuminate\Support\Collection, exp_details: \Illuminate\Support\Collection, master_application_id: string}|null
     */
    private function loadCompetencyEditBundle(string $applicationId): ?array
    {
        $ccMeta = CC_Forms_Meta::findByApplicationId($applicationId);
        if (! $ccMeta || ! in_array($ccMeta->form_name, ['S', 'W', 'WH', 'P'], true)) {
            return null;
        }

        $masterMeta = app(FormSApplicationWorkflowService::class)->masterApplication($ccMeta);
        $masterApplicationId = (string) $masterMeta->application_id;
        $snapshot = $this->childDocumentSnapshotService();
        $eduOwnerId = $snapshot->preferredEducationApplicationId($ccMeta);
        $expOwnerId = $snapshot->preferredExperienceApplicationId($ccMeta);
        $proofOwnerId = $snapshot->preferredIdentityProofApplicationId($ccMeta);

        $applicationDetails = $this->normalizeCcMetaRowForEdit((object) $ccMeta->toArray());
        $applicationDetails = $this->enrichCcMetaProofFieldsForEdit($applicationDetails, $proofOwnerId);

        $eduModels = CC_Education::where('application_id', $eduOwnerId)
            ->orderByDesc('year_of_passing')
            ->get();
        $expModels = CC_Experience::where('application_id', $expOwnerId)
            ->orderBy('exp_id')
            ->get();
        // Every row gets is_old_row (true = copied from the previous certificate; renewal only) before the
        // rows are turned into plain objects (the flag is copied by toArray()).
        app(OldRowFlags::class)->markOldRows($ccMeta, $eduModels, $expModels);

        $eduDetails = $eduModels
            ->map(function (CC_Education $edu) {
                $row = (object) $edu->toArray();
                $row->id = $edu->edu_id;

                return $row;
            });

        $expDetails = $expModels
            ->map(function (CC_Experience $exp) {
                $row = (object) $exp->toArray();
                $row->id = $exp->exp_id;
                $row->releive_document = $exp->relieve_document ?? $exp->releive_document ?? null;
                $row->from_date = $this->calendarDateYmd($exp->from_date);
                $row->to_date = $this->calendarDateYmd($exp->to_date);
                $row->board_meeting_date = $this->calendarDateYmd($exp->board_meeting_date);

                return $row;
            });

        return [
            'application_details' => $applicationDetails,
            'edu_details' => $eduDetails,
            'exp_details' => $expDetails,
            'master_application_id' => $masterApplicationId,
            'proof_application_id' => $proofOwnerId,
        ];
    }

    private function assertApplicantOwnsApplication(object $applicationDetails): ?\Illuminate\Http\RedirectResponse
    {
        $loginId = Auth::user()->login_id ?? session('login_id');
        if (! $loginId || (string) ($applicationDetails->login_id ?? '') !== (string) $loginId) {
            return redirect()->route('dashboard')->with('error', 'You can only edit your own application.');
        }

        return null;
    }


    public function editApplication($appl_id)
    {
        if (!Auth::check()) {
            return redirect()->route('logout');
        }

        if (!$appl_id) {
            return redirect()->route('dashboard')->with('error', 'Application ID is required.');
        }

        $proofApplicationId = $appl_id;
        $ccBundle = $this->loadCompetencyEditBundle($appl_id);
        $get_contractor_details = app(FormSDigitizationController::class)->getContractorDetails(Auth::user()->login_id, null, $appl_id);

        if ($ccBundle) {
            $application_details = $ccBundle['application_details'];
            $edu_details = $ccBundle['edu_details'];
            $exp_details = $ccBundle['exp_details'];
            $proofApplicationId = $ccBundle['proof_application_id'] ?? $ccBundle['master_application_id'];
        }

        if ($redirect = $this->assertApplicantOwnsApplication($application_details)) {
            return $redirect;
        }

        $this->decryptPanForDisplay($application_details);

        $form_details = MstLicence::where('status', 1)
            ->select('*')
            ->get()
            ->toArray();

        $current_form = collect($form_details)->firstWhere('form_code', $application_details->form_name);

        $licence_name = DB::table('mst_licences')->where('form_code', $application_details->form_name)->first();

        if (!$current_form) {
            abort(504, 'Form Not Found..');
        }

        $fees_details = $this->getApplicableFee($current_form['id']);

        if (!$fees_details) {
            abort(505, 'The requested form details could not be found.');
        }

        $license_details = $this->loadIssuedCertificateForView(
            $appl_id,
            $application_details->form_name ?? null
        );
        $license_details = $this->enrichLicenseDetailsForRenewal($appl_id, $application_details, $license_details);

        // Form S renewal draft: PARENT application's Q8/Q9 values (normalised like RegisterController renew-form)
        // so the view can lock the fields carried over from the parent. Null for every other case.
        $renew_parent_details = null;
        $parentApplId = trim((string) ($application_details->old_application ?? ''));
        $parentLoginId = (string) (Auth::user()->login_id ?? session('login_id') ?? '');
        if (strtoupper(trim((string) ($application_details->appl_type ?? ''))) === 'R'
            && strtoupper(trim((string) ($application_details->form_name ?? ''))) === 'S'
            && $parentApplId !== ''
            && $parentApplId !== (string) $appl_id
            && app(ApplicationOwnerResolver::class)->isOwnedBy($parentApplId, $parentLoginId)
        ) {
            $parentMeta = CC_Forms_Meta::findByApplicationId($parentApplId, 'S');
            if ($parentMeta) {
                $renew_parent_details = (object) $parentMeta->toArray();
            }
        }

        $applicant_photo = $this->loadApplicantPhotoForView($proofApplicationId);

        $proof_doc = $this->loadApplicantSignForView($proofApplicationId);

        $applicationid = $appl_id;

        $queries = DB::table('tnelb_query_applicable')
            ->where('application_id', $appl_id)
            ->where('query_status', 'P')
            ->orderByDesc('id')
            ->get();

        $cc_digitization_temp_id = null;
        if (($application_details->appl_type ?? '') === 'D') {
            $cc_digitization_temp_id = app(CcDigitizationLinkService::class)->resolveTempAppId(
                null,
                (string) $application_details->login_id,
                $appl_id,
                $application_details->form_name ?? null
            );
        }

        if (FormWSchema::isFormW($application_details->form_name ?? '')) {
            $get_contractor_details = app(FormWController::class)->getContractorDetails(
                Auth::user()->login_id,
                $cc_digitization_temp_id,
                $appl_id
            );
        }
        if (FormWHSchema::isFormWH($application_details->form_name ?? '')) {
            $get_contractor_details = app(FormWHController::class)->getContractorDetails(
                Auth::user()->login_id,
                $cc_digitization_temp_id,
                $appl_id
            );
        }

        return view('user_login.edit_application', compact(
            'applicationid',
            'application_details',
            'edu_details',
            'exp_details',
            'license_details',
            'applicant_photo',
            'proof_doc',
            'fees_details',
            'form_details',
            'licence_name',
            'queries',
            'cc_digitization_temp_id',
            'get_contractor_details',
            'renew_parent_details'
        ));

    }

    public function edit_application($application_id)
    {
        return $this->editApplication($application_id);
    }

    /**
     * Dashboard Application ID click: HTML preview of the full application (no payment).
     */
    public function previewApplication(string $application_id)
    {
        
        if (! Auth::check()) {
            if (request()->ajax()) {
                return response()->json(['message' => 'Please sign in to view this application.'], 401);
            }

            return redirect()->route('logout');
        }

        $application_id = trim($application_id);
        if ($application_id === '') {
            if (request()->ajax()) {
                return response()->json(['message' => 'Application ID is required.'], 422);
            }

            return redirect()->route('dashboard')->with('error', 'Application ID is required.');
        }

        $proofApplicationId = $application_id;
        $edu_details = collect();
        $exp_details = collect();
        $application_details = null;
        $institutes = collect();

        $ccBundle = $this->loadCompetencyEditBundle($application_id);
        if ($ccBundle) {
            $application_details = $ccBundle['application_details'];
            $edu_details = $ccBundle['edu_details'];
            $exp_details = $ccBundle['exp_details'];
            $proofApplicationId = $ccBundle['proof_application_id'] ?? $ccBundle['master_application_id'];
        } else {
            $formP = TnelbFormP::where('application_id', $application_id)->first();
            if ($formP) {
                $application_details = $formP;
                $edu_details = CC_Education::where('application_id', $application_id)
                    ->orderByDesc('year_of_passing')
                    ->get();

                $exp_details = CC_Experience::where('application_id', $application_id)
                    ->orderBy('exp_id')
                    ->get();

            }
        }

        if (! $application_details) {
            if (request()->ajax()) {
                return response()->json(['message' => 'Application not found.'], 404);
            }

            return redirect()->route('dashboard')->with('error', 'Application not found.');
        }

        $loginId = Auth::user()->login_id ?? session('login_id');
        if (! $loginId || (string) ($application_details->login_id ?? '') !== (string) $loginId) {
            if (request()->ajax()) {
                return response()->json(['message' => 'You can only view your own application.'], 403);
            }

            return redirect()->route('dashboard')->with('error', 'You can only view your own application.');
        }

        $this->decryptPanForDisplay($application_details);

        $formCode = strtoupper((string) ($application_details->form_name ?? ''));
        if ($formCode === 'P') {
            $legacyP = $application_details instanceof TnelbFormP
                ? $application_details
                : TnelbFormP::where('application_id', $application_id)->first();
            if ($legacyP) {
                $application_details->employer_detail = $application_details->employer_detail ?? $legacyP->employer_detail;
                $application_details->previously_number = $application_details->previously_number ?? $legacyP->previously_number;
                $application_details->previously_date = $application_details->previously_date ?? $legacyP->previously_date;
                $application_details->previously_valid_to = $application_details->previously_valid_to
                    ?? $legacyP->previously_valid_to
                    ?? $legacyP->previously_date;
            }
            if (Schema::hasTable('tnelb_applicant_institute')) {
                $instituteOwnerId = $application_id;
                $institutes = TnelbAppsInstitute::where('application_id', $instituteOwnerId)
                    ->where(function ($q) {
                        $q->where('institute_status', 1)->orWhereNull('institute_status');
                    })
                    ->get();
                if ($institutes->isEmpty()) {
                    $parentInstituteId = trim((string) ($application_details->old_application ?? ''));
                    if ($parentInstituteId !== '' && $parentInstituteId !== $application_id) {
                        $institutes = TnelbAppsInstitute::where('application_id', $parentInstituteId)
                            ->where(function ($q) {
                                $q->where('institute_status', 1)->orWhereNull('institute_status');
                            })
                            ->get();
                    }
                }
            }
        }

        $licence_name = DB::table('mst_licences')->where('form_code', $formCode)->first();
        $applicant_photo = $this->loadApplicantPhotoForView((string) $proofApplicationId);
        $proof_doc = $this->loadApplicantSignForView((string) $proofApplicationId);
        $alterationPreview = [
            'is_alteration' => false,
            'name_altered' => false,
            'address_altered' => false,
            'previous_name' => '',
            'previous_address' => '',
            'name_proof_url' => null,
            'address_proof_url' => null,
            'has_altered_work' => false,
            'has_proofs' => false,
        ];
        if ($ccBundle && strtoupper((string) ($application_details->appl_type ?? '')) === 'A') {
            $alterationMeta = CC_Forms_Meta::findByApplicationId($application_id);
            if ($alterationMeta) {
                $alterationPreview = app(CompetencyDocumentReviewService::class)
                    ->previewAlterationContext($alterationMeta, $exp_details);
            }
        }
        $expPartition = FormSExperiencePartition::partition($exp_details);

        $viewData = [
            'application_details' => $application_details,
            'edu_details' => $edu_details,
            'exp_details' => $exp_details,
            'exp_previous' => $expPartition['previous'],
            'exp_board' => $expPartition['current'],
            'institutes' => $institutes,
            'licence_name' => $licence_name,
            'applicant_photo' => $applicant_photo,
            'proof_doc' => $proof_doc,
            'formCode' => $formCode,
            'alterationPreview' => $alterationPreview,
        ];

        return view('user_login.application-preview', $viewData);
    }

    public function previewApplicationProof(string $application_id, string $type)
    {
        if (! Auth::check()) {
            return redirect()->route('logout');
        }

        $type = strtolower(trim($type));
        if (! in_array($type, ['aadhaar', 'pan'], true)) {
            abort(400, 'Invalid document type.');
        }

        $application_id = trim($application_id);
        $ccBundle = $this->loadCompetencyEditBundle($application_id);
        $applicationDetails = $ccBundle['application_details'] ?? null;
        if (! $applicationDetails) {
            abort(404, 'Application not found.');
        }

        $loginId = Auth::user()->login_id ?? session('login_id');
        if (! $loginId || (string) ($applicationDetails->login_id ?? '') !== (string) $loginId) {
            abort(403, 'You can only view your own application.');
        }

        $proofName = $type === 'pan'
            ? FormSProofDocumentService::PROOF_PAN
            : FormSProofDocumentService::PROOF_AADHAAR;
        $path = app(FormSProofDocumentService::class)
            ->loadIdentityDocumentPathForView($application_id, $proofName);

        if (! $path) {
            $path = $type === 'pan'
                ? ($applicationDetails->pan_doc ?? $applicationDetails->pancard_doc ?? null)
                : ($applicationDetails->aadhaar_doc ?? null);
        }

        return $this->streamIdentityProofFile($type, (string) $path);
    }

    /**
     * Testing: full application process timeline from first create in this system.
     */
    public function previewApplicationTimeline(string $application_id)
    {
        $validate = Validator::make(['application_id' => $application_id], [
            'application_id' => 'required|string|max:20',
        ]);
        if ($validate->fails()) {
            return response()->json(['message' => $validate->errors()->first()], 422);
        }

        if (! Auth::check()) {
            return response()->json(['message' => 'Please sign in to view this application.'], 401);
        }

        $application_id = trim($application_id);

        if ($application_id === '') {
            return response()->json(['message' => 'Application ID is required.'], 422);
        }

        $application = DB::table('cc_form_s_meta')->where('application_id', $application_id)->first();
        $getdetails_digitisation = DB::table('tnelb_cc_digitization')->where('application_id', $application_id)->first();
        $get_digitisation_mapping = DB::table('cc_digitisation_map')->where('application_id', $application_id)->first();

        if (! $application) {
            return response()->json(['message' => 'Application not found.'], 404);
        }

        $loginId = Auth::user()->login_id ?? session('login_id');
        if (! $loginId || (string) ($application->login_id ?? '') !== (string) $loginId) {
            return response()->json(['message' => 'You can only view your own application.'], 403);
        }

        $timeline = app(DashboardApplicationTimeline::class)->build($application_id, $application);

        return view('user_login.partials.dashboard-application-timeline', compact('timeline', 'getdetails_digitisation', 'get_digitisation_mapping'));
    }

    /**
     * Edit page for returned (QU) applications only. Same form as edit_application
     * but with only "Submit corrections" button (no Draft / Payment).
     */
    public function editReturnedApplication($appl_id)
    {
        if (!Auth::check()) {
            return redirect()->route('logout');
        }
        if (!$appl_id) {
            return redirect()->route('dashboard')->with('error', 'Application ID is required.');
        }

        $proofApplicationId = $appl_id;
        $ccBundle = $this->loadCompetencyEditBundle($appl_id);

        if ($ccBundle) {
            $application_details = $ccBundle['application_details'];
            $edu_details = $ccBundle['edu_details'];
            $exp_details = $ccBundle['exp_details'];
            $proofApplicationId = $ccBundle['proof_application_id'] ?? $ccBundle['master_application_id'];
        } else {
            $application_details = DB::table('tnelb_application_tbl')
                ->where('application_id', $appl_id)
                ->select('*')
                ->first();

            if (! $application_details) {
                return redirect()->route('dashboard')->with('error', 'Application not found.');
            }

            $edu_details = DB::table('tnelb_applicants_edu')
                ->where('application_id', $appl_id)
                ->orderBy('year_of_passing', 'desc')
                ->get();

            $exp_details = DB::table('tnelb_applicants_exp')
                ->where('application_id', $appl_id)
                ->orderBy('exp_id', 'asc')
                ->get();
            // Legacy (non-CC) application: never a CC renewal, so no row is old (is_old_row = false).
            app(OldRowFlags::class)->markOldRows(null, $edu_details, $exp_details);
        }

        $this->decryptPanForDisplay($application_details);

        $returnStatus = strtoupper(trim((string) ($application_details->status ?? $application_details->app_status ?? '')));
        if ($returnStatus !== 'QU') {
            return redirect()->route('dashboard')->with('error', 'This page is only for applications returned with a query.');
        }

        if ($redirect = $this->assertApplicantOwnsApplication($application_details)) {
            return $redirect;
        }

        $form_details = MstLicence::where('status', 1)->select('*')->get()->toArray();
        $current_form = collect($form_details)->firstWhere('form_code', $application_details->form_name);
        $licence_name = DB::table('mst_licences')->where('form_code', $application_details->form_name)->first();

        if (!$current_form) {
            abort(504, 'Form Not Found.');
        }

        $fees_details = $this->getApplicableFee($current_form['id']);
        if (!$fees_details) {
            abort(505, 'The requested form details could not be found.');
        }

        $license_details = $this->loadIssuedCertificateForView(
            $appl_id,
            $application_details->form_name ?? null
        );
        $license_details = $this->enrichLicenseDetailsForRenewal($appl_id, $application_details, $license_details);

        $applicant_photo = $this->loadApplicantPhotoForView($proofApplicationId);
        $proof_doc = $this->loadApplicantSignForView($proofApplicationId);
        $applicationid = $appl_id;

        // Applicant-facing copy: only what was recorded in return-to-applicant log (not tnelb_query_applicable / internal staff queries)
        $queries = collect();
        $queryReasonsForValidation = [];
        $returnRemarks = '';

        if (Schema::hasTable('tnelb_return_to_applicant_log')) {
            $returnLogRow = ReturnedApplicationEditScope::latestReturnLogRow($appl_id);

            if ($returnLogRow) {
                $returnRemarks = trim((string) ($returnLogRow->remarks ?? ''));
                $queryReasonsForValidation = ReturnedApplicationEditScope::parseQueryTypesJson($returnLogRow->query_types ?? null);

                if ($queryReasonsForValidation !== [] || $returnRemarks !== '') {
                    $queries = collect([(object) [
                        'query_type' => json_encode($queryReasonsForValidation),
                        'raised_by' => $returnLogRow->returned_by_role ?? null,
                    ]]);
                }
            }
        }

        $returnedEditableSections = ReturnedApplicationEditScope::editableSectionsFromReasons($queryReasonsForValidation);

        $get_contractor_details = null;
        if (FormWSchema::isFormW($application_details->form_name ?? '')) {
            $get_contractor_details = app(FormWController::class)->getContractorDetails(
                Auth::user()->login_id,
                null,
                $appl_id
            );
        } elseif (FormWHSchema::isFormWH($application_details->form_name ?? '')) {
            $get_contractor_details = app(FormWHController::class)->getContractorDetails(
                Auth::user()->login_id,
                null,
                $appl_id
            );
        } elseif (strtoupper((string) ($application_details->form_name ?? '')) === 'S') {
            $get_contractor_details = app(FormSDigitizationController::class)->getContractorDetails(
                Auth::user()->login_id,
                null,
                $appl_id
            );
        }

        return view('user_login.edit_returned_application', compact(
            'applicationid',
            'application_details',
            'edu_details',
            'exp_details',
            'license_details',
            'applicant_photo',
            'proof_doc',
            'fees_details',
            'form_details',
            'licence_name',
            'queries',
            'queryReasonsForValidation',
            'returnRemarks',
            'returnedEditableSections',
            'get_contractor_details'
        ));
    }

   public function store(Request $request)
    {
        if ($dispatched = $this->dispatchFormWIfNeeded($request, 'store')) {
            return $dispatched;
        }

        if ($reject = $this->bindAuthenticatedApplicant($request)) {
            return $reject;
        }

        $existingDraftId = trim((string) $request->input('application_id', ''));
        if ($reject = $this->rejectIfApplicationNotOwned($existingDraftId)) {
            return $reject;
        }
        if ($existingDraftId !== '' && $existingDraftId !== '0' && CC_Forms_Meta::findByApplicationId($existingDraftId)) {
            return $this->update($request, $existingDraftId);
        }


        if ($this->isCompetencyForm($request->form_name)) {
            $raw = $request->input('pancard');
            $pc = is_string($raw) ? strtoupper(preg_replace('/\s+/', '', $raw)) : '';
            $request->merge(['pancard' => $pc === '' ? null : $pc]);
        }

        $this->pruneHiddenFormSCurrentSectionLegacyRows($request);
        SelfEmployedWorkRows::normaliseRequest($request);
        $this->fillBoardMemberExperienceYearPlaceholders($request);
        $this->prepareFormPRequest($request);
        $this->prepareFormSApplicantInput($request);


        $isWorkOptional = CompetencySchema::isWorkExperienceOptional($request->form_name);
        $isFormP = FormPSchema::isFormP($request->form_name ?? '');
        $educationLevelRule = ($request->form_name === 'S')
            ? 'required|string|in:DEE,BEE,MEE,AMIE,EXS|max:50'
            : 'required|string|max:50';

        $rules = [

            // basic fields
            'login_id'             => 'required|string',
            'applicant_name'       => 'required|string|max:80',
            'fathers_name'         => 'required|string|max:80',
            'applicants_address'   => 'required|string|max:255',
            'd_o_b'                => array_merge(['required', 'date'], $this->dobMinYearRule($request->form_name)),
            'age'                  => 'required|integer|min:18|max:100',
            'previously_number'    => 'nullable|string',
            'previously_date'      => 'nullable|date',
            'previously_valid_to'  => 'nullable|date',
            'previously_issue_date' => 'nullable|date',
            'previously_valid_from' => 'nullable|date',
            'wireman_details'      => 'nullable|string|max:255',
            'form_name'            => 'required|string|max:2',
            'license_name'         => 'required|string|max:2',
            'form_id'              => $isFormP ? 'nullable|integer' : 'required|integer',
            // 'amount'               => 'required|numeric|min:0',
            'competency_certificate_no' => 'nullable|string|max:80',
            'certificate_date'              => 'nullable|date',
            'certificate_issue_date'        => 'nullable|date',

            'applicant_email'      => $this->applicantEmailValidationRule(
                in_array($request->form_name, ['S', 'W'], true),
                $request->form_name
            ),

            // education arrays
            'educational_level'    => 'required|array|min:1',
            'educational_level.*'  => $educationLevelRule,
            'institute_name'       => 'required|array|min:1',
            'institute_name.*'     => 'required|string|max:80',
            'month_of_passing'     => $isFormP ? 'nullable|array' : 'required|array|min:1',
            'month_of_passing.*'   => $isFormP ? 'nullable|string|max:20' : 'required|in:01,02,03,04,05,06,07,08,09,10,11,12',
            'year_of_passing'      => 'required|array|min:1',
            'year_of_passing.*'    => 'required|digits:4',
            'certificate_no'       => 'required|array|min:1',
            'certificate_no.*'     => 'required|string|max:20',

            // work experience arrays
            'work_level'           => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'work_level.*'         => $isWorkOptional ? 'nullable|string|max:80' : 'required|string|max:80',
            'experience'           => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'experience.*'         => $isWorkOptional ? 'nullable|numeric|min:0|max:50' : 'required|numeric|min:0|max:50',
            'designation'          => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'designation.*'        => $isWorkOptional ? 'nullable|string|max:80' : 'required|string|max:80',

            // single files
            'upload_photo'         => 'required|image|mimes:jpg,jpeg,png|max:50',
            'upload_sign'          => 'required|image|mimes:jpg,jpeg,png|max:50',

            // multiple files (arrays) — file OR pre-uploaded path via existing_document / existing_work_document
            'education_document'   => 'nullable|array',
            'education_document.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'existing_document'    => 'nullable|array',
            'existing_document.*'    => 'nullable|string|max:500',
            'work_document'        => 'nullable|array',
            'work_document.*'      => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'work_relieving_letter' => 'nullable|array',
            'work_relieving_letter.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'existing_work_document' => 'nullable|array',
            'existing_work_document.*' => 'nullable|string|max:500',
            'existing_work_relieving_document' => 'nullable|array',
            'existing_work_relieving_document.*' => 'nullable|string|max:500',

        ];

        if ($this->isCompetencyForm($request->form_name)) {
            $rules['pancard'] = 'nullable|string|size:10|regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/';
            $rules['pancard_doc'] = 'nullable|mimes:pdf|min:10|max:250';
        }

        $messages = [

            // education arrays
            'educational_level.required'    => 'Please add at least one educational qualification.',
            'educational_level.*.required'  => 'Educational level is required.',
            'educational_level.*.string'    => 'Educational level must be a valid string.',
            'educational_level.*.max'       => 'Educational level may not be greater than 50 characters.',

            'institute_name.required'       => 'Please add at least one educational qualification.',
            'institute_name.*.required'     => 'Institute name is required.',
            'institute_name.*.string'       => 'Institute name must be a valid string.',
            'institute_name.*.max'          => 'Institute name may not be greater than 80 characters.',

            'month_of_passing.required'     => 'Please add at least one educational qualification.',
            'month_of_passing.*.required'   => 'Month of passing is required.',
            'month_of_passing.*.in'         => 'Month of passing must be a valid month.',

            'year_of_passing.required'      => 'Please add at least one educational qualification.',
            'year_of_passing.*.required'    => 'Year of passing is required.',
            'year_of_passing.*.digits'      => 'Year of passing must be a 4-digit year.',

            'certificate_no.required'       => 'Please add at least one educational qualification.',
            'certificate_no.*.required'         => 'Certificate No is required.',
            'certificate_no.*.string'           => 'Certificate No must be a valid text value.',
            'certificate_no.*.max'              => 'Certificate No may not be greater than 20 characters.',

            // work experience arrays
            'work_level.required'           => 'Please add at least one work experience.',
            'work_level.*.required'         => 'Work level is required.',
            'work_level.*.string'           => 'Work level must be a valid string.',
            'work_level.*.max'              => 'Work level may not be greater than 80 characters.',

            'experience.required'           => 'Please add at least one work experience.',
            'experience.*.required'         => 'Experience (in years) is required.',
            'experience.*.numeric'          => 'Experience must be a valid number.',
            'experience.*.min'              => 'Experience cannot be negative.',
            'experience.*.max'              => 'Experience may not exceed 50 years.',

            'designation.required'          => 'Please add at least one work experience.',
            'designation.*.required'        => 'Designation is required.',
            'designation.*.string'          => 'Designation must be a valid string.',
            'designation.*.max'             => 'Designation may not be greater than 80 characters.',

            'applicant_name.max' => 'Applicant name may not be greater than 80 characters.',
            'fathers_name.max' => 'Father\'s name may not be greater than 80 characters.',
            'applicants_address.max' => 'Address may not be greater than 255 characters.',
            'applicant_email.required' => 'Email ID is required.',
            'applicant_email.email' => 'Enter a valid Email ID.',
            'competency_certificate_no.max' => 'Certificate number may not be greater than 80 characters.',
            'educational_level.*.in' => 'For FORM S, only Diploma (EE), B.E (EE), M.E (EE), A pass in AMIE or Ex Serviceman options are allowed.',
            'pancard.required' => 'PAN card number is required.',
            'pancard.regex' => 'Enter a valid 10-character PAN (e.g. ABCDE1234F).',
            'pancard_doc.required' => 'PAN card document upload is required.',

             'education_document.*.max'    => 'Educational document must not be greater than 200 kilobytes.',
            'work_document.required'           => 'Please upload at least one experience document.',
            'work_document.*.required'         => 'Experience document is required.',
            'work_document.*.max'              => 'Experience document must not be greater than 200 kilobytes.',

        ];

        $validator = Validator::make($request->all(), $rules, $messages);
        $validator->after(function ($validator) use ($request, $isWorkOptional) {
            if (!$isWorkOptional) {
                return;
            }

            $this->validateOptionalCompetencyWorkRows($request, $validator);
        });
        $validator->after(function ($validator) use ($request, $isWorkOptional) {
            if (! $this->isCompetencyForm($request->form_name ?? null)) {
                return;
            }

            foreach ($request->educational_level ?? [] as $key => $level) {
                $eduId = $request->edu_id[$key] ?? null;
                if ($this->educationRowMissingRequiredFields($request, $key, $level) && empty($eduId)) {
                    continue;
                }
                $hasFile = $this->resolveEducationUploadFileFromRequest($request, $key) !== null;
                $existing = $request->input('existing_document.'.$key);
                if (! $hasFile && ($existing === null || $existing === '')) {
                    $validator->errors()->add(
                        'education_document.'.$key,
                        'Please attach the education certificate document before submitting.'
                    );
                }
                if ($existing !== null && $existing !== '' && ! $this->isValidCompetencyAjaxDocPath($existing, 'education')) {
                    if ($this->hasValidCompetencyAjaxDocFormat($existing, 'education')) {
                        if (! $hasFile) {
                            $validator->errors()->add(
                                'education_document.'.$key,
                                'The previously uploaded certificate is missing on the server. Please upload the document again.'
                            );
                        }
                    } else {
                        $validator->errors()->add('existing_document.'.$key, 'Invalid uploaded document reference.');
                    }
                }
            }

            if ($isWorkOptional) {
                return;
            }

            foreach ($request->work_level ?? [] as $key => $company) {
                if (
                    empty($company)
                    || empty($request->experience[$key] ?? null)
                    || empty($request->designation[$key] ?? null)
                ) {
                    continue;
                }
                // Form S §7b supporting docs are optional.
                if (strtolower(trim((string) ($request->work_exp_section[$key] ?? ''))) === 'current') {
                    continue;
                }
                $hasFile = $request->hasFile('work_document.'.$key);
                $existing = $request->input('existing_work_document.'.$key);
                if (! $hasFile && ($existing === null || $existing === '')) {
                    $validator->errors()->add(
                        'work_document.'.$key,
                        'Please choose a PDF and click Upload, or attach the experience document before submitting.'
                    );
                }
                if ($existing !== null && $existing !== '' && ! $this->isValidCompetencyAjaxDocPath($existing, 'work')) {
                    if ($this->hasValidCompetencyAjaxDocFormat($existing, 'work')) {
                        if (! $hasFile) {
                            $validator->errors()->add(
                                'work_document.'.$key,
                                'The previously uploaded experience document is missing on the server. Please upload the document again.'
                            );
                        }
                    } else {
                        $validator->errors()->add('existing_work_document.'.$key, 'Invalid uploaded document reference.');
                    }
                }
            }
        });
        $validator->after(function ($validator) use ($request) {
            $this->validateFormSWorkExperienceDateSequence($request, $validator);
            $this->validateFormSWorkExperienceMinimumYears($request, $validator);
            $this->validateFormPInstituteDates($request, $validator, true);
            $this->validateFormPChronology($request, $validator);
            $this->validateCertificateNumbersAndAddress(
                $request,
                ! $this->isGenuineDraftSave($request, $request->input('form_action', 'draft')),
                $validator
            );
        });
        $validator->validate();

        $action = $request->input('form_action', 'draft');
        // if ($reject = $this->rejectIfFormSSubmitInvalid($request, $action)) {
        //     return $reject;
        // }
        if ($reject = $this->rejectIfFormSBoardMeetingMismatch($request, $action)) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, $action)) {
            return $reject;
        }

        // Safety fallback: if client doesn't send form_action, keep first save as draft.
        $loginId = $request->login_id;

        // Idempotency guard: if the client already has an application_id, do not insert
        // a new application row. Route through draft_update so the same record is updated.
        $existingApplicationId = trim((string) $request->input('application_id', ''));
        if ($reject = $this->rejectIfCompetencyDigitizationInvalid($request, $action, $existingApplicationId)) {
            return $reject;
        }
        if ($existingApplicationId !== '' && CC_Forms_Meta::existsByApplicationId($existingApplicationId)) {
            return $this->draft_update($request, $existingApplicationId);
        }

        DB::beginTransaction();

        $encrypted_pancard = ($this->isCompetencyForm($request->form_name) && $request->filled('pancard'))
            ? Crypt::encryptString($request->pancard)
            : null;

        try {
            // Generate New Application ID
            $appl_type = $request->appl_type ?? '';
            if (in_array($appl_type, ['R', 'D'], true)) {
                $metaService = app(CompetencyMetaService::class);
                $lastApplication = $metaService->latestApplicationId();
                if ($lastApplication) {
                    $lastNumber = (int) substr($lastApplication, -7);
                    $newApplicationId = $appl_type . $request->form_name . $request->license_name . date('y') . str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);
                } else {
                    $newApplicationId = $appl_type . $request->form_name . $request->license_name . date('y') . '1111111';
                }
            } else {
                $metaService = app(CompetencyMetaService::class);
                $lastApplication = $metaService->latestApplicationId();
                if ($lastApplication) {
                    $lastNumber = (int) substr($lastApplication, -7);
                    $newApplicationId = $request->form_name . $request->license_name . date('y') . str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);
                } else {
                    $newApplicationId = $request->form_name . $request->license_name . date('y') . '1111111';
                }

            }

            $newPaymentStatus = $this->resolveCompetencyPaymentStatusOnSave($action, $appl_type, null, $request);
            $form = CC_Forms_Meta::createForForm((string) ($request->form_name ?? 'S'), array_merge([
                'login_id'            => $loginId,
                'application_id'      => $newApplicationId,
                'applicant_name'      => $request->applicant_name ?? '',
                'fathers_name'        => $request->fathers_name ?? '',
                'applicant_email'     => $this->resolveApplicantEmail($request),
                'applicant_address'   => $this->resolveApplicantAddress($request),
                'd_o_b'               => $this->calendarDateYmd($request->dob ?? $request->d_o_b),
                'age'                 => $request->age,
                'previous_scc_no'   => $request->previously_number ?? 0,
                'previously_valid_to' => $this->calendarDateYmd($request->previously_valid_to ?: ($request->previously_date ?: null)),
                'first_issue_date'   => $this->calendarDateYmd($request->previously_issue_date),
                'scc_from_date'     => $this->calendarDateYmd($request->previously_valid_from),
                'scc_to_date'       => $this->calendarDateYmd($request->previously_valid_to ?: ($request->previously_date ?: null)),
                'wireman_details'     => $request->wireman_details,
                'form_name'           => $request->form_name,
                'form_id'             => $request->form_id,
                'certificate_name'        => $request->license_name,
                // Form P: the silent save made on "Proceed to Payment" stays a D/N draft until the payment
                // SUCCEEDS (PayUPaymentSettlementService::settleSuccess flips D to P); initiate() never submits it.
                'app_status'              => $this->formPAppStatusOnSave($request->form_name ?? '', null, $newPaymentStatus, 'P'),
                'appl_type'           => $appl_type,
                'payment_status'      => $newPaymentStatus,
                'wcc_no'      => $request->competency_certificate_no,
                'wcc_to' => $this->calendarDateYmd($request->certificate_valid_to ?: ($request->certificate_date ?: null)),
                'wcc_issue_date' => $this->calendarDateYmd($request->certificate_issue_date),
                'wcc_from' => $this->calendarDateYmd($request->certificate_valid_from),
                'submitted_date'      => $this->dbNow,
                'updated_at'          => $this->dbNow,
                'created_at'          => $this->dbNow
            ],
                $this->applicantAddressPartsForSave($request, $request->form_name ?? 'S'),
                $this->competencyCertificateFieldsForSave($request)
            ));


            $applicationId = $form->application_id;
            $this->persistFormPMetaExtras((string) $applicationId, $request);
            $loginId = $form->login_id;


            $form_details = MstLicence::where('status', 1)
            ->select('*')
            ->get()
            ->toArray();
            $form_category = LicenceCategory::where('status', 1)
            ->select('*')
            ->get()
            ->toArray();

            $current_form = collect($form_details)->firstWhere('cert_licence_code', $form->certificate_name);
            $category_type = $current_form
                ? collect($form_category)->firstWhere('id', $current_form['category_id'] ?? null)
                : null;

            $certificate_details['licence_name'] = $current_form['licence_name'] ?? '';
            $certificate_details['category_name'] = $category_type['category_name'] ?? '';
            $certificate_details['form_type'] = $form->appl_type;

            // process education (upsert per level so duplicate DOM rows cannot create duplicate DB rows)
            if ($this->shouldSnapshotChildDocuments($form, $request->form_name ?? null)) {
                $this->persistChildEducationSnapshot($request, $form, $loginId, $request->form_name ?? null);
            } elseif ($request->has('educational_level')) {
                foreach ($request->educational_level as $key => $level) {
                    if ($this->educationRowMissingRequiredFields($request, $key, $level)) {
                        continue;
                    }

                    $monthRaw = $request->month_of_passing[$key] ?? null;
                    $monthVal = null;
                    if ($monthRaw !== null && $monthRaw !== '') {
                        $m = (int) ltrim((string) $monthRaw, '0');
                        if ($m >= 1 && $m <= 12) {
                            $monthVal = $m;
                        }
                    }

                    $filePath = null;
                    $pendingEduFile = null;
                    $existingByKey = CC_Education::where([
                        'login_id' => $loginId,
                        'application_id' => $newApplicationId,
                        'educational_level' => $level,
                    ])->first();

                    $docResolution = $this->resolveEducationDocumentForSave(
                        $request,
                        $key,
                        $form,
                        $request->form_name,
                        $existingByKey,
                        false
                    );
                    $filePath = $docResolution['path'];
                    $pendingEduFile = $docResolution['pending_file'];

                    $upsertAttrs = [
                        'login_id'           => $loginId,
                        'application_id'     => $this->resolveFormSMasterApplicationId($form, $request->form_name),
                        'educational_level'  => $level,
                    ];

                    $existingByKey = CC_Education::where($upsertAttrs)->first();

                    $uploadToStore = $filePath;
                    if ($uploadToStore === null && $existingByKey && $existingByKey->upload_document) {
                        $uploadToStore = $existingByKey->upload_document;
                    }

                    $education = CC_Education::updateOrCreate(
                        $upsertAttrs,
                        [
                            'institute_name'    => $request->institute_name[$key],
                            'month_passing'     => $monthVal ?? $existingByKey?->month_passing ?? $monthRaw,
                            'year_of_passing'   => $request->year_of_passing[$key],
                            'certificate_no'    => $request->certificate_no[$key] ?? null,
                            'upload_document'       => $uploadToStore,
                        ]
                    );

                    if ($pendingEduFile) {
                        $approvedPath = $this->applyPendingFormSEducationUpload(
                            $request,
                            $key,
                            $form,
                            $education,
                            $pendingEduFile
                        );
                        // Pending renewal replacements must not overwrite the NEW master path.
                        if ($approvedPath !== null
                            && trim((string) $approvedPath) !== trim((string) ($education->upload_document ?? ''))
                        ) {
                            $education->update(['upload_document' => $approvedPath]);
                        }
                    }
                }
            }


            // process experience
            if ($this->shouldSnapshotChildDocuments($form, $request->form_name ?? null)) {
                $this->persistChildExperienceSnapshot(
                    $request,
                    $form,
                    $loginId,
                    $request->form_name ?? null
                );
            } elseif ($this->hasWorkExperiencePayload($request)) {
                foreach ($this->getWorkRowIndexes($request) as $key) {
                    $workRow = $this->mapWorkExperienceRow($request, $key, $request->form_name ?? null);
                    $orgName = $workRow['org_name'] ?? $workRow['company_name'] ?? '';
                    $expYears = $workRow['experience'];
                    $designation = $workRow['designation'];

                    if ($orgName === '' || $expYears === '' || $designation === '') {
                        continue;
                    }

                    $documents = $this->resolveWorkRowDocuments(
                        $request,
                        $key,
                        null,
                        false,
                        false,
                        $form,
                        $request->form_name ?? null
                    );

                        $experience = CC_Experience::create(array_merge(
                        $this->mstExperienceRowToDbPayload($workRow, $documents),
                        [
                            'login_id' => $loginId,
                            'application_id' => $this->resolveFormSMasterApplicationId($form, $request->form_name),
                        ]
                    ));

                    if (! empty($documents['pending_support_upload']) || ! empty($documents['pending_relieve_upload'])) {
                        $this->applyPendingFormSExperienceDocumentUploads(
                            $request,
                            $key,
                            $form,
                            $experience->fresh(),
                            $documents
                        );
                    }
                }
            }

            $this->saveCompetencyProofDocuments($request, $form, $request->form_name ?? null);

            $this->linkCcDigitizationIfNeeded($request, $applicationId, $loginId);
            $this->syncInheritedQcQscOntoForm($form->fresh(), $request);

            DB::commit();

            if ($appl_type == 'D') {
                $digization_number = DB::table('tnelb_cc_digitization')->where('application_id', $applicationId )->first();

                $ccnumber  = $digization_number->ccnumber ?? null;
                $fissue    = $digization_number->fissue ?? null;
                $from_date = $digization_number->from_date ?? null;
                $to_date   = $digization_number->to_date ?? null;

                return response()->json([
                     'status' => 'success',
                'message' => 'Form submitted successfully!',
                'application_id' => $applicationId,
                'applicantName' => $form->applicant_name,
                'form_name'    => $form->form_name,
                'licence_name' => $certificate_details['licence_name'],
                'type_of_apps' => $certificate_details['category_name'],
                'form_type'    => $this->competencyFormTypeLabel($certificate_details['form_type']),
                'date_apps'    => Carbon::parse($this->dbNow)->format('d-m-Y'),

                    'ccnumber'   => $ccnumber,
                    'fissue'    => $fissue ? Carbon::parse($fissue)->format('d-m-Y') : null,
                    'from_date'    => $from_date ? Carbon::parse($from_date)->format('d-m-Y') : null,
                    'to_date'    => $to_date ? Carbon::parse($to_date)->format('d-m-Y') : null,

                ]);
             } else {
                  return response()->json([
                     'status' => 'success',
                'message' => 'Form submitted successfully!',
                'application_id' => $applicationId,
                'applicantName' => $form->applicant_name,
                'form_name'    => $form->form_name,
                'licence_name' => $certificate_details['licence_name'],
                'type_of_apps' => $certificate_details['category_name'],
                'form_type'    => $this->competencyFormTypeLabel($certificate_details['form_type']),
                'date_apps'    => Carbon::parse($this->dbNow)->format('d-m-Y')
                ]);
             }

            return response()->json([
                'status' => 'success',
                'message' => 'Form submitted successfully!',
                'application_id' => $applicationId,
                'applicantName' => $form->applicant_name,
                'form_name'    => $form->form_name,
                'licence_name' => $certificate_details['licence_name'],
                'type_of_apps' => $certificate_details['category_name'],
                'form_type'    => $this->competencyFormTypeLabel($certificate_details['form_type']),
                'date_apps'    => Carbon::parse($this->dbNow)->format('d-m-Y')
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return $this->formErrorResponse($e, 'Failed to save form. Please try again!');
        }
    }


    // DRAFT UPDATE
    public function draft_update(Request $request, $applicationId)
    {
        if ($dispatched = $this->dispatchFormWIfNeeded($request, 'draftUpdate', $applicationId)) {
            return $dispatched;
        }

        if ($reject = $this->bindAuthenticatedApplicant($request)) {
            return $reject;
        }
        if ($reject = $this->rejectIfApplicationNotOwned($applicationId)) {
            return $reject;
        }

        if ($this->isCompetencyForm($request->form_name ?? null)) {
            $raw = $request->input('pancard');
            $pc = is_string($raw) ? strtoupper(preg_replace('/\s+/', '', $raw)) : '';
            $request->merge(['pancard' => $pc === '' ? null : $pc]);
        }

        $this->pruneHiddenFormSCurrentSectionLegacyRows($request);
        SelfEmployedWorkRows::normaliseRequest($request);
        $this->fillBoardMemberExperienceYearPlaceholders($request);
        $this->prepareFormPRequest($request);
        $this->prepareFormSApplicantInput($request);

        $existingForm = CC_Forms_Meta::findByApplicationId($applicationId);
        $masterApplicationId = $existingForm
            ? $this->resolveFormSMasterApplicationId($existingForm, $request->form_name ?? null)
            : $applicationId;
        $proofService = $this->proofDocumentService();
        $existingPhoto = $proofService->loadPhotoForView($masterApplicationId);

        if (!$existingForm) {
            return response()->json(['status' => 'error', 'message' => 'Draft not found!'], 404);
        }
        // Returned (QU) renewal: old rows copied from the previous certificate stay locked on save.
        $this->markReturnedRenewalSave($request, $existingForm);

        $uploadPhotoRule = (! $existingPhoto || empty($existingPhoto->upload_path))
            ? 'image|mimes:jpg,jpeg,png|max:50'
            : 'nullable|image|mimes:jpg,jpeg,png|max:50';
        $uploadSignRule = 'nullable|image|mimes:jpg,jpeg,png|max:50';

        $isWorkOptional = CompetencySchema::isWorkExperienceOptional($request->form_name);
        $educationLevelRule = ($request->form_name === 'S')
            ? 'required|string|in:DEE,BEE,MEE,AMIE,EXS|max:50'
            : 'required|string|max:50';

        $pancardRule = $this->isCompetencyForm($request->form_name)
            ? 'nullable|string|size:10|regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'
            : 'nullable';
        $pancardDocRule = $this->isCompetencyForm($request->form_name)
            ? 'nullable|mimes:pdf|max:250'
            : 'nullable';

        $rules = [
            'login_id'           => 'required|string',
            'applicant_name'     => 'required|string|max:255',
            'fathers_name'       => 'required|string|max:255',
            'applicants_address' => 'required|string|max:500',
            'd_o_b'              => array_merge(['required', 'date'], $this->dobMinYearRule($request->form_name)),
            'age'                => 'required|integer|min:18|max:100',
            'previously_number'  => 'nullable|string',
            'previously_date'    => 'nullable|date',
            'previously_valid_to' => 'nullable|date',
            'previously_issue_date' => 'nullable|date',
            'previously_valid_from' => 'nullable|date',
            'certificate_date'   => 'nullable|date',
            'certificate_valid_to' => 'nullable|date',
            'certificate_issue_date' => 'nullable|date',
            'certificate_valid_from' => 'nullable|date',
            'wireman_details'    => 'nullable|string|max:255',
            'pancard'            => $pancardRule,
            'form_name'          => 'required|string|max:2',
            'license_name'       => 'required|string|max:2',
            'form_id'            => 'required|integer',
            'amount'             => 'required|numeric|min:0',

            'educational_level'    => 'required|array|min:1',
            'educational_level.*'  => $educationLevelRule,
            'institute_name'       => 'required|array|min:1',
            'institute_name.*'     => 'required|string|max:80',
            'month_of_passing'     => 'required|array|min:1',
            'month_of_passing.*'   => 'required|in:01,02,03,04,05,06,07,08,09,10,11,12',
            'year_of_passing'      => 'required|array|min:1',
            'year_of_passing.*'    => 'required|digits:4',
            'certificate_no'       => 'required|array|min:1',
            'certificate_no.*'     => 'required|string|max:20',

            'work_level'           => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'work_level.*'         => $isWorkOptional ? 'nullable|string|max:80' : 'required|string|max:80',
            'experience'           => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'experience.*'         => $isWorkOptional ? 'nullable|numeric|min:0|max:50' : 'required|numeric|min:0|max:50',
            'designation'          => $isWorkOptional ? 'nullable|array' : 'required|array|min:1',
            'designation.*'        => $isWorkOptional ? 'nullable|string|max:80' : 'required|string|max:80',

            'upload_photo'   => $uploadPhotoRule,
            'upload_sign'    => $uploadSignRule,
            'pancard_doc'    => $pancardDocRule,

            'education_document'   => 'nullable|array',
            'education_document.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'existing_document'    => 'nullable|array',
            'existing_document.*'  => 'nullable|string|max:500',

            'work_document'        => 'nullable|array',
            'work_document.*'      => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'work_relieving_letter' => 'nullable|array',
            'work_relieving_letter.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            'existing_work_document' => 'nullable|array',
            'existing_work_document.*' => 'nullable|string|max:500',
            'existing_work_relieving_document' => 'nullable|array',
            'existing_work_relieving_document.*' => 'nullable|string|max:500',

            'applicant_email'      => $this->applicantEmailValidationRule(
                in_array($request->form_name, ['S', 'W'], true),
                $request->form_name
            ),
        ];

        $messages = [
            'education_document.*.max'    => 'Educational document size permitted only 5 KB to 200 KB.',
            'work_document.*.max'    => 'Experience document size permitted only 5 KB to 200 KB.',
            'applicant_email.required' => 'Email ID is required.',
            'applicant_email.email' => 'Enter a valid Email ID.',
            'month_of_passing.required'     => 'Please add at least one educational qualification.',
            'month_of_passing.*.required'   => 'Month of passing is required.',
            'month_of_passing.*.in'         => 'Month of passing must be a valid month.',
            'd_o_b.after_or_equal' => 'Date of Birth must not be more than 100 years ago.',
            'd_o_b.before_or_equal' => 'Age must be at least 18 years.',
            'educational_level.*.in' => 'For FORM S, only Diploma (EE), B.E (EE), M.E (EE), A pass in AMIE or Ex Serviceman options are allowed.',
            'pancard.regex' => 'Enter a valid 10-character PAN (e.g. ABCDE1234F).',

        ];

        $validator = Validator::make($request->all(), $rules, $messages);
        $validator->after(function ($validator) use ($request, $isWorkOptional) {
            if (!$isWorkOptional) {
                return;
            }

            $this->validateOptionalCompetencyWorkRows($request, $validator);
        });
        $validator->after(function ($validator) use ($request, $isWorkOptional) {
            if (! $this->isCompetencyForm($request->form_name ?? null)) {
                return;
            }

            foreach ($request->educational_level ?? [] as $key => $level) {
                $eduId = $request->edu_id[$key] ?? null;
                if ($this->educationRowMissingRequiredFields($request, $key, $level) && empty($eduId)) {
                    continue;
                }
                $hasFile = $this->resolveEducationUploadFileFromRequest($request, $key) !== null;
                $existing = $request->input('existing_document.'.$key);
                if (! $hasFile && ($existing === null || $existing === '')) {
                    $validator->errors()->add(
                        'education_document.'.$key,
                        'Please attach the education certificate document before submitting.'
                    );
                }
                if ($existing !== null && $existing !== '' && ! $this->isValidCompetencyAjaxDocPath($existing, 'education')) {
                    if ($this->hasValidCompetencyAjaxDocFormat($existing, 'education')) {
                        if (! $hasFile) {
                            $validator->errors()->add(
                                'education_document.'.$key,
                                'The previously uploaded certificate is missing on the server. Please upload the document again.'
                            );
                        }
                    } else {
                        $validator->errors()->add('existing_document.'.$key, 'Invalid uploaded document reference.');
                    }
                }
            }

            if ($isWorkOptional) {
                return;
            }

            foreach ($request->work_level ?? [] as $key => $company) {
                if (
                    empty($company)
                    || empty($request->experience[$key] ?? null)
                    || empty($request->designation[$key] ?? null)
                ) {
                    continue;
                }
                // Form S - 7b supporting docs are optional.
                if (strtolower(trim((string) ($request->work_exp_section[$key] ?? ''))) === 'current') {
                    continue;
                }
                $hasFile = $request->hasFile('work_document.'.$key);
                $existing = $request->input('existing_work_document.'.$key);
                if (! $hasFile && ($existing === null || $existing === '')) {
                    $validator->errors()->add(
                        'work_document.'.$key,
                        'Please choose a PDF and click Upload, or attach the experience document before submitting.'
                    );
                }
                if ($existing !== null && $existing !== '' && ! $this->isValidCompetencyAjaxDocPath($existing, 'work')) {
                    if ($this->hasValidCompetencyAjaxDocFormat($existing, 'work')) {
                        if (! $hasFile) {
                            $validator->errors()->add(
                                'work_document.'.$key,
                                'The previously uploaded experience document is missing on the server. Please upload the document again.'
                            );
                        }
                    } else {
                        $validator->errors()->add('existing_work_document.'.$key, 'Invalid uploaded document reference.');
                    }
                }
            }
        });
        $validator->after(function ($validator) use ($request, $existingForm) {
            $this->validateFormSWorkExperienceDateSequence($request, $validator);
            $this->validateFormSWorkExperienceMinimumYears($request, $validator);
            $this->validateFormPInstituteDates($request, $validator, true);
            $this->validateFormPChronology($request, $validator);
            $this->validateCertificateNumbersAndAddress(
                $request,
                ! $this->isGenuineDraftSave(
                    $request,
                    $request->input('form_action', 'draft'),
                    // Stored appl_type wins over the posted one (same order as formSApplTypeForRequest).
                    trim((string) ($existingForm?->appl_type ?? '')) !== ''
                        ? $existingForm->appl_type
                        : ($request->appl_type ?? null)
                ),
                $validator
            );
        });
        $validator->validate();

        $action = $request->input('form_action', 'draft');
        $draftUpdateApplType = trim((string) ($existingForm->appl_type ?? '')) !== ''
            ? $existingForm->appl_type
            : ($request->appl_type ?? null);
        if ($reject = $this->rejectIfFormWDigitizationProofMissing(
            $request,
            ! $this->isGenuineDraftSave($request, $action, $draftUpdateApplType),
            $draftUpdateApplType,
            $masterApplicationId,
            $applicationId
        )) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSBoardMeetingMismatch($request, $action)) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, $action)) {
            return $reject;
        }
        if ($reject = $this->rejectIfCompetencyDigitizationInvalid($request, $action, $applicationId)) {
            return $reject;
        }
        $paymentStatus = $this->resolveCompetencyPaymentStatusOnSave(
            $action,
            $request->appl_type ?? $existingForm->appl_type ?? null,
            $existingForm->payment_status ?? null,
            $request
        );

        DB::beginTransaction();

        $loginId = $request->login_id;

        try {

            // Update existing draft
            $existingForm->update(array_merge([
                'login_id'          => $request->login_id,
                'applicant_name'    => $request->applicant_name,
                'fathers_name'      => $request->fathers_name,
                'applicant_email'   => $this->resolveApplicantEmail($request, $existingForm),
                'applicant_address' => $this->resolveApplicantAddress($request, $existingForm),
                'd_o_b'             => $this->calendarDateYmd($request->d_o_b),
                'age'               => $request->age,
                'app_status'        => $paymentStatus === 'B' ? 'P' : 'D',
                'payment_status'    => $paymentStatus,
                'submitted_date'    => $this->dbNow,
                'updated_at'        => $this->dbNow,
            ],
                $this->applicantAddressPartsForSave($request, $request->form_name ?? $existingForm->form_name ?? null),
                $this->competencyCertificateFieldsForSave($request, $existingForm)
            ));
            $this->persistFormPMetaExtras((string) $applicationId, $request);

            if ($this->shouldSnapshotChildDocuments($existingForm, $request->form_name ?? null)) {
                $this->persistChildEducationSnapshot($request, $existingForm, $loginId, $request->form_name ?? null);
            } elseif ($request->has('educational_level')) {
                foreach ($request->educational_level as $key => $level) {
                    $eduId = $request->edu_id[$key] ?? null;
                    $removed = isset($request->removed_document[$key]) && $request->removed_document[$key] == '1';
                    $pendingProbe = $this->resolveEducationUploadFileFromRequest($request, $key);
                    if ($this->educationRowMissingRequiredFields($request, $key, $level)
                        && empty($eduId)
                        && ! $removed
                        && ! $pendingProbe
                    ) {
                        continue;
                    }

                    $upsertAttrs = [
                        'login_id'          => $loginId,
                        'application_id'    => $this->resolveFormSMasterApplicationId($existingForm, $request->form_name),
                        'educational_level' => $level,
                    ];

                    $existingByKey = $eduId
                        ? $this->formSDocumentHandler()->resolveMasterEducation($existingForm, (int) $eduId, $level)
                        : CC_Education::where($upsertAttrs)->first();

                    $docResolution = $this->resolveEducationDocumentForSave(
                        $request,
                        $key,
                        $existingForm,
                        $request->form_name,
                        $existingByKey,
                        $removed
                    );
                    $filePath = $docResolution['path'];
                    $pendingEduFile = $docResolution['pending_file'] ?? $pendingProbe;

                    $monthRaw = $request->month_of_passing[$key] ?? null;
                    $monthVal = null;
                    if ($monthRaw !== null && $monthRaw !== '') {
                        $m = (int) ltrim((string) $monthRaw, '0');
                        if ($m >= 1 && $m <= 12) {
                            $monthVal = $m;
                        }
                    }

                    $uploadToStore = $filePath;
                    if ($uploadToStore === null && ! $removed && $existingByKey && $existingByKey->upload_document) {
                        $uploadToStore = $existingByKey->upload_document;
                    }

                    $eduPayload = [
                        'institute_name'  => $request->institute_name[$key] ?? $existingByKey?->institute_name,
                        'month_passing'   => $monthVal ?? $existingByKey?->month_passing ?? $monthRaw,
                        'year_of_passing' => ($request->year_of_passing[$key] ?? null) !== null
                            && $request->year_of_passing[$key] !== ''
                            && $request->year_of_passing[$key] !== '0'
                            ? $request->year_of_passing[$key]
                            : $existingByKey?->year_of_passing,
                        'certificate_no'  => $request->certificate_no[$key] ?? $existingByKey?->certificate_no,
                        'upload_document' => $uploadToStore,
                    ];
                    if ($level !== null && $level !== '') {
                        $eduPayload['educational_level'] = $level;
                    }

                    if ($existingByKey) {
                        $existingByKey->update($eduPayload);
                        $education = $existingByKey->fresh();
                    } else {
                        $education = CC_Education::updateOrCreate($upsertAttrs, $eduPayload);
                    }

                    if ($pendingEduFile && $education) {
                        $approvedPath = $this->applyPendingFormSEducationUpload(
                            $request,
                            $key,
                            $existingForm,
                            $education,
                            $pendingEduFile
                        );
                        if ($approvedPath !== null && trim((string) $approvedPath) !== '') {
                            $education->update(['upload_document' => $approvedPath]);
                        }
                    }
                }
            }

            $this->seedFormSDocumentsIfRenewal($existingForm->fresh(), $request->form_name);



            if ($this->shouldSnapshotChildDocuments($existingForm, $request->form_name ?? null)) {
                $this->persistChildExperienceSnapshot(
                    $request,
                    $existingForm,
                    $loginId,
                    $request->form_name ?? null
                );
            } elseif ($this->hasWorkExperiencePayload($request)) {
                $claimedWorkIds = [];
                $masterApplicationId = $this->resolveFormSMasterApplicationId($existingForm, $request->form_name);

                foreach ($this->getWorkRowIndexes($request) as $key) {
                    $workRow = $this->mapWorkExperienceRow($request, $key, $request->form_name ?? null);
                    $this->upsertWorkExperienceDraftRow(
                        $request,
                        $key,
                        $loginId,
                        $applicationId,
                        $workRow,
                        $claimedWorkIds,
                        true,
                        $existingForm,
                        $request->form_name ?? null
                    );
                }

                if (! empty($claimedWorkIds)
                    && $this->shouldPruneUnclaimedWorkExperience(
                        $existingForm,
                        (string) $applicationId,
                        (string) $masterApplicationId
                    )
                ) {
                    $this->resolveExperienceModelClass($existingForm, $request->form_name)::where('application_id', $masterApplicationId)
                        ->whereNotIn('exp_id', $claimedWorkIds)
                        ->delete();
                }
            }

            $this->saveCompetencyProofDocuments($request, $existingForm, $request->form_name ?? null);

            $this->linkCcDigitizationIfNeeded($request, $applicationId, $loginId);
            $this->syncInheritedQcQscOntoForm($existingForm->fresh(), $request);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message'=> $action === 'draft'
                    ? 'Draft saved successfully!'
                    : 'Draft updated and submitted successfully!',
                'application_id' => $applicationId,
                'applicantName' => $existingForm->applicant_name
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->formErrorResponse($e, 'Update failed. Please try again!');
        }
    }

    /**
     * Submit corrections for a returned (QU) application. Runs same update as draft_update,
     * then sets status back to P and marks queries as resolved.
     */
    public function submitReturnedApplication(Request $request, $appl_id)
    {
        if (!Auth::check()) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 401);
        }

        $appService = app(CompetencyApplicationService::class);
        $workflowService = app(CompetencyWorkflowService::class);

        $ccApplicant = $appService->findApplicantWithPayment($appl_id);
        $legacyApp = DB::table('tnelb_application_tbl')->where('application_id', $appl_id)->first();

        if (! $ccApplicant && ! $legacyApp) {
            return response()->json(['status' => 'error', 'message' => 'Application not found.'], 404);
        }

        $returnStatus = '';
        if ($ccApplicant) {
            $returnStatus = strtoupper(trim((string) ($ccApplicant->status ?? $ccApplicant->app_status ?? '')));
        }
        if ($returnStatus !== 'QU' && $legacyApp) {
            $returnStatus = strtoupper(trim((string) ($legacyApp->status ?? '')));
        }
        
        if ($returnStatus !== 'QU') {
            return response()->json(['status' => 'error', 'message' => 'This application is already submitted.'], 400);
        }

        $ownerLoginId = $ccApplicant->login_id ?? $legacyApp->login_id ?? null;
        $loginId = session('login_id');
        if (!$loginId || (string) $ownerLoginId !== (string) $loginId) {
            return response()->json(['status' => 'error', 'message' => 'You can only submit corrections for your own application.'], 403);
        }

        $originalPaymentStatus = $ccApplicant->payment_status ?? $legacyApp->payment_status ?? null;

        $queryReasonsForSubmit = [];
        $returnLogRow = ReturnedApplicationEditScope::latestReturnLogRow($appl_id);
        if ($returnLogRow) {
            $queryReasonsForSubmit = ReturnedApplicationEditScope::parseQueryTypesJson($returnLogRow->query_types ?? null);
        }
        $returnedEditableSections = ReturnedApplicationEditScope::editableSectionsFromReasons($queryReasonsForSubmit);
        $this->mergeReturnedCompetencyRequestFromDb($request, $appl_id, $returnedEditableSections);

        // Date of birth always comes from the registration, also for sections locked on a returned application.
        $registeredDob = TnelbRegister::dateOfBirthFor((string) $loginId);
        if ($registeredDob === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Your date of birth is not available in your registration. Please update your registration profile before applying.',
            ], 422);
        }
        $request->merge(['d_o_b' => $registeredDob]);

        /* Sections the applicant cannot edit are restored from the database above, so rows identical to
           what is already saved under this application are exempt; edited rows are checked. */
        // Board-meeting date/details are not re-validated on a returned (QU) application; draft_update() below
        // runs the same check, so flag the request for rejectIfFormSBoardMeetingMismatch() to skip it.
        $request->attributes->set('skip_form_s_board_check', true);
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, 'submit', ['same' => true])) {
            return $reject;
        }

        $response = $this->draft_update($request, $appl_id);
        $data = json_decode($response->getContent(), true);

        if (isset($data['status']) && $data['status'] === 'success') {
            if ($ccApplicant) {
                $appService->updateApplicationStatus($appl_id, [
                    'app_status'   => 'RE',
                    'processed_by' => 'AP',
                    'updated_at'   => $this->dbNow,
                ]);

                if ($originalPaymentStatus !== null) {
                    CC_Forms_Meta::updateByApplicationId($appl_id, [
                        'payment_status' => $originalPaymentStatus,
                    ]);
                }

                $supervisorRoleId = RoleHelper::supervisorWorkflowRoleId(Auth::user());
                if ($supervisorRoleId) {
                    $workflowTable = $appService->resolveWorkflowTable($appl_id, $ccApplicant);
                    $workflowService->record($workflowTable, [
                        'application_id' => $appl_id,
                        'appl_status'    => 'RE',
                        'processed_by'   => 'AP',
                        'forwarded_to'   => $supervisorRoleId,
                        'role_id'        => $supervisorRoleId,
                        'is_verified'    => 'Yes',
                        'query_status'   => null,
                        'remarks'        => 'Resubmitted by applicant after query.',
                        'queries'        => null,
                        'raised_by'      => 'AP',
                        'login_id'       => Auth::id(),
                        'created_at'     => $this->dbNow,
                    ]);
                }
            }

            if ($legacyApp) {
                DB::table('tnelb_application_tbl')
                    ->where('application_id', $appl_id)
                    ->update([
                        'status'         => 'RE',
                        'processed_by'   => 'AP',
                        'updated_at'     => $this->dbNow,
                        'payment_status' => $originalPaymentStatus ?? $legacyApp->payment_status,
                    ]);
            }

            if (! $ccApplicant) {
                $supervisorRoleId = RoleHelper::supervisorWorkflowRoleId(Auth::user());

                if ($supervisorRoleId) {
                    SupervisorModel::create([
                        'application_id' => $appl_id,
                        'appl_status'    => 'RE',
                        'processed_by'   => 'AP',
                        'forwarded_to'   => $supervisorRoleId,
                        'role_id'        => $supervisorRoleId,
                        'is_verified'    => 'Yes',
                        'query_status'   => null,
                        'remarks'        => 'Resubmitted by applicant after query.',
                        'queries'        => null,
                        'raised_by'      => null,
                        'created_at'     => $this->dbNow,
                    ]);
                }
            }

            DB::table('tnelb_query_applicable')
                ->where('application_id', $appl_id)
                ->where('query_status', 'P')
                ->update(['query_status' => 'R', 'updated_at' => $this->dbNow]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Application Submitted',
                'redirect' => route('dashboard'),
            ]);
        }

        return $response;
    }


    public function delete_education(Request $request)
    {
        try {
            $loginId = trim((string) (Auth::user()->login_id ?? ''));
            if ($loginId === '') {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
            }

            $id = filter_var($request->input('edu_id'), FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                return response()->json(['status' => 'error', 'message' => 'Invalid education record.'], 422);
            }

            // Only the applicant who owns the record may delete it (cc_edu.login_id).
            $education = CC_Education::where('edu_id', $id)
                ->where('login_id', $loginId)
                ->first();

            if (!$education) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Education record not found!'
                ], 404);
            }

            // Returned application: the Education section may be locked (only other sections were queried).
            $educationAppId = (string) ($education->application_id ?? '');
            if ($educationAppId !== '') {
                $educationApplicant = app(CompetencyApplicationService::class)->findApplicantWithPayment($educationAppId);
                $educationStatus = strtoupper(trim((string) ($educationApplicant->status ?? $educationApplicant->app_status ?? '')));
                if ($educationStatus === 'QU') {
                    $educationLog = ReturnedApplicationEditScope::latestReturnLogRow($educationAppId);
                    $educationSections = ReturnedApplicationEditScope::editableSectionsFromReasons(
                        $educationLog ? ReturnedApplicationEditScope::parseQueryTypesJson($educationLog->query_types ?? null) : []
                    );
                    if (! ReturnedApplicationEditScope::isFullUnlock($educationSections)
                        && ! in_array(ReturnedApplicationEditScope::SECTION_EDUCATION, $educationSections, true)) {
                        return response()->json([
                            'status' => 'error',
                            'message' => 'The education section is locked for this returned application.',
                        ], 403);
                    }
                }
            }

            // Delete uploaded file if it exists
            if (!empty($education->upload_document)) {
                $filePath = public_path($education->upload_document);
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }

            $education->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Education record deleted successfully!'
            ]);

        } catch (\Exception $e) {
            return $this->formErrorResponse($e, 'Failed to delete record!');
        }
    }

    public function delete_experience(Request $request)
    {
        try {
            $id = $request->input('exp_id'); // Get edu_id from AJAX request

            $experience = CC_Experience::find($id);

            if (!$experience) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Experience record not found!'
                ], 404);
            }

            foreach ([$experience->support_document, $experience->releive_document, $experience->upload_document] as $docPath) {
                if (empty($docPath)) {
                    continue;
                }
                $filePath = public_path($docPath);
                if (is_file($filePath)) {
                    unlink($filePath);
                }
            }

            $experience->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Experience record deleted successfully!'
            ]);

        } catch (\Exception $e) {
            return $this->formErrorResponse($e, 'Failed to delete record!');
        }
    }


    public function draft_submit(Request $request, $id = null)
    {
        if ($dispatched = $this->dispatchFormWIfNeeded($request, 'draftSubmit', $id)) {
            return $dispatched;
        }

        if ($reject = $this->bindAuthenticatedApplicant($request)) {
            return $reject;
        }
        if ($reject = $this->rejectIfApplicationNotOwned($id ?: $request->input('application_id'))) {
            return $reject;
        }

        if ($this->isCompetencyForm($request->form_name ?? null) && $request->filled('pancard')) {
            $request->merge([
                'pancard' => strtoupper(preg_replace('/\s+/', '', $request->pancard)),
            ]);
        }

        $this->pruneHiddenFormSCurrentSectionLegacyRows($request);
        SelfEmployedWorkRows::normaliseRequest($request);
        $this->fillBoardMemberExperienceYearPlaceholders($request);
        $this->prepareFormPRequest($request);
        $this->prepareFormSApplicantInput($request);

        $applicationId = trim((string) ($id ?: $request->input('application_id') ?: ''));
        $applicationId = $applicationId !== '' ? $applicationId : null;
        $existingForm = $applicationId
            ? CC_Forms_Meta::findByApplicationId($applicationId)
            : null;
        $masterApplicationId = $existingForm
            ? $this->resolveFormSMasterApplicationId($existingForm, $request->form_name ?? null)
            : $applicationId;
        $proofService = $this->proofDocumentService();

        if (!$existingForm && $applicationId) {
            return response()->json(['status' => 'error', 'message' => 'Draft not found!'], 404);
        }

        // Draft: validate photo/sign only when a file is posted. Empty file inputs
        // must not fail the image rule or the chosen files are dropped.
        $uploadPhotoRule = 'nullable|image|mimes:jpg,jpeg,png|max:50';
        $uploadSignRule = 'nullable|image|mimes:jpg,jpeg,png|max:50';

            $educationLevelRuleDraft = ($request->form_name === 'S')
                ? 'nullable|string|in:DEE,BEE,MEE,AMIE,EXS|max:50'
                : 'nullable|string|max:50';

            $request->validate([
                'login_id'           => 'nullable|string',
                'applicant_name'     => 'nullable|string|max:255',
                'fathers_name'       => 'nullable|string|max:255',
                'applicant_email'    => $this->applicantEmailValidationRule(false, $request->form_name),
                'applicants_address' => 'nullable|string|max:500',
                'd_o_b'              => array_merge(['nullable', 'date'], $this->dobMinYearRule($request->form_name)),
                'age'                => 'nullable|integer|min:18|max:100',
                'previously_number'  => 'nullable|string',
                'previously_date'    => 'nullable|date',
                'previously_valid_to' => 'nullable|date',
                'previously_issue_date' => 'nullable|date',
                'previously_valid_from' => 'nullable|date',
                'certificate_date'   => 'nullable|date',
                'certificate_valid_to' => 'nullable|date',
                'certificate_issue_date' => 'nullable|date',
                'certificate_valid_from' => 'nullable|date',
                'wireman_details'    => 'nullable|string|max:255',
                'form_name'          => 'nullable|string|max:2',
                'license_name'       => 'nullable|string|max:2',
                'form_id'            => 'nullable|integer',
                'amount'             => 'nullable|numeric|min:0',

                'educational_level'    => 'nullable|array|min:1',
                'educational_level.*'  => $educationLevelRuleDraft,
                'institute_name'       => 'nullable|array|min:1',
                'institute_name.*'     => 'nullable|string|max:80',
                'year_of_passing'      => 'nullable|array|min:1',
                'year_of_passing.*'    => 'nullable',
                'certificate_no'       => 'nullable|array|min:1',
                'certificate_no.*'     => 'nullable|string|max:20',


                'upload_photo'   => $uploadPhotoRule,
                'upload_sign'    => $uploadSignRule,

                'education_document.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',

                'work_document'        => 'nullable|array',
                'work_document.*'      => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            ],[

            // education arrays
            'education_document.*'    => 'Educational document size permitted only 5 KB to 200 KB.',
            'work_document.*.max'    => 'Experience document size permitted only 5 KB to 200 KB.',


            'educational_level.*.string'    => 'Educational level must be a valid string.',
            'educational_level.*.max'       => 'Educational level may not be greater than 50 characters.',

            'institute_name.*.string'       => 'Institute name must be a valid string.',
            'institute_name.*.max'          => 'Institute name may not be greater than 80 characters.',


            'certificate_no.*.string'       => 'Certificate No must be a valid text value.',
            'certificate_no.*.max'          => 'Certificate No may not be greater than 20 characters.',

            // work experience arrays
            'work_level.*.string'           => 'Work level must be a valid string.',
            'work_level.*.max'              => 'Work level may not be greater than 80 characters.',

            'experience.*.numeric'          => 'Experience must be a valid number.',
            'experience.*.min'              => 'Experience cannot be negative.',
            'experience.*.max'              => 'Experience may not exceed 50 years.',

            'designation.*.string'          => 'Designation must be a valid string.',
            'designation.*.max'             => 'Designation may not be greater than 80 characters.',

            'educational_level.*.in' => 'For FORM S, only Diploma (EE), B.E (EE), M.E (EE), A pass in AMIE or Ex Serviceman options are allowed.',

        ]);
        $this->assertFormPInstituteDates($request, false);
        // Save Draft endpoint: an empty number / incomplete address is allowed on "draft", a wrong one is not.
        $this->validateCertificateNumbersAndAddress(
            $request,
            strtolower(trim((string) $request->form_action)) !== 'draft'
        );

        $action = $request->form_action; // "draft" or "submit"
        if ($reject = $this->rejectIfFormWDigitizationProofMissing(
            $request,
            strtolower(trim((string) $action)) !== 'draft',
            trim((string) ($existingForm?->appl_type ?? '')) !== '' ? $existingForm->appl_type : ($request->appl_type ?? null),
            $masterApplicationId,
            $applicationId
        )) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSBoardMeetingMismatch($request, $action)) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, $action)) {
            return $reject;
        }
        $loginId = $this->resolveDigitizationLoginId($request, $request->login_id);
        if ($reject = $this->rejectIfCompetencyDigitizationInvalid($request, $action, $id ?: $request->input('application_id'))) {
            return $reject;
        }
        $appl_type = $request->appl_type ?? '';

        DB::beginTransaction();

        try {
            $form = $existingForm ?: ($applicationId ? CC_Forms_Meta::findByApplicationId($applicationId) : null);

            if ($form) {
                $applicationId = $form->application_id;
            } else {
                $applicationId = $this->generateCompetencyApplicationId($request);
            }

            $paymentStatus = $this->resolveCompetencyPaymentStatusOnSave(
                (string) $action,
                $appl_type,
                $form?->payment_status,
                $request
            );
            $metaPayload = $this->buildCcFormsMetaPayload(
                $request,
                $applicationId,
                $form,
                [
                    'app_status' => $paymentStatus === 'B' ? 'P' : 'D',
                    'payment_status' => $paymentStatus,
                    'old_application' => $form?->old_application ?? $request->input('old_application'),
                ]
            );

            if ($form) {
                $form->update($metaPayload);
            } else {
                $metaPayload['created_at'] = $this->dbNow;
                $form = CC_Forms_Meta::createForForm((string) ($metaPayload['form_name'] ?? $request->form_name ?? 'S'), $metaPayload);
            }
            $this->persistFormPMetaExtras((string) ($form->application_id ?? $applicationId), $request);


            if ($this->shouldSnapshotChildDocuments($form, $request->form_name ?? null)) {
                $this->persistChildEducationSnapshot($request, $form, $loginId, $request->form_name ?? null);
            } elseif ($request->has('educational_level')) {
                foreach ($request->educational_level as $key => $level) {
                    if (
                        empty($level) &&
                        empty($request->institute_name[$key] ?? null) &&
                        empty($request->year_of_passing[$key] ?? null) &&
                        empty($request->certificate_no[$key] ?? null)
                    ) {
                        continue;
                    }

                    $eduId = $request->edu_id[$key] ?? null;
                    $education = $eduId
                        ? $this->formSDocumentHandler()->resolveMasterEducation($form, (int) $eduId, $level)
                        : null;

                    $isFileRemoved = isset($request->removed_document[$key]) && $request->removed_document[$key] == '1';

                    $docResolution = $this->resolveEducationDocumentForSave(
                        $request,
                        $key,
                        $form,
                        $request->form_name,
                        $education,
                        $isFileRemoved
                    );
                    $filePath = $docResolution['path'];
                    $pendingEduFile = $docResolution['pending_file'];

                    $monthRaw = $request->month_of_passing[$key] ?? null;
                    $monthVal = null;
                    if ($monthRaw !== null && $monthRaw !== '') {
                        $m = (int) ltrim((string) $monthRaw, '0');
                        if ($m >= 1 && $m <= 12) {
                            $monthVal = $m;
                        }
                    }

                    if ($education) {
                        $education->update([
                            'educational_level' => $level ?? $education->educational_level,
                            'institute_name'  => ($request->institute_name[$key] ?? null) !== null && $request->institute_name[$key] !== ''
                                ? $request->institute_name[$key]
                                : $education->institute_name,
                            'month_passing'   => $monthVal !== null ? $monthVal : $education->month_passing,
                            'year_of_passing' => ($request->year_of_passing[$key] ?? null) !== null
                                && $request->year_of_passing[$key] !== ''
                                && $request->year_of_passing[$key] !== '0'
                                ? $request->year_of_passing[$key]
                                : $education->year_of_passing,
                            'certificate_no'  => ($request->certificate_no[$key] ?? null) !== null && $request->certificate_no[$key] !== ''
                                ? $request->certificate_no[$key]
                                : $education->certificate_no,
                            'upload_document' => $filePath ?? $education->upload_document,
                        ]);

                        if ($pendingEduFile) {
                            $approvedPath = $this->applyPendingFormSEducationUpload(
                                $request,
                                $key,
                                $form,
                                $education->fresh(),
                                $pendingEduFile
                            );
                            if ($approvedPath !== null
                                && trim((string) $approvedPath) !== trim((string) ($education->upload_document ?? ''))
                            ) {
                                $education->update(['upload_document' => $approvedPath]);
                            }
                        }
                    } else {
                        $upsertAttrs = [
                            'login_id'          => $loginId,
                            'application_id'    => $this->resolveFormSMasterApplicationId($form, $request->form_name),
                            'educational_level' => $level,
                        ];

                        $existingByKey = CC_Education::where($upsertAttrs)->first();

                        $uploadToStore = $filePath;
                        if ($uploadToStore === null && ! $isFileRemoved && $existingByKey && $existingByKey->upload_document) {
                            $uploadToStore = $existingByKey->upload_document;
                        }

                        $education = CC_Education::updateOrCreate(
                            $upsertAttrs,
                            [
                                'institute_name'  => $request->institute_name[$key],
                                'month_passing'   => $monthVal,
                                'year_of_passing' => $request->year_of_passing[$key],
                                'certificate_no'  => $request->certificate_no[$key] ?? null,
                                'upload_document' => $uploadToStore,
                            ]
                        );

                        if ($pendingEduFile) {
                            $approvedPath = $this->applyPendingFormSEducationUpload(
                                $request,
                                $key,
                                $form,
                                $education,
                                $pendingEduFile
                            );
                            if ($approvedPath !== null
                                && trim((string) $approvedPath) !== trim((string) ($education->upload_document ?? ''))
                            ) {
                                $education->update(['upload_document' => $approvedPath]);
                            }
                        }
                    }
                }
            }

            $this->seedFormSDocumentsIfRenewal($form->fresh(), $request->form_name);


            if ($this->shouldSnapshotChildDocuments($form, $request->form_name ?? null)) {
                $this->persistChildExperienceSnapshot(
                    $request,
                    $form,
                    $loginId,
                    $request->form_name ?? null
                );
            } elseif ($this->hasWorkExperiencePayload($request)) {
                $claimedWorkIds = [];
                $masterApplicationId = $this->resolveFormSMasterApplicationId($form, $request->form_name);

                foreach ($this->getWorkRowIndexes($request) as $key) {
                    $workRow = $this->mapWorkExperienceRow($request, $key, $request->form_name ?? null);
                    $this->upsertWorkExperienceDraftRow(
                        $request,
                        $key,
                        $loginId,
                        $applicationId,
                        $workRow,
                        $claimedWorkIds,
                        false,
                        $form,
                        $request->form_name ?? null
                    );
                }

                if (! empty($claimedWorkIds)
                    && $this->shouldPruneUnclaimedWorkExperience(
                        $form,
                        (string) $applicationId,
                        (string) $masterApplicationId
                    )
                ) {
                    $this->resolveExperienceModelClass($form, $request->form_name)::where('application_id', $masterApplicationId)
                        ->whereNotIn('exp_id', $claimedWorkIds)
                        ->delete();
                }
            }

            $this->saveCompetencyProofDocuments($request, $form, $request->form_name ?? null);

            $this->linkCcDigitizationIfNeeded($request, $applicationId, $loginId);
            $this->syncInheritedQcQscOntoForm($form->fresh(), $request);

            DB::commit();

            $linkedTempId = null;
            if (($request->appl_type ?? '') === 'D') {
                $linkedTempId = app(CcDigitizationLinkService::class)->resolveTempAppId(
                    $request->input('cc_digitization_temp_id'),
                    $loginId,
                    $applicationId,
                    $request->input('form_name')
                );
            }

            // $digization_number = DB::table('tnelb_cc_digitization')->where('application_id', $applicationId )->first();
            // dd($digization_number); exit;



            return response()->json([
                'status' => 'success',
                'message' => $action === 'draft' ? 'Draft saved successfully!' : 'Form submitted successfully!',
                'application_id' => $applicationId,
                'applicantName' => $form->applicant_name,
                'cc_digitization_temp_id' => $linkedTempId,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }

    public function draft_renewal_submit(Request $request, $id = null)
    {
        if ($dispatched = $this->dispatchFormWIfNeeded($request, 'draftRenewalSubmit', $id)) {
            return $dispatched;
        }

        if ($reject = $this->bindAuthenticatedApplicant($request)) {
            return $reject;
        }
        // $id is the renewal draft or the parent certificate being renewed: both must exist and be the
        // applicant's own. Fail closed: an unknown id or one with no resolvable owner is a 403 here (no new row).
        if ($reject = $this->rejectUnlessApplicationOwned($id)) {
            return $reject;
        }

        if ($this->isCompetencyForm($request->form_name ?? null) && $request->filled('pancard')) {
            $request->merge([
                'pancard' => strtoupper(preg_replace('/\s+/', '', $request->pancard)),
            ]);
        }

        $this->pruneHiddenFormSCurrentSectionLegacyRows($request);
        SelfEmployedWorkRows::normaliseRequest($request);
        $this->fillBoardMemberExperienceYearPlaceholders($request);
        $this->prepareFormPRequest($request);
        // Form S renewal draft: read-only identity / Q8 / Q9 fields come from the parent application, age from
        // d_o_b. The request attribute scopes the PAN / education locks to this flow only (not returned renewals).
        $request->attributes->set('renewal_draft_lock', true);
        if (strtoupper(trim((string) $request->input('form_name', ''))) === 'S') {
            $this->prepareFormSApplicantInput($request, ['type' => 'R', 'renewalDraft' => true]);
        }

        $applicationId = $id;

        $existingForm = $applicationId
            ? CC_Forms_Meta::findByApplicationId($applicationId)
            : null;
        $masterApplicationId = $existingForm
            ? $this->resolveFormSMasterApplicationId($existingForm, $request->form_name ?? null)
            : $applicationId;
        $proofService = $this->proofDocumentService();
        $existingPhoto = $masterApplicationId
            ? $proofService->loadPhotoForView($masterApplicationId)
            : null;

        if (!$existingForm && $applicationId) {
            return response()->json(['status' => 'error', 'message' => 'Draft not found!'], 404);
        }

        $uploadPhotoRule = (! $existingPhoto || empty($existingPhoto->upload_path))
            ? 'image|mimes:jpg,jpeg,png|max:50'
            : 'nullable|image|mimes:jpg,jpeg,png|max:50';
        $uploadSignRule = 'nullable|image|mimes:jpg,jpeg,png|max:50';

        $educationLevelRuleDraft = ($request->form_name === 'S')
            ? 'nullable|string|in:DEE,BEE,MEE,AMIE,EXS|max:50'
            : 'nullable|string|max:50';


        $request->validate([
            'login_id'           => 'nullable|string',
            'applicant_name'     => 'nullable|string|max:255',
            'fathers_name'       => 'nullable|string|max:255',
            'applicants_address' => 'nullable|string|max:500',
            'd_o_b'              => 'nullable|date',
            'age'                => 'nullable|integer|min:18|max:100',
            'previously_number'  => 'nullable|string',
            'previously_date'    => 'nullable|date',
            'previously_valid_to' => 'nullable|date',
            'previously_issue_date' => 'nullable|date',
            'previously_valid_from' => 'nullable|date',
            'certificate_date'   => 'nullable|date',
            'certificate_valid_to' => 'nullable|date',
            'certificate_issue_date' => 'nullable|date',
            'certificate_valid_from' => 'nullable|date',
            'wireman_details'    => 'nullable|string|max:255',
            'form_name'          => 'nullable|string|max:2',
            'license_name'       => 'nullable|string|max:2',
            'form_id'            => 'nullable|integer',
            'amount'             => 'nullable|numeric|min:0',

            'educational_level'    => 'nullable|array|min:1',
            'educational_level.*'  => $educationLevelRuleDraft,
            'institute_name'       => 'nullable|array|min:1',
            'institute_name.*'     => 'nullable|string|max:80',
            'month_of_passing'     => 'nullable|array',
            'month_of_passing.*'   => 'nullable|in:01,02,03,04,05,06,07,08,09,10,11,12,1,2,3,4,5,6,7,8,9,10,11,12',
            'year_of_passing'      => 'nullable|array|min:1',
            'year_of_passing.*'    => 'nullable',
            'certificate_no'       => 'nullable|array|min:1',
            'certificate_no.*'     => 'nullable|string|max:20',
            'competency_certificate_no' => 'nullable|string|max:80',

            'upload_photo'   => $uploadPhotoRule,
            'upload_sign'    => $uploadSignRule,

            'education_document.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',

            'work_document'        => 'nullable|array',
            'work_document.*'      => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
        ],[
            'education_document.*'   => 'Educational document size permitted only 5 KB to 200 KB.',
            'work_document.*.max'    => 'Experience document size permitted only 5 KB to 200 KB.',

            'educational_level.*.string' => 'Educational level must be a valid string.',
            'educational_level.*.max'    => 'Educational level may not be greater than 50 characters.',
            'institute_name.*.string'    => 'Institute name must be a valid string.',
            'institute_name.*.max'       => 'Institute name may not be greater than 80 characters.',
            'certificate_no.*.string'    => 'Certificate No must be a valid text value.',
            'certificate_no.*.max'       => 'Certificate No may not be greater than 20 characters.',

            'work_level.*.string'        => 'Work level must be a valid string.',
            'work_level.*.max'           => 'Work level may not be greater than 80 characters.',
            'experience.*.numeric'       => 'Experience must be a valid number.',
            'experience.*.min'           => 'Experience cannot be negative.',
            'experience.*.max'           => 'Experience may not exceed 50 years.',
            'designation.*.string'       => 'Designation must be a valid string.',
            'designation.*.max'          => 'Designation may not be greater than 80 characters.',

            'educational_level.*.in' => 'For FORM S, only Diploma (EE), B.E (EE), M.E (EE), A pass in AMIE or Ex Serviceman options are allowed.',
        ]);
        $this->assertFormPInstituteDates($request, false);
        // Renewal pages show the stored (legacy) Q8 / Q9 certificate numbers read-only, so the New-application
        // number format is NOT applied here (it would reject old free-text numbers the applicant cannot edit).
        // Only the address parts are format-checked (a wrong pin code is rejected; an empty one is left to the page).
        $this->validateCertificateNumbersAndAddress($request, false, null, false);

        $action    = $request->form_action; // "draft" or "submit"
        // if ($reject = $this->rejectIfFormSSubmitInvalid($request, $action)) {
        //     return $reject;
        // }
        if ($reject = $this->rejectIfFormSBoardMeetingMismatch($request, $action, ['excludeCurrent' => false, 'type' => 'R', 'effective' => false])) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, $action, ['excludeCurrent' => false, 'type' => 'R', 'effective' => false])) {
            return $reject;
        }
        $loginId   = $request->login_id;
        $appl_type = $request->appl_type ?? 'R'; // ensure renewal
        $nowTs     = $this->dbNow;

        DB::beginTransaction();

        try {
            $form = null;
            $applicationId = null;
            $parentApplicationId = null;

            if ($id) {
                $resolved = $this->resolveRenewalDraftFormForSubmit(
                    (string) $id,
                    (string) ($loginId ?? ''),
                    $request->form_name ?? null
                );
                if (! empty($resolved['already_submitted'])) {
                    DB::rollBack();

                    return response()->json([
                        'status' => 'error',
                        'message' => 'A renewal application is already in progress for this certificate.',
                    ], 422);
                }
                $form = $resolved['form'];
                $applicationId = $resolved['application_id'];
                $parentApplicationId = $resolved['parent_application_id'];
            }

            if (! $form) {
                $request->merge(['appl_type' => $appl_type]);
                if (! $applicationId) {
                    $applicationId = $this->generateCompetencyApplicationId($request);
                }
                if (! $parentApplicationId) {
                    $parentApplicationId = $id ?: null;
                }
            }

            $oldApplicationId = $form?->old_application ?? $parentApplicationId ?? $id;
            $issuedCertificateNo = $this->resolveIssuedCertificateNoForRenewal(
                $request,
                $form,
                $oldApplicationId ? (string) $oldApplicationId : null,
                $request->form_name ?? null
            );

            $metaOverrides = [
                'appl_type' => $appl_type,
                'payment_status' => $this->resolveCompetencyPaymentStatusOnSave(
                    (string) $action,
                    $appl_type,
                    $form?->payment_status,
                    $request
                ),
                'old_application' => $oldApplicationId,
            ];
            if ($issuedCertificateNo !== null) {
                $metaOverrides['certificate_no'] = $issuedCertificateNo;
            }
            // Form P: an unpaid save stays a draft until the payment succeeds (other forms keep P).
            if (FormPSchema::isFormP($request->form_name ?? $form?->form_name ?? '')) {
                $metaOverrides['app_status'] = $this->formPAppStatusOnSave(
                    $request->form_name ?? $form?->form_name ?? '',
                    $form?->app_status,
                    $metaOverrides['payment_status'],
                    'P'
                );
            }

            $metaPayload = $this->buildCcFormsMetaPayload(
                $request,
                $applicationId,
                $form,
                $metaOverrides
            );

            if ($form) {
                $form->update($metaPayload);
            } else {
                $metaPayload['created_at'] = $nowTs;
                $form = CC_Forms_Meta::createForForm((string) ($metaPayload['form_name'] ?? $request->form_name ?? 'S'), $metaPayload);
            }
            $this->persistFormPMetaExtras((string) ($form->application_id ?? $applicationId), $request);

            $type_of_apps = MstLicence::where('form_code', $form->form_name)
                ->select('licence_name')
                ->first();

            $this->seedFormSDocumentsIfRenewal($form->fresh(), $request->form_name);

            $masterApplicationId = $this->resolveFormSMasterApplicationId($form, $request->form_name);

            if ($this->shouldSnapshotChildDocuments($form, $request->form_name ?? null)) {
                $this->persistChildEducationSnapshot($request, $form, $loginId, $request->form_name ?? null);
            } elseif ($request->has('educational_level')) {
                foreach ($request->educational_level as $key => $level) {
                    $levelName = $level ?? null;
                    $institute = $request->institute_name[$key] ?? null;
                    $monthRaw = $request->month_of_passing[$key] ?? null;
                    $month = null;
                    if ($monthRaw !== null && $monthRaw !== '') {
                        $monthInt = (int) trim((string) $monthRaw);
                        $month = ($monthInt >= 1 && $monthInt <= 12) ? $monthInt : null;
                    }
                    $year = $request->year_of_passing[$key] ?? null;
                    $certificateNo = $request->certificate_no[$key] ?? null;

                    $removed = isset($request->removed_document[$key]) && $request->removed_document[$key] == '1';
                    $eduId = $request->edu_id[$key] ?? null;
                    $upsertAttrs = [
                        'login_id' => $loginId,
                        'application_id' => $masterApplicationId,
                        'educational_level' => $levelName,
                    ];
                    $existingEducation = $eduId
                        ? $this->formSDocumentHandler()->resolveMasterEducation($form, (int) $eduId, $levelName)
                        : CC_Education::where($upsertAttrs)->first();

                    $docResolution = $this->resolveEducationDocumentForSave(
                        $request,
                        $key,
                        $form,
                        $request->form_name,
                        $existingEducation,
                        $removed
                    );
                    $finalDoc = $docResolution['path'];
                    $pendingEduFile = $docResolution['pending_file'];

                    $hasAnyData = ! empty($levelName) || ! empty($institute) || ! empty($month) || ! empty($year)
                        || ! empty($certificateNo) || ! empty($finalDoc) || $pendingEduFile;
                    if (! $hasAnyData) {
                        continue;
                    }

                    $education = CC_Education::updateOrCreate(
                        $upsertAttrs,
                        [
                            'institute_name' => $institute,
                            'month_passing' => $month,
                            'year_of_passing' => $year,
                            'certificate_no' => $certificateNo,
                            'upload_document' => $finalDoc ?? $existingEducation?->upload_document,
                        ]
                    );

                    if ($pendingEduFile) {
                        $approvedPath = $this->applyPendingFormSEducationUpload(
                            $request,
                            $key,
                            $form,
                            $education,
                            $pendingEduFile
                        );
                        // Pending renewal replacements must not overwrite the NEW master path.
                        if ($approvedPath !== null
                            && trim((string) $approvedPath) !== trim((string) ($education->upload_document ?? ''))
                        ) {
                            $education->update(['upload_document' => $approvedPath]);
                        }
                    }
                }
            }

            // -------------------------
            // Work experience (renewal / competency)
            // -------------------------
            $this->persistWorkExperienceUpdateOrCreate(
                $request,
                $loginId,
                $applicationId,
                $request->form_name ?? null,
                $form
            );


            $this->saveCompetencyProofDocuments($request, $form, $request->form_name ?? null);



            DB::commit();

            return response()->json([
                'status'         => 'success',
                'message'        => $action === 'draft' ? 'Draft saved successfully!' : 'Form submitted successfully!',
                'application_id' => $applicationId,
                'applicantName'  => $form->applicant_name,
                'form_name'      => $form->form_name,
                'licence_name'   => $type_of_apps->licence_name,
                'date_apps'      => Carbon::parse($this->dbNow)->format('d-m-Y'),
                'amount'         => (float) ($request->amount ?? 0),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->formErrorResponse($e);
        }
    }





public function update(Request $request, $id)
    {
        if ($dispatched = $this->dispatchFormWIfNeeded($request, 'updateApplication', $id)) {
            return $dispatched;
        }

        if ($reject = $this->bindAuthenticatedApplicant($request)) {
            return $reject;
        }
        if ($reject = $this->rejectIfApplicationNotOwned($id)) {
            return $reject;
        }

        if ($this->isCompetencyForm($request->form_name ?? null) && $request->filled('pancard')) {
            $request->merge([
                'pancard' => strtoupper(preg_replace('/\s+/', '', $request->pancard)),
            ]);
        }

        $this->pruneHiddenFormSCurrentSectionLegacyRows($request);
        SelfEmployedWorkRows::normaliseRequest($request);
        $this->fillBoardMemberExperienceYearPlaceholders($request);
        $this->prepareFormPRequest($request);
        $this->prepareFormSApplicantInput($request);

        $applicationId = $id;
        $existingForm = CC_Forms_Meta::findByApplicationId($applicationId);
        $masterApplicationId = $existingForm
            ? $this->resolveFormSMasterApplicationId($existingForm, $request->form_name ?? null)
            : $applicationId;
        $proofService = $this->proofDocumentService();
        $existingPhoto = $proofService->loadPhotoForView($masterApplicationId);

        if (!$existingForm && $applicationId) {
            return response()->json(['status' => 'error', 'message' => 'Draft not found!'], 404);
        }
        // Returned (QU) renewal (the Form P returned submit comes through here): old rows stay locked on save.
        $this->markReturnedRenewalSave($request, $existingForm);

        $uploadPhotoRule = (! $existingPhoto || empty($existingPhoto->upload_path))
            ? 'image|mimes:jpg,jpeg,png|max:50'
            : 'nullable|image|mimes:jpg,jpeg,png|max:50';

        // Signature is optional on edit; existing signature is kept if no new file
        $uploadSignRule = 'nullable|image|mimes:jpg,jpeg,png|max:50';

            $request->validate([
                'login_id'           => 'nullable|string',
                'applicant_name'     => 'nullable|string|max:255',
                'fathers_name'       => 'nullable|string|max:255',
                'applicant_email'    => $this->applicantEmailValidationRule(false, $request->form_name),
                'applicants_address' => 'nullable|string|max:500',
                'd_o_b'              => array_merge(['nullable', 'date'], $this->dobMinYearRule($request->form_name)),
                'age'                => 'integer|min:18|max:100',
                'previously_number'  => 'nullable|string',
                'previously_date'    => 'nullable|date',
                'previously_valid_to' => 'nullable|date',
                'previously_issue_date' => 'nullable|date',
                'previously_valid_from' => 'nullable|date',
                'certificate_date'   => 'nullable|date',
                'certificate_valid_to' => 'nullable|date',
                'certificate_issue_date' => 'nullable|date',
                'certificate_valid_from' => 'nullable|date',
                'wireman_details'    => 'nullable|string|max:255',
                'form_name'          => 'nullable|string|max:2',
                'license_name'       => 'nullable|string|max:2',
                'form_id'            => 'nullable|integer',
                // 'amount'             => 'nullable|numeric|min:0',
                'educational_level'    => 'nullable|array|min:1',
                // Same qualification list as the New flow (store / draft_update) for Form S.
                'educational_level.*'  => ($request->form_name === 'S')
                    ? 'nullable|string|in:DEE,BEE,MEE,AMIE,EXS|max:50'
                    : 'nullable|string|max:50',
                'institute_name'       => 'nullable|array|min:1',
                'institute_name.*'     => 'nullable|string|max:80',
                'month_of_passing'     => 'nullable|array',
                'month_of_passing.*'   => 'nullable|in:01,02,03,04,05,06,07,08,09,10,11,12,1,2,3,4,5,6,7,8,9,10,11,12',
                'year_of_passing'      => 'nullable|array|min:1',
                'year_of_passing.*'    => 'nullable',
                'certificate_no'       => 'nullable|array|min:1',
                'certificate_no.*'     => 'nullable|string|max:20',
                'competency_certificate_no' => 'nullable|string|max:80',
                'upload_photo'   => $uploadPhotoRule,
                'upload_sign'    => $uploadSignRule,

                'education_document.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',

                'work_document'        => 'nullable|array',
                'work_document.*'      => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:200',
            ],[

            // education arrays
            'education_document.*'    => 'Educational document size permitted only 5 KB to 200 KB.',
            'work_document.*.max'    => 'Experience document size permitted only 5 KB to 200 KB.',
            'educational_level.*.string'    => 'Educational level must be a valid string.',
            'educational_level.*.max'       => 'Educational level may not be greater than 50 characters.',
            'institute_name.*.string'       => 'Institute name must be a valid string.',
            'institute_name.*.max'          => 'Institute name may not be greater than 80 characters.',
            'month_of_passing.*.in'         => 'Month of passing must be a valid month.',
            'certificate_no.*.string'       => 'Certificate No must be a valid text value.',
            'certificate_no.*.max'          => 'Certificate No may not be greater than 20 characters.',
            // work experience arrays
            'work_level.*.string'           => 'Work level must be a valid string.',
            'work_level.*.max'              => 'Work level may not be greater than 80 characters.',
            'experience.*.numeric'          => 'Experience must be a valid number.',
            'experience.*.min'              => 'Experience cannot be negative.',
            'experience.*.max'              => 'Experience may not exceed 50 years.',
            'designation.*.string'          => 'Designation must be a valid string.',
            'designation.*.max'             => 'Designation may not be greater than 80 characters.',
            'educational_level.*.in'        => 'For FORM S, only Diploma (EE), B.E (EE), M.E (EE), A pass in AMIE or Ex Serviceman options are allowed.',
        ]);
        $this->assertFormPInstituteDates($request, true);

        $action = strtolower(trim((string) $request->input('form_action', '')));
        // Stored appl_type wins over the posted one (same order as formSApplTypeForRequest).
        $applTypeForStatus = strtoupper(trim((string) ($existingForm?->appl_type ?? '')));
        if ($applTypeForStatus === '') {
            $applTypeForStatus = strtoupper(trim((string) ($request->appl_type ?? '')));
        }
        // Final submit for fee-exempt digitisation/alteration. An explicit draft stays a draft.
        if (in_array($applTypeForStatus, ['D', 'A'], true) && $action !== 'draft') {
            $action = 'submit';
        }

        $isDraftSave = $this->isGenuineDraftSave($request, $action, $applTypeForStatus);
        if ($reject = $this->rejectIfFormWDigitizationProofMissing($request, ! $isDraftSave, $applTypeForStatus, $masterApplicationId, $applicationId)) {
            return $reject;
        }
        $this->validateCertificateNumbersAndAddress($request, ! $isDraftSave);

        // Same guards as the New flow on the final submit of a New (edit) or Digitisation application:
        // Form S minimum 2 years of experience above 650V. Alteration / renewal are not changed here.
        if (! $isDraftSave
            && ($request->form_name ?? '') === 'S'
            && in_array($applTypeForStatus, ['N', 'D'], true)
        ) {
            $experienceGuard = Validator::make([], []);
            $experienceGuard->after(function ($validator) use ($request) {
                $this->validateFormSWorkExperienceMinimumYears($request, $validator);
            });
            $experienceGuard->validate();
        }

        // if ($reject = $this->rejectIfFormSSubmitInvalid($request, $action)) {
        //     return $reject;
        // }
        if ($reject = $this->rejectIfFormSBoardMeetingMismatch($request, $action)) {
            return $reject;
        }
        if ($reject = $this->rejectIfFormSChronologyInvalid($request, $action)) {
            return $reject;
        }
        // Digitisation: captured certificate row must belong to this applicant; contractor check on submit.
        // Form P keeps its own capture guard (FormPController::rejectIfFormPDigitizationCaptureMissing).
        if (! FormPSchema::isFormP($request->form_name ?? '')
            && ($reject = $this->rejectIfCompetencyDigitizationInvalid($request, $action, $id))
        ) {
            return $reject;
        }
        $loginId = $request->login_id;

        DB::beginTransaction();

        try {


            $appl_type = $request->appl_type ?? '';
            $form = ($found = CC_Forms_Meta::findByApplicationId($id)) && strtoupper((string) ($found->appl_type ?? '')) === strtoupper((string) $appl_type)
                ? $found
                : null;

            if ($form) {
                $applicationId = $form->application_id;
            } else {

                $metaService = app(CompetencyMetaService::class);
                $lastApplication = $metaService->latestApplicationId();
                if ($lastApplication) {
                    $lastNumber = (int) substr($lastApplication, -7);
                    $applicationId = $request->form_name . $request->license_name . date('y') . str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);
                } else {
                    $applicationId = $request->form_name . $request->license_name . date('y') . '1111111';
                }
            }

            $issuedCertificateNo = $this->resolveIssuedCertificateNoForRenewal(
                $request,
                $form,
                trim((string) ($form?->old_application ?? $id ?? '')),
                $request->form_name ?? null
            );
            $certificateFields = $this->competencyCertificateFieldsForSave($request, $form);
            $parentForQc = trim((string) ($form?->old_application ?? ''));
            if ($parentForQc === '' && ! $form) {
                $parentForQc = trim((string) $id);
            }
            if ($parentForQc === (string) $applicationId) {
                $parentForQc = '';
            }
            $qcFlags = $parentForQc !== ''
                ? app(CompetencyQcQscService::class)->inheritedFlags($parentForQc)
                : ['qc' => 0, 'qsc' => 0];
            if ($form) {
                $qcFlags = app(CompetencyQcQscService::class)->mergeFlags($form, $qcFlags);
            }
            $existingAppStatus = strtoupper(trim((string) ($form?->app_status ?? '')));
            $appStatusOnSave = 'P';
            if ($action === 'draft' && (in_array($applTypeForStatus, ['D', 'A'], true) || FormPSchema::isFormP($request->form_name ?? ''))) {
                $appStatusOnSave = in_array($existingAppStatus, ['P', 'A', 'F', 'RF', 'QU', 'RE', 'C'], true)
                    ? $existingAppStatus
                    : 'D';
            }
            $paymentStatusOnSave = $this->resolveCompetencyPaymentStatusOnSave(
                (string) ($action ?? 'draft'),
                $appl_type,
                $form?->payment_status,
                $request
            );
            // Form P: an unpaid save (draft or submit) stays / goes back to D until the payment succeeds,
            // including rows left as P by the old initiate(); other statuses (RE, QU, F, ...) are kept.
            $appStatusOnSave = $this->formPAppStatusOnSave(
                $request->form_name ?? $form?->form_name ?? '',
                $form?->app_status,
                $paymentStatusOnSave,
                $appStatusOnSave
            );
            $renewalPayload = array_merge([
                    'login_id'           => $loginId,
                    'applicant_name'     => $request->applicant_name ?? $request->Applicant_Name,
                    'fathers_name'       => $request->fathers_name ?? $request->Fathers_Name,
                    'applicant_email'    => $request->input('applicant_email'),
                    'applicant_address'  => $this->resolveApplicantAddress($request, $form),
                    'd_o_b'              => $this->calendarDateYmd($request->d_o_b ?? $request->dob ?? $form?->d_o_b),
                    'age'                => $request->age,
                    'app_status'         => $appStatusOnSave,
                    'form_name'          => $request->form_name,
                    'form_id'            => $request->form_id,
                    'certificate_name'   => $request->license_name ?? $request->certificate_name ?? $form?->certificate_name,
                    'certificate_no'     => $issuedCertificateNo ?? $form?->certificate_no,
                    'appl_type'          => $appl_type,
                    'old_application'    => $parentForQc !== '' ? $parentForQc : ($form?->old_application ?: null),
                    'payment_status'     => $paymentStatusOnSave,
                    'submitted_date'     => $this->dbNow,
                    'updated_at'         => $this->dbNow,
            ],
                $this->applicantAddressPartsForSave($request, $request->form_name ?? $form?->form_name),
                $certificateFields,
                $qcFlags
            );


            $renewal_form = CC_Forms_Meta::updateOrCreateByApplicationId(
                $applicationId,
                $renewalPayload,
                (string) ($request->form_name ?? 'S')
            );

            $applicationId = $renewal_form->application_id;
            $this->persistFormPMetaExtras((string) $applicationId, $request);

            $form_details = MstLicence::where('status', 1)
            ->select('*')
            ->get()
            ->toArray();
            $form_category = LicenceCategory::where('status', 1)
            ->select('*')
            ->get()
            ->toArray();

            $current_form = collect($form_details)->firstWhere('cert_licence_code', $renewal_form->certificate_name);
            $category_type = collect($form_category)->firstWhere('id', $current_form['category_id']);

            $licence_details['licence_name'] = $current_form['licence_name'];

            $licence_details['category_name'] = $category_type['category_name'];
            $licence_details['form_type'] = $renewal_form->appl_type;

            $this->seedFormSDocumentsIfRenewal($renewal_form->fresh(), $request->form_name);

            $masterApplicationId = $this->resolveFormSMasterApplicationId($renewal_form, $request->form_name);

            // Update Education Records
            if ($this->shouldSnapshotChildDocuments($renewal_form, $request->form_name ?? null)) {
                $this->persistChildEducationSnapshot($request, $renewal_form, $loginId, $request->form_name ?? null);
            } elseif ($request->has('educational_level')) {
                $lastEdu = CC_Education::whereNotNull('edu_id')->latest('edu_id')->value('edu_id');

                foreach ($request->educational_level as $key => $level) {
                    $levelName  = $level ?? null;
                    $institute  = $request->institute_name[$key] ?? null;
                    $year       = $request->year_of_passing[$key] ?? null;
                    $certificateNo = $request->certificate_no[$key] ?? null;

                    // Normalize month_of_passing: trim, accept "01"-"12" or "1"-"12",
                    // map to int 1-12, otherwise treat as missing.
                    $monthRaw = $request->month_of_passing[$key] ?? null;
                    $monthVal = null;
                    if ($monthRaw !== null && $monthRaw !== '') {
                        $m = (int) ltrim((string) $monthRaw, '0');
                        if ($m >= 1 && $m <= 12) {
                            $monthVal = $m;
                        }
                    }

                    $removed = isset($request->removed_document[$key]) && $request->removed_document[$key] == '1';
                    $existingEdu = CC_Education::where([
                        'login_id'          => $loginId,
                        'application_id'    => $masterApplicationId,
                        'educational_level' => $levelName,
                    ])->first();

                    $docResolution = $this->resolveEducationDocumentForSave(
                        $request,
                        $key,
                        $renewal_form,
                        $request->form_name,
                        $existingEdu,
                        $removed
                    );
                    $finalDoc = $docResolution['path'];
                    $pendingEduFile = $docResolution['pending_file'];

                    // skip only if EVERYTHING is empty (avoid junk rows)
                    $hasAnyData = !empty($levelName) || !empty($institute) || !empty($year)
                        || !empty($certificateNo) || !empty($finalDoc) || $monthVal !== null || $pendingEduFile;
                    if (!$hasAnyData) continue;


                    $monthToSave = $monthVal !== null
                        ? $monthVal
                        : ($existingEdu ? $existingEdu->month_passing : null);

                    $education = CC_Education::updateOrCreate(
                        [
                            'login_id'          => $loginId,
                            'application_id'    => $masterApplicationId,
                            'educational_level' => $levelName,
                        ],
                        [
                            'institute_name'    => $institute,
                            'month_passing'     => $monthToSave,
                            'year_of_passing'   => $year,
                            'certificate_no'    => $certificateNo,
                            'upload_document'   => $finalDoc ?? $existingEdu?->upload_document
                        ]
                    );

                    if ($pendingEduFile) {
                        $approvedPath = $this->applyPendingFormSEducationUpload(
                            $request,
                            $key,
                            $renewal_form,
                            $education,
                            $pendingEduFile
                        );
                        if ($approvedPath !== null
                            && trim((string) $approvedPath) !== trim((string) ($education->upload_document ?? ''))
                        ) {
                            $education->update(['upload_document' => $approvedPath]);
                        }
                    }
                }
            }

            $this->persistWorkExperienceUpdateOrCreate(
                $request,
                $loginId,
                $applicationId,
                $request->form_name ?? null,
                $renewal_form
            );

            $this->saveCompetencyProofDocuments($request, $renewal_form, $request->form_name ?? null);

            $this->linkCcDigitizationIfNeeded($request, $applicationId, $loginId);
            $this->syncInheritedQcQscOntoForm($renewal_form->fresh(), $request);

            // Process Payment for update
            DB::commit();


            // dd($digization_number); exit;

             if ($appl_type == 'D') {


//                 $digization_number = DB::table('tnelb_cc_digitization')->where('application_id', $applicationId )->first();
// // dd($digization_number); exit;
//                 $ccnumber = $digization_number->cc_number;
//                 $fissue = $digization_number->fissue;
//                 $from_date = $digization_number->from_date;
//                 $to_date = $digization_number->to_date;

                return response()->json([
                    'status' => 'success',
                    'message' => 'Form submitted successfully!',
                    'application_id' => $applicationId,
                    'applicantName' => $renewal_form->applicant_name,
                    'form_name'    => $renewal_form->form_name,
                    'licence_name' => $licence_details['licence_name'],
                    'type_of_apps' => $licence_details['category_name'],
                    'form_type'    => $this->competencyFormTypeLabel($licence_details['form_type']),
                    'date_apps'    => Carbon::parse($this->dbNow)->format('d-m-Y'),

                    // 'ccnumber'   => $ccnumber,
                    // 'fissue'    => Carbon::parse($fissue)->format('d-m-Y'),
                    // 'from_date'    => Carbon::parse($from_date)->format('d-m-Y'),
                    // 'to_date'    => Carbon::parse($to_date)->format('d-m-Y'),

                ]);
             } else {
                  return response()->json([
                    'status' => 'success',
                    'message' => 'Form submitted successfully!',
                    'application_id' => $applicationId,
                    'applicantName' => $renewal_form->applicant_name,
                    'form_name'    => $renewal_form->form_name,
                    'licence_name' => $licence_details['licence_name'],
                    'type_of_apps' => $licence_details['category_name'],
                    'form_type'    => $this->competencyFormTypeLabel($licence_details['form_type']),
                    'date_apps'    => Carbon::parse($this->dbNow)->format('d-m-Y')
                ]);
             }
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->formErrorResponse($e);
        }
    }

    private function storeEducationDocument($file, $loginId, $eduSerial, $applicationId)
    {
        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('education', $filename, 'public');

        if (Schema::hasTable('mst_documents')) {
            DB::table('mst_documents')->insert([
            'login_id' => $loginId,
            'education_serial' => $eduSerial,
            'experience_serial' => null,
            'education_doc' => $filePath,
            'experience_doc' => null,
            'upload_photo' => null,
            'upload_sign' => null,
            'application_id' => $applicationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        }
    }

    private function storeWorkDocument($file, $loginId, $expSerial, $applicationId)
    {
        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('work_experience', $filename, 'public');

        if (Schema::hasTable('mst_documents')) {
            DB::table('mst_documents')->insert([
            'login_id' => $loginId,
            'education_serial' => null,
            'experience_serial' => $expSerial,
            'education_doc' => null,
            'experience_doc' => $filePath,
            'upload_photo' => null,
            'upload_sign' => null,
            'application_id' => $applicationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        }
    }

    private function storePhotoDocument($file, $loginId, $applicationId)
    {
        $filename = 'user' . $applicationId . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('attached_documents', $filename, 'public');

        if (Schema::hasTable('mst_documents')) {
            DB::table('mst_documents')->insert([
            'login_id' => $loginId,
            'education_serial' => null,
            'experience_serial' => null,
            'education_doc' => null,
            'experience_doc' => null,
            'upload_photo' => $filePath,
            'upload_sign' => null,
            'application_id' => $applicationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        }
    }

    private function storeSignatureDocument($file, $loginId, $applicationId)
    {
        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('attached_documents', $filename, 'public');

        if (Schema::hasTable('mst_documents')) {
            DB::table('mst_documents')->insert([
            'login_id' => $loginId,
            'education_serial' => null,
            'experience_serial' => null,
            'education_doc' => null,
            'experience_doc' => null,
            'upload_photo' => null,
            'upload_sign' => $filePath,
            'application_id' => $applicationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        }
    }

    public function showEncryptedDocument(Request $request, $type, $filename = null)
    {
        $filename = $request->query('file') ?: $filename;

        return $this->streamIdentityProofFile((string) $type, (string) $filename);
    }

    private function streamIdentityProofFile(string $type, string $filename)
    {
        $allowedTypes = ['aadhaar', 'pan'];

        if (! in_array($type, $allowedTypes, true)) {
            abort(400, 'Invalid document type.');
        }

        $filename = trim(str_replace('\\', '/', urldecode($filename)));
        if ($filename === '' || str_contains($filename, '..')) {
            abort(404, 'File not found.');
        }

        $candidates = [$filename, basename($filename)];
        if (preg_match('/\.pdf$/i', $filename)) {
            $binPath = (string) preg_replace('/\.pdf$/i', '.bin', $filename);
            $candidates[] = $binPath;
            $candidates[] = basename($binPath);
        } elseif (preg_match('/\.bin$/i', $filename)) {
            $pdfPath = (string) preg_replace('/\.bin$/i', '.pdf', $filename);
            $candidates[] = $pdfPath;
            $candidates[] = basename($pdfPath);
        }

        foreach (['FORM_P', 'FORM_S', 'FORM_W', 'FORM_WH'] as $formFolder) {
            foreach (['NEW', 'RENEWAL', 'ALTERATION', 'DIGITISATION'] as $stage) {
                foreach ([$filename, basename($filename)] as $name) {
                    $name = basename((string) $name);
                    if ($name === '') {
                        continue;
                    }
                    $candidates[] = $formFolder.'/'.$stage.'/PROOF/'.$name;
                    if (preg_match('/\.pdf$/i', $name)) {
                        $candidates[] = $formFolder.'/'.$stage.'/PROOF/'.preg_replace('/\.pdf$/i', '.bin', $name);
                    } elseif (preg_match('/\.bin$/i', $name)) {
                        $candidates[] = $formFolder.'/'.$stage.'/PROOF/'.preg_replace('/\.bin$/i', '.pdf', $name);
                    }
                }
            }
        }

        $storage = app(DocumentStorageService::class);
        $crypt = app(SensitiveProofCryptService::class);

        foreach (array_unique(array_filter($candidates)) as $relative) {
            $resolved = $storage->resolveExistingPath($relative);
            if ($resolved !== null) {
                return $storage->download(
                    $resolved,
                    $crypt->displayFileNameForProofDocument(basename($resolved))
                );
            }
        }

        foreach (array_unique(array_filter($candidates)) as $relative) {
            $legacyPath = storage_path('app/private_documents/' . basename((string) $relative));
            if (is_file($legacyPath)) {
                return $this->streamLegacyEncryptedProof(
                    $legacyPath,
                    $crypt->displayFileNameForProofDocument(basename((string) $relative))
                );
            }

            $publicPath = public_path(ltrim((string) $relative, '/'));
            if (is_file($publicPath)) {
                return response()->file($publicPath);
            }
        }

        abort(404, 'File not found.');
    }

    protected function streamLegacyEncryptedProof(string $absolutePath, string $downloadName)
    {
        $encrypted = file_get_contents($absolutePath);
        if ($encrypted === false || $encrypted === '') {
            abort(404, 'File not found.');
        }

        try {
            $decrypted = Crypt::decrypt($encrypted);
        } catch (\Throwable $e) {
            abort(500, 'Could not decrypt file.');
        }

        $crypt = app(SensitiveProofCryptService::class);

        return $crypt->browserInlineResponse($decrypted, $downloadName);
    }


    /**
     * AJAX: upload a single work PDF for competency forms (legacy public path).
     * Education certificates use versioned storage on form save — not this endpoint.
     */
    public function uploadCompetencyRowDocument(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'document' => 'required|file|mimes:pdf|min:5|max:200',
            'kind'     => 'required|in:education,work',
            'login_id' => 'required|string',
        ]);

        if ($request->kind === 'education') {
            return response()->json([
                'success' => false,
                'message' => 'Education certificates are stored through the application save flow. Attach the file and save or submit the form.',
            ], 422);
        }

        if ((string) Auth::user()->login_id !== (string) $request->login_id) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $dir = 'work_experience';
        $file = $request->file('document');
        $filename = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
        $file->move(public_path($dir), $filename);
        $path = $dir.'/'.$filename;

        return response()->json([
            'success' => true,
            'path'    => $path,
        ]);
    }

    /**
     * Ensure a pre-uploaded relative path points to a real file under the expected folder.
     */
    private function isValidCompetencyAjaxDocPath(?string $path, string $kind): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        if ($kind === 'education') {
            if ($this->hasValidCompetencyEducationDocFormat($path)) {
                return Storage::disk(config('document_versioning.disk', 'private_documents'))->exists($path);
            }

            return CC_Doc_Log::query()
                ->where(function ($query) use ($path) {
                    $query->where('file_path', $path)
                        ->orWhere('old_file_path', $path);
                })
                ->where('module_type', 'education')
                ->exists();
        }

        if (str_starts_with($path, 'FORM_')) {
            return Storage::disk(config('document_versioning.disk', 'private_documents'))
                ->exists($path);
        }

        if (! $this->hasValidCompetencyAjaxDocFormat($path, $kind)) {
            return false;
        }

        return is_file(public_path($path));
    }

    private function hasValidCompetencyEducationDocFormat(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        return (bool) preg_match('#^FORM_[A-Z]+/#', $path);
    }

    /**
     * Validate just the format of a pre-uploaded relative path (folder prefix + filename
     * shape) WITHOUT checking that the file physically exists on disk. Used to tell apart
     * a malformed/forged reference from a previously valid path whose file was lost.
     */
    private function hasValidCompetencyAjaxDocFormat(?string $path, string $kind): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        if ($kind === 'education') {
            return $this->hasValidCompetencyEducationDocFormat($path);
        }

        if (str_starts_with($path, 'FORM_')) {
            return (bool) preg_match('/^[a-zA-Z0-9_\/.\-]+$/', $path);
        }

        $prefix = 'work_experience/';
        if (! str_starts_with($path, $prefix)) {
            return false;
        }
        $base = basename($path);
        if ($base === '' || $base === '.' || $base === '..') {
            return false;
        }
        if (! preg_match('/^[a-zA-Z0-9_.-]+$/', $base)) {
            return false;
        }

        return true;
    }

    /**
     * Resolve the renewal draft row for draft_renewal_submit.
     *
     * Preview & Proceed posts the parent/issued application id (N/D) from the renew form.
     * Only treating appl_type=R as updatable caused a NEW RSC… id on every Preview → Back cycle.
     * Reuse an unpaid/open R draft for the same parent + login when present.
     *
     * @return array{form: ?CC_CompetencyMeta, application_id: ?string, parent_application_id: ?string}
     */
    private function resolveRenewalDraftFormForSubmit(
        string $routeApplicationId,
        string $loginId,
        ?string $formName = null
    ): array {
        $routeApplicationId = trim($routeApplicationId);
        $loginId = trim($loginId);
        $empty = [
            'form' => null,
            'application_id' => null,
            'parent_application_id' => null,
        ];
        if ($routeApplicationId === '') {
            return $empty;
        }

        $found = CC_Forms_Meta::findByApplicationId($routeApplicationId, $formName);
        $applType = strtoupper(trim((string) ($found->appl_type ?? '')));

        if ($found && $applType === 'R') {
            if ($loginId !== '' && (string) ($found->login_id ?? '') !== $loginId) {
                return $empty;
            }
            if ($this->isCompetencyRenewalDraftOpen($found)) {
                return [
                    'form' => $found,
                    'application_id' => (string) $found->application_id,
                    'parent_application_id' => trim((string) ($found->old_application ?? '')) ?: null,
                ];
            }

            /* Next renewal belongs to this renewal, not to the alteration it replaced. */
            return [
                'form' => null,
                'application_id' => null,
                'parent_application_id' => (string) $found->application_id,
            ];
        }

        // Keep the application the user opened. masterApplication() walks up to the
        // previous alteration, which stored the renewal on the older certificate row.
        $parentApplicationId = $routeApplicationId;
        if ($found && $applType !== 'R') {
            $parentApplicationId = (string) $found->application_id;
        }

        $latestRenewal = $this->findLatestFamilyRenewal($parentApplicationId, $loginId, $formName);
        if ($latestRenewal && ! $this->renewalIsClosed($latestRenewal)) {
            $latestParent = trim((string) ($latestRenewal->old_application ?? '')) ?: $parentApplicationId;
            if ($this->isCompetencyRenewalDraftOpen($latestRenewal)) {
                return [
                    'form' => $latestRenewal,
                    'application_id' => (string) $latestRenewal->application_id,
                    'parent_application_id' => $latestParent,
                ];
            }

            $latestStatus = strtoupper(trim((string) ($latestRenewal->app_status ?? '')));
            $latestApproved = in_array($latestStatus, ['A', 'APPROVED'], true);
            if (! $latestApproved || $parentApplicationId !== (string) $latestRenewal->application_id) {
                return [
                    'form' => $latestRenewal,
                    'application_id' => (string) $latestRenewal->application_id,
                    'parent_application_id' => $latestParent,
                    'already_submitted' => true,
                ];
            }
        }

        $existingDraft = $this->findOpenCompetencyRenewalDraft(
            $parentApplicationId,
            $loginId,
            $formName
        );
        if ($existingDraft) {
            return [
                'form' => $existingDraft,
                'application_id' => (string) $existingDraft->application_id,
                'parent_application_id' => $parentApplicationId,
            ];
        }

        return [
            'form' => null,
            'application_id' => null,
            'parent_application_id' => $parentApplicationId,
        ];
    }

    private function isCompetencyRenewalDraftOpen(CC_CompetencyMeta $form): bool
    {
        $pay = strtoupper(trim((string) ($form->payment_status ?? '')));
        if (in_array($pay, ['Y', 'B', 'SUCCESS', 'PAID', 'S', 'PAYMENT'], true)) {
            return false;
        }

        $status = strtoupper(trim((string) ($form->app_status ?? '')));
        if (in_array($status, ['A', 'APPROVED', 'C', 'CANCELLED', 'R', 'REJECTED'], true)) {
            return false;
        }

        return true;
    }

    public function renewalAlreadyInProgress(string $applicationId, string $loginId): bool
    {
        $renewal = $this->findLatestFamilyRenewal($applicationId, $loginId, null);
        if (! $renewal || $this->isCompetencyRenewalDraftOpen($renewal) || $this->renewalIsClosed($renewal)) {
            return false;
        }

        $status = strtoupper(trim((string) ($renewal->app_status ?? '')));
        if (in_array($status, ['A', 'APPROVED'], true)) {
            return trim($applicationId) !== (string) $renewal->application_id;
        }

        return true;
    }

    private function renewalIsClosed(CC_CompetencyMeta $renewal): bool
    {
        $status = strtoupper(trim((string) ($renewal->app_status ?? '')));

        return in_array($status, ['C', 'CANCELLED', 'RJ', 'RE', 'R', 'REJECTED'], true);
    }

    private function findLatestFamilyRenewal(
        string $applicationId,
        string $loginId,
        ?string $formName
    ): ?CC_CompetencyMeta {
        $loginId = trim($loginId);
        if ($loginId === '') {
            return null;
        }

        $metaService = app(CompetencyMetaService::class);
        $root = $this->renewalChainRootId($applicationId);
        if ($root === '') {
            return null;
        }

        $seen = [];
        $queue = [$root];
        $latest = null;
        $latestSort = -1;

        while ($queue !== []) {
            $current = array_shift($queue);
            if ($current === '' || isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;

            foreach ($metaService->allMetaTables() as $table) {
                $children = DB::table($table)
                    ->where('old_application', $current)
                    ->orderByDesc('app_id')
                    ->get(['application_id', 'appl_type', 'app_id', 'login_id', 'form_name', 'app_status', 'payment_status']);

                foreach ($children as $child) {
                    $childId = trim((string) ($child->application_id ?? ''));
                    if ($childId === '' || isset($seen[$childId])) {
                        continue;
                    }
                    $queue[] = $childId;

                    if (strtoupper(trim((string) ($child->appl_type ?? ''))) !== 'R') {
                        continue;
                    }
                    if ((string) ($child->login_id ?? '') !== $loginId) {
                        continue;
                    }
                    if ($formName !== null && trim($formName) !== ''
                        && strtoupper(trim((string) ($child->form_name ?? ''))) !== strtoupper(trim($formName))
                    ) {
                        continue;
                    }

                    $sort = (int) ($child->app_id ?? 0);
                    if ($sort > $latestSort) {
                        $latestSort = $sort;
                        $latest = $metaService->findModel($childId, $formName);
                    }
                }
            }
        }

        return $latest;
    }

    private function renewalChainRootId(string $applicationId): string
    {
        $metaService = app(CompetencyMetaService::class);
        $current = trim($applicationId);
        $seen = [];

        while ($current !== '' && ! isset($seen[$current])) {
            $seen[$current] = true;
            $parent = trim((string) ($metaService->findModel($current)?->old_application ?? ''));
            if ($parent === '' || $parent === $current) {
                return $current;
            }
            $current = $parent;
        }

        return trim($applicationId);
    }

    private function findOpenCompetencyRenewalDraft(
        string $parentApplicationId,
        string $loginId,
        ?string $formName = null
    ): ?CC_CompetencyMeta {
        $parentApplicationId = trim($parentApplicationId);
        $loginId = trim($loginId);
        if ($parentApplicationId === '' || $loginId === '') {
            return null;
        }

        $metaService = app(CompetencyMetaService::class);
        foreach ($metaService->allMetaTables() as $table) {
            $query = DB::table($table)
                ->where('old_application', $parentApplicationId)
                ->whereRaw("UPPER(TRIM(COALESCE(appl_type, ''))) = 'R'")
                ->where('login_id', $loginId)
                ->orderByDesc('app_id');

            if ($formName !== null && trim((string) $formName) !== '') {
                $query->where('form_name', strtoupper(trim((string) $formName)));
            }

            foreach ($query->get() as $row) {
                $model = $metaService->findModel((string) ($row->application_id ?? ''), $formName);
                if ($model && $this->isCompetencyRenewalDraftOpen($model)) {
                    return $model;
                }
            }
        }

        return null;
    }

    private function generateCompetencyApplicationId(Request $request): string
    {
        $applType = $request->appl_type ?? '';
        $metaService = app(CompetencyMetaService::class);
        $lastApplication = $metaService->latestApplicationId();
        if ($lastApplication) {
            $lastNumber = (int) substr($lastApplication, -7);
            $next = str_pad($lastNumber + 1, 7, '0', STR_PAD_LEFT);
        } else {
            $next = '1111111';
        }

        $prefix = in_array($applType, ['R', 'D'], true) ? $applType : '';

        return $prefix . $request->form_name . $request->license_name . date('y') . $next;
    }

    private function resolveApplicantName(Request $request, ?CC_CompetencyMeta $existingForm = null): string
    {
        $name = trim((string) ($request->input('applicant_name', $request->input('Applicant_Name', ''))));
        if ($name !== '') {
            return $name;
        }

        if ($existingForm) {
            $existing = trim((string) ($existingForm->applicant_name ?? ''));
            if ($existing !== '') {
                return $existing;
            }
        }

        $user = Auth::user();
        if ($user) {
            $fromUser = trim(implode(' ', array_filter([
                $user->salutation ?? '',
                $user->first_name ?? '',
                $user->last_name ?? '',
            ])));
            if ($fromUser !== '') {
                return $fromUser;
            }
        }

        return 'Applicant';
    }


    /**
     * applicant_address is NOT NULL on cc_form_*_meta.
     * Empty request values become null via ConvertEmptyStringsToNull — coalesce to existing/user/''.
     */
    private function resolveApplicantAddress(Request $request, ?CC_CompetencyMeta $existingForm = null): string
    {
        foreach ([
            $request->input('applicants_address'),
            $request->input('applicant_address'),
            $existingForm?->applicant_address,
            Auth::user()->address ?? null,
        ] as $candidate) {
            $value = trim((string) ($candidate ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function resolveApplicantEmail(Request $request, ?CC_CompetencyMeta $existingForm = null): ?string
    {
        foreach ([
            $request->input('applicant_email'),
            $existingForm?->applicant_email,
            Auth::user()->email ?? null,
        ] as $candidate) {
            $value = trim((string) ($candidate ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function competencyFormTypeLabel(?string $applType): string
    {
        return match (strtoupper(trim((string) $applType))) {
            'N' => 'FRESH',
            'R' => 'RENEWAL',
            'D' => 'DIGITISATION',
            'A' => 'ALTERATION',
            default => strtoupper(trim((string) $applType)),
        };
    }

    /**
     * Digitisation (appl_type=D) must have a captured TEMP row before draft/submit.
     * Contractor vs work-row check runs on submit for S, W, and WH.
     */
    /**
     * Form W digitisation (appl_type D) final save: photo and signature are mandatory unless a proof is
     * already stored for the application. Drafts and every other form / appl_type are untouched.
     */
    private function rejectIfFormWDigitizationProofMissing(Request $request, bool $isFinalSave, $applType, ...$proofApplicationIds)
    {
        if (! $isFinalSave
            || ! FormWSchema::isFormW($request->form_name ?? '')
            || strtoupper(trim((string) $applType)) !== 'D'
        ) {
            return null;
        }

        $proofService = $this->proofDocumentService();
        $hasPhoto = $request->hasFile('upload_photo');
        $hasSign = $request->hasFile('upload_sign');
        foreach (array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $proofApplicationIds))) as $proofId) {
            if (! $hasPhoto) {
                $photo = $proofService->loadPhotoForView($proofId);
                $hasPhoto = $photo && competency_stored_file_exists($photo->upload_path ?? null);
            }
            if (! $hasSign) {
                $sign = $proofService->loadSignForView($proofId);
                $hasSign = $sign && competency_stored_file_exists($sign->uploaded_doc ?? null);
            }
        }

        $errors = [];
        if (! $hasPhoto) {
            $errors['upload_photo'] = ['Photo upload is required.'];
        }
        if (! $hasSign) {
            $errors['upload_sign'] = ['Signature upload is required.'];
        }
        if ($errors === []) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => reset($errors)[0],
            'errors' => $errors,
        ], 422);
    }

    private function rejectIfCompetencyDigitizationInvalid(Request $request, $action, $applicationId = null)
    {
        $applType = strtoupper(trim((string) ($request->appl_type ?? '')));
        if ($applType !== 'D') {
            return null;
        }

        $loginId = $this->resolveDigitizationLoginId($request, $request->login_id);
        $tempAppId = trim((string) $request->input('cc_digitization_temp_id', ''));
        $appId = trim((string) ($applicationId ?: $request->input('application_id', '')));

        $canSave = app(CcDigitizationLinkService::class)->assertCanSave(
            $tempAppId !== '' ? $tempAppId : null,
            $loginId,
            $appId !== '' ? $appId : null
        );

        if (! $canSave) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please complete digitisation certificate details before saving this application.',
            ], 422);
        }

        if ((string) $action === 'draft') {
            return null;
        }

        $contractorErr = $this->checkContractorExperience($request);
        if ($contractorErr !== null) {
            return response()->json(['status' => 'error', 'message' => $contractorErr], 422);
        }

        if (FormWHSchema::isFormWH($request->form_name ?? '')) {
            $errors = FormWHApplicantRules::firstIssueBeforeHelperExamErrors(
                $this->digitizationFirstIssueYmd($loginId, $tempAppId, $appId),
                (array) $request->input('educational_level', []),
                (array) $request->input('year_of_passing', [])
            );
            if ($errors !== []) {
                return response()->json(['status' => 'error', 'message' => reset($errors), 'errors' => $errors], 422);
            }
        }

        return null;
    }

    /**
     * Date of First Issue (Y-m-d) of the digitisation TEMP row for this application, else null.
     * Looks up the row linked by application_id first; when none is linked yet (assertCanSave
     * also accepts an unlinked TEMP row) falls back to the posted cc_digitization_temp_id,
     * mirroring CcDigitizationLinkService::linkToApplication()'s match.
     */
    private function digitizationFirstIssueYmd(?string $loginId, string $tempAppId, string $applicationId): ?string
    {
        $loginId = trim((string) $loginId);
        $tempAppId = trim($tempAppId);
        $applicationId = trim($applicationId);
        if ($loginId === '') {
            return null;
        }

        $row = null;
        if ($applicationId !== '') {
            $row = Tnelb_CC_Digitization::where('login_id', $loginId)
                ->where('application_id', $applicationId)
                ->orderByDesc('id')
                ->first();
        }

        if (! $row && $tempAppId !== '') {
            $row = Tnelb_CC_Digitization::where('login_id', $loginId)
                ->where('temp_app_id', $tempAppId)
                ->where(function ($q) use ($applicationId) {
                    $q->whereNull('application_id');
                    if ($applicationId !== '') {
                        $q->orWhere('application_id', $applicationId);
                    }
                })
                ->orderByDesc('id')
                ->first();
        }

        return $row ? CalendarDate::ymd($row->fissue) : null;
    }

    /**
     * Copy QC/QSC from a New/Digitised parent (or digitisation enrolment) onto
     * renewal and digitisation applications. Does not clear an existing 1.
     */
    private function syncInheritedQcQscOntoForm(?CC_CompetencyMeta $form, Request $request): void
    {
        if (! $form instanceof CC_CompetencyMeta) {
            return;
        }

        $applType = strtoupper(trim((string) ($form->appl_type ?? $request->appl_type ?? '')));
        if (! in_array($applType, ['R', 'D', 'A'], true)) {
            return;
        }

        $service = app(CompetencyQcQscService::class);
        if ($applType === 'D') {
            $flags = $service->flagsFromDigitization(
                (string) $form->application_id,
                $request->input('cc_digitization_temp_id'),
                (string) ($form->login_id ?? $request->login_id ?? '')
            );
        } else {
            $parentId = trim((string) (
                $form->old_application
                ?? $request->input('old_application')
                ?? $request->input('parent_application_id')
                ?? ''
            ));
            $flags = $parentId !== ''
                ? $service->inheritedFlags($parentId)
                : $service->inheritedFlagsFromMeta($form);
        }

        $merged = $service->mergeFlags($form, $flags);
        if ((int) ($form->qc ?? 0) === $merged['qc'] && (int) ($form->qsc ?? 0) === $merged['qsc']) {
            return;
        }

        $form->update([
            'qc' => $merged['qc'],
            'qsc' => $merged['qsc'],
            'updated_at' => $this->dbNow,
        ]);
    }

    private function linkCcDigitizationIfNeeded(Request $request, string $applicationId, string $loginId): void
    {
        if (($request->appl_type ?? '') !== 'D') {
            return;
        }

        $loginId = $this->resolveDigitizationLoginId($request, $loginId);
        if ($loginId === '') {
            return;
        }

        $linker = app(CcDigitizationLinkService::class);
        $tempAppId = $linker->resolveTempAppId(
            $request->input('cc_digitization_temp_id'),
            $loginId,
            $applicationId,
            $request->input('form_name')
        );

        $linker->linkToApplication($tempAppId, $applicationId, $loginId);
    }

    private function resolveDigitizationLoginId(Request $request, ?string $loginId = null): string
    {
        // The logged-in applicant always wins; a posted login_id is only a fallback for callers without a session.
        $authId = trim((string) (Auth::user()->login_id ?? ''));
        if ($authId !== '') {
            return $authId;
        }

        return trim((string) ($loginId ?? $request->input('login_id', '')));
    }

    /**
     * Applicant persist endpoints: the owner is the logged-in user. The posted login_id is overwritten so one
     * applicant cannot create or update rows under another applicant's login_id.
     */
    private function bindAuthenticatedApplicant(Request $request): ?JsonResponse
    {
        $loginId = trim((string) (Auth::user()->login_id ?? ''));
        if ($loginId === '') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 401);
        }

        // Date of birth comes only from the applicant's registration (tnelb_registers); a posted value is ignored.
        $registeredDob = TnelbRegister::dateOfBirthFor($loginId);
        if ($registeredDob === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Your date of birth is not available in your registration. Please update your registration profile before applying.',
            ], 422);
        }

        $request->merge(['login_id' => $loginId, 'd_o_b' => $registeredDob]);

        return null;
    }

    /**
     * 403 when the application id belongs to another applicant. An id that exists nowhere is let through:
     * the caller either creates a new application or returns its own "not found" response.
     */
    private function rejectIfApplicationNotOwned(mixed $applicationId): ?JsonResponse
    {
        $applicationId = trim((string) ($applicationId ?? ''));
        if ($applicationId === '' || $applicationId === '0') {
            return null;
        }

        $loginId = trim((string) (Auth::user()->login_id ?? ''));
        $owner = app(ApplicationOwnerResolver::class)->loginIdFor($applicationId);
        if ($owner !== null && $loginId !== '' && hash_equals($owner, $loginId)) {
            return null;
        }
        if ($owner === null && ! CC_Forms_Meta::existsByApplicationId($applicationId)) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => 'You can only edit your own application.',
        ], 403);
    }

    /**
     * Form S New / Digitisation input clean-up before validation:
     *  - fathers_name: words title-cased, spaces collapsed (same casing as custom.js toNameCase);
     *  - age: recomputed from d_o_b on the server, so the stored age never comes from the browser.
     * Renewal DRAFT only (draft_renewal_submit: renewalDraft + type R; never a returned renewal or a posted R):
     * the fields the renewal page shows read-only are taken
     * from the PARENT application, not from the request: applicant_name, age (when no d_o_b is posted), the Q8
     * previous Supervisor certificate number + dates and the Q9 wireman certificate number + dates (each only
     * when the parent has that number). PAN number / document are pinned in saveCompetencyProofDocuments().
     *
     * @param  array<string, mixed>  $guardOptions  formSGuardOptions (draft_renewal_submit passes type R + renewalDraft)
     */
    private function prepareFormSApplicantInput(Request $request, array $guardOptions = []): void
    {
        $postedFormName = $request->input('form_name');
        if (is_string($postedFormName) && FormPSchema::isFormP($postedFormName)) {
            $this->prepareFormPApplicantInput($request);

            return;
        }

        if (is_string($postedFormName)
            && (FormWSchema::isFormW($postedFormName) || FormWHSchema::isFormWH($postedFormName))) {
            $this->prepareFormWApplicantInput($request);
            return;
        }

        if (strtoupper(trim((string) $request->input('form_name', ''))) !== 'S') {
            return;
        }

        $merge = [];
        // Title-case only New / Digitisation (stored appl_type first, else posted). Alteration / renewal keep
        // the name exactly as recorded, and a name that was not posted is never touched.
        $applType = strtoupper(trim((string) ($this->formSApplTypeForRequest($request, $guardOptions) ?? '')));
        if (in_array($applType, ['N', 'D'], true) && $request->has('fathers_name')) {
            $merge['fathers_name'] = FormSApplicantRules::fathersName($request->input('fathers_name'));
        }

        $dobYmd = $this->calendarDateYmd(is_scalar($request->input('d_o_b')) ? $request->input('d_o_b') : null);
        $age = $dobYmd !== null ? FormSApplicantRules::ageOn($dobYmd, now()->toDateString()) : null;
        if ($age !== null && $age >= 0) {
            $merge['age'] = $age;
        }

        // Pin only on the renewal-DRAFT flow (draft_renewal_submit passes renewalDraft + type R). A returned
        // renewal (draft_update), store / update / draft_submit and a posted appl_type=R are never pinned.
        $isRenewal = ! empty($guardOptions['renewalDraft']) && $applType === 'R';
        $routeId = $isRenewal ? $this->currentApplicationIdFromRequest($request) : null;
        $parent = $routeId ? CC_Forms_Meta::findByApplicationId($routeId) : null;
        // An open renewal draft is pinned to the certificate it renews; any other row IS the parent.
        if ($parent instanceof CC_CompetencyMeta
            && strtoupper(trim((string) ($parent->appl_type ?? ''))) === 'R'
            && $this->isCompetencyRenewalDraftOpen($parent)
        ) {
            $oldId = trim((string) ($parent->old_application ?? ''));
            $parent = $oldId !== '' ? CC_Forms_Meta::findByApplicationId($oldId) : null;
        }
        if ($parent instanceof CC_CompetencyMeta
            && app(ApplicationOwnerResolver::class)->isOwnedBy(
                (string) $parent->application_id,
                trim((string) (Auth::user()->login_id ?? ''))
            )
        ) {
            $parentName = trim(str_replace('.', '', (string) ($parent->applicant_name ?? '')));
            if ($parentName !== '') {
                $merge['applicant_name'] = $parentName;
            }
            if (! isset($merge['age']) && is_numeric($parent->age ?? null)) {
                $merge['age'] = (int) $parent->age;
            }
            // Same effective Q8 number editApplication locks on the view (legacy '0' => '' => left as posted).
            
            //$effectivePrevScc = $this->effectiveRenewalPreviousSccNo($parent, (string) $parent->application_id);
            if (!in_array(trim((string) ($parent->previous_scc_no ?? '')), ['', '0'], true)) {
                $merge += [
                    'previous_license' => 'yes',
                    'previously_number' => trim((string) $parent->previous_scc_no),
                    'previously_issue_date' => $this->calendarDateYmd($parent->first_issue_date),
                    'previously_valid_from' => $this->calendarDateYmd($parent->scc_from_date),
                    'previously_valid_to' => $this->calendarDateYmd($parent->scc_to_date),
                    'previously_date' => $this->calendarDateYmd($parent->scc_to_date),
                ];
            }
            if (! in_array(trim((string) ($parent->wcc_no ?? '')), ['', '0'], true)) {
                $merge += [
                    'previous_certificate' => 'yes',
                    'competency_certificate_no' => trim((string) $parent->wcc_no),
                    'certificate_issue_date' => $this->calendarDateYmd($parent->wcc_issue_date),
                    'certificate_valid_from' => $this->calendarDateYmd($parent->wcc_from),
                    'certificate_valid_to' => $this->calendarDateYmd($parent->wcc_to),
                    'certificate_date' => $this->calendarDateYmd($parent->wcc_to),
                ];
            }
        }

        if ($merge !== []) {
            $request->merge($merge);
        }
    }


    private function prepareFormWApplicantInput(Request $request): void
    {
        $dobYmd = $this->calendarDateYmd(is_scalar($request->input('d_o_b')) ? $request->input('d_o_b') : null);
        $merge = FormPApplicantRules::normalisedInput(
            [
                'appl_type' => $request->input('appl_type'),
            ] + ($request->has('fathers_name') ? ['fathers_name' => $request->input('fathers_name')] : []),
            $this->formSApplTypeForRequest($request),
            $dobYmd,
            now()->toDateString()
        );

        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    /**
     * Form S renewal: the Q8 previous Supervisor certificate number carried over from the PARENT application.
     * Shared by editApplication ($renew_parent_details, drives the view lock) and the renewal-draft server pin
     * (prepareFormSApplicantInput), so the locked value and the pinned value are always the same.
     *  - stored previous_scc_no non-empty => that number;
     *  - legacy '0' => '' (no number on record; Q8 left unlocked and as posted);
     *  - blank => the parent's issued certificate (license_number ?? certificate_no), else the parent row's
     *    certificate_no ?? wcc_no; '' when none.
     */
    private function effectiveRenewalPreviousSccNo(object $parentRow, string $parentApplId): string
    {
        $stored = trim((string) ($parentRow->previous_scc_no ?? ''));
        if ($stored === '0') {
            return '';
        }
        if ($stored !== '') {
            return $stored;
        }
        if ($parentApplId === '') {
            return '';
        }

        $parentCert = $this->loadIssuedCertificateForView($parentApplId, 'S');
        $issued = $parentCert
            ? trim((string) ($parentCert->license_number ?? $parentCert->certificate_no ?? ''))
            : '';
        if ($issued === '') {
            $issued = trim((string) ($parentRow->certificate_no ?? $parentRow->wcc_no ?? ''));
        }

        // The view never locks on '0' (edit_application $renewLockPrevScc), so neither does the pin.
        return $issued === '0' ? '' : $issued;
    }

    /**
     * Form P New / Digitisation input clean-up before validation (see FormPApplicantRules):
     *  - fathers_name: title-cased, spaces collapsed, only when it was posted;
     *  - age: recomputed from d_o_b on the server.
     * Renewal / Alteration (stored or posted appl_type R / A) are left exactly as posted.
     */
    private function prepareFormPApplicantInput(Request $request): void
    {
        $dobYmd = $this->calendarDateYmd(is_scalar($request->input('d_o_b')) ? $request->input('d_o_b') : null);
        $merge = FormPApplicantRules::normalisedInput(
            [
                'appl_type' => $request->input('appl_type'),
            ] + ($request->has('fathers_name') ? ['fathers_name' => $request->input('fathers_name')] : []),
            // Stored appl_type first, else the posted one (same order as the Form S guards).
            $this->formSApplTypeForRequest($request),
            $dobYmd,
            now()->toDateString()
        );

        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    /**
     * Strict variant of rejectIfApplicationNotOwned() for endpoints whose id must already exist (renewal
     * start / continue): 403 unless the id resolves to an application owned by the logged-in applicant.
     * An empty id (no route parameter) is let through.
     */
    private function rejectUnlessApplicationOwned(mixed $applicationId): ?JsonResponse
    {
        $applicationId = trim((string) ($applicationId ?? ''));
        if ($applicationId === '' || $applicationId === '0') {
            return null;
        }

        $loginId = trim((string) (Auth::user()->login_id ?? ''));
        if (app(ApplicationOwnerResolver::class)->isOwnedBy($applicationId, $loginId)) {
            return null;
        }

        return response()->json([
            'status' => 'error',
            'message' => 'You can only edit your own application.',
        ], 403);
    }

    /**
     * A save that is really a draft. For New / Renewal S, W, WH the final "Proceed to Payment" also posts
     * form_action=draft (the status flips on payment), so only Form P and fee-exempt D / A drafts count here
     * (same rule update() uses for app_status 'D').
     */
    private function isGenuineDraftSave(Request $request, mixed $action, mixed $applType = null): bool
    {
        if (strtolower(trim((string) $action)) !== 'draft') {
            return false;
        }

        $type = strtoupper(trim((string) ($applType ?? $request->input('appl_type', ''))));

        if (FormPSchema::isFormP($request->form_name ?? '')) {
            return ! $this->isFormPPrePaymentSave($request, $type);
        }

        return in_array($type, ['D', 'A'], true);
    }

    /**
     * Form P New / Digitisation save through /form_p/store or /form_p/update (FormPController::store /
     * update). The page only posts there from "Proceed to Payment" (saveCompetencyDraftSilently and the
     * payment pop-up), after the full client-side validation, still with form_action=draft. The explicit
     * "Save as Draft" button posts to /form_p/saveDraft (draft_submit), renewal to draft_renewal_submit
     * and a returned application to submit_returned (no form_action, so already complete): none of
     * those are affected. Such a save must be complete, like the Form S final submit.
     */
    private function isFormPPrePaymentSave(Request $request, string $type): bool
    {
        $method = (string) $request->attributes->get('form_p_persist_method', '');
        $routeName = (string) ($request->route()?->getName() ?? '');

        return in_array($method, ['store', 'update'], true)
            && in_array($routeName, ['form_p.store', 'form_p.update'], true)
            && in_array($type, ['N', 'D'], true);
    }

    /**
     * Form S Q8 / Q9 certificate numbers, the structured address parts and (Form S / W / WH) the
     * work-row contractor licence numbers (WorkLicenceNumber).
     * Adds to $validator when given, otherwise throws (422 JSON for AJAX, like $request->validate()).
     */
    private function validateCertificateNumbersAndAddress(
        Request $request,
        bool $requireComplete,
        ?\Illuminate\Validation\Validator $validator = null,
        bool $applyNewApplicationRules = true
    ): void {
        $input = $request->all();
        $today = now()->toDateString();
        // New / Digitisation / edit only: Q8 / Q9 number format and dates. Answered "Yes": the full
        // CertificateDateRules (range / order, same as custom.js); flag not posted: only no future issue /
        // from date (unchanged legacy check). Renewal passes false (it shows the stored legacy values read-only).
        $errors = ($applyNewApplicationRules
                ? FormSCertificateNumberRules::errors($input, $requireComplete)
                    + (FormSCertificateNumberRules::appliesTo($input['form_name'] ?? null)
                        ? CertificateDateRules::errors($input, $today)
                        : [])
                    + FormSApplicantRules::futureDateErrors($input, $today)
                : [])
            + ApplicantAddressParts::errors($input, $requireComplete)
            // Form S / W / WH work rows: contractor Licence No letters/digits, max 20 (every save path, renewal too).
            + WorkLicenceNumber::errors($input);

        if ($errors === []) {
            return;
        }

        if ($validator !== null) {
            foreach ($errors as $field => $message) {
                $validator->errors()->add($field, $message);
            }

            return;
        }

        throw ValidationException::withMessages($errors);
    }

    /**
     * address_line1 / address_line2 / city / state / district / pincode for the meta row, only when the parts were
     * posted and the form's meta table has the columns (cc_form_{s,w,wh,p}_meta do today).
     *
     * @return array<string, string|null>
     */
    private function applicantAddressPartsForSave(Request $request, ?string $formName): array
    {
        $parts = ApplicantAddressParts::payload($request->all());
        if ($parts === []) {
            return [];
        }

        static $columnsByTable = [];
        try {
            $class = app(CompetencyMetaService::class)->modelClassForForm((string) ($formName ?: 'S'));
            $table = (new $class())->getTable();
            $columnsByTable[$table] ??= array_flip(Schema::getColumnListing($table));
        } catch (\Throwable) {
            return [];
        }

        return array_intersect_key($parts, $columnsByTable[$table]);
    }

      public function getFormCost(Request $request)
    {

        $applType = $request->input('appl_type'); // R = Renewal, N = New
        $formName = $request->input('form_name'); // e.g. S, W, WH
        $form = DB::table('tnelb_forms')
            ->where('form_name', 'FORM '.$formName)
            ->where('status', 1)
            ->first();

        if (!$form) {
            return response()->json(['form_cost' => null]);
        }

        $formCost = ($applType === 'R')
            ? $form->renewal_amount
            : $form->fresh_amount;

        return response()->json(['form_cost' => $formCost]);
    }
}
