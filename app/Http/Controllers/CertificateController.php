<?php

namespace App\Http\Controllers;

use App\Models\Admin\Mst_equipment_tbl;
use App\Models\Tnelb_bankguarantee_a;
use App\Models\Tnelb_banksolvency_a;
use App\Services\Competency\CompetencyApplicationService;
use App\Services\Competency\CompetencyCertificateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use App\Services\Competency\CompetencyDocumentReviewService;
use App\Services\Competency\CompetencyDocumentSupport;
use App\Services\Competency\CompetencyMetaService;
use App\Services\DocumentVersion\DocumentStorageService;
use App\Services\FormS\FormSApplicationWorkflowService;
use App\Services\FormS\FormSProofDocumentService;
use App\Services\FormS\SensitiveProofCryptService;
use App\Models\Competency\CC_CompetencyMeta;
use App\Models\TnelbApplicantPhoto;
use App\Models\TnelbApplicantsSign;
use Illuminate\Support\Facades\Log;

class CertificateController extends Controller
{

    public function verifyCertificate($application_id)
    {
        // 1. Get application details - same service used in generateLicensePDF()
        $application = app(CompetencyApplicationService::class)
            ->licensePdfApplication((string) $application_id);

        if (!$application) {
            abort(404, 'Application not found.');
        }

        // 2. Get applicant details
        $applicant = app(CompetencyApplicationService::class)
            ->licensePdfApplicant($application_id, $application);

        if (!$applicant) {
            abort(404, 'Certificate not found.');
        }

        // 3. Get licence master details
        $licenceName = $this->licencePdfMasterRow(
            $application->license_name ?? null
        );

        if (!$licenceName) {
            abort(404, 'Licence details not found.');
        }

        // 4. Certificate validity status
        $today = \Carbon\Carbon::today();

        $isActive = !empty($applicant->expires_at)
            && \Carbon\Carbon::parse($applicant->expires_at)
            ->startOfDay()
            ->greaterThanOrEqualTo($today);

        $status = $isActive ? 'Active' : 'Inactive';

        // 5. Application type
        $applicationType = match ($application->appl_type) {
            'N' => 'New',
            'R' => 'Renewal',
            'D' => 'Digitization',
            default => 'Alteration',
        };

        // 6. Get certificate history - same service used in generateLicensePDF()
        $certificateList = app(CompetencyCertificateService::class)
            ->activeCertificatesForLogin(
                (string) ($application->login_id ?? '')
            )
            ->filter(function ($certificate) use ($applicant) {
                return ($certificate->license_number ?? '')
                    !== ($applicant->license_number ?? '');
            })
            ->sortByDesc('issued_at')
            ->values();
        [$applicant_photo, $applicant_sign] = $this->resolveLicensePdfApplicantMedia($application_id);
        [$photoPath, $signPath] = $this->licensePdfMediaPaths($applicant_photo, $applicant_sign ?? null);

   $photoPath = $applicant_photo->media_url ?? null;
        // exit;

        $employment_details = DB::table('cc_exp')
            ->where('application_id', $application_id)
            ->orderBy('exp_id')
            ->first();

        // 7. Return verification Blade page (NOT PDF)
        return view(
            'user_login.certificate_qr.verifycertificate',
            compact(
                'application',
                'applicant',
                'licenceName',
                'status',
                'isActive',
                'applicationType',
                'certificateList',
                'photoPath',
                'employment_details'
            )
        );
    }

    private function resolveLicensePdfApplicantMedia(string $applicationId): array
    {
        $applicationId = trim($applicationId);
        $proofService = app(FormSProofDocumentService::class);
        $photo = null;
        $sign = null;

        $meta = app(CompetencyMetaService::class)->findModel($applicationId);
        if ($meta instanceof CC_CompetencyMeta) {
            $masterId = (string) app(FormSApplicationWorkflowService::class)
                ->masterApplication($meta)
                ->application_id;

            $photo = $proofService->loadPhotoForView($masterId) ?: $proofService->loadPhotoForView($applicationId);
            $sign = $proofService->loadSignForView($masterId) ?: $proofService->loadSignForView($applicationId);

            try {
                $ctx = app(CompetencyDocumentReviewService::class)->buildStaffReviewContext($meta);
                $photo = $ctx['uploadedPhoto'] ?? $photo;
                $sign = $ctx['uploadedSign'] ?? $sign;
            } catch (\Throwable $e) {
                Log::warning('License PDF media resolve via review context failed', [
                    'application_id' => $applicationId,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            $photo = $proofService->loadPhotoForView($applicationId);
            $sign = $proofService->loadSignForView($applicationId);

            if (! $photo) {
                $photo = TnelbApplicantPhoto::where('application_id', $applicationId)->first();
            }
            if (! $sign) {
                $sign = TnelbApplicantsSign::where('application_id', $applicationId)->first();
            }
        }

        return [$photo, $sign];
    }

    private function licensePdfMediaPaths(?object $photo, ?object $sign): array
    {
        return [
            $this->resolveMpdfImagePath($photo->upload_path ?? null),
            $this->resolveMpdfImagePath($sign->upload_path ?? null),
        ];
    }

    private function licencePdfMasterRow(mixed $licenceCode): ?object
    {
        $code = is_scalar($licenceCode) ? strtoupper(trim((string) $licenceCode)) : '';
        if ($code === '') {
            return null;
        }

        $codes = [$code];
        if ($code === 'P') {
            $codes[] = 'D';
        } elseif ($code === 'D') {
            $codes[] = 'P';
        }

        foreach ($codes as $candidate) {
            $row = DB::table('mst_licences')
                ->where('cert_licence_code', $candidate)
                ->where('status', 1)
                ->first();
            if ($row) {
                return $row;
            }
        }

        return null;
    }



    public function verifycontractor_license($application_id)
    {
        // 1. Find application
        $tables = ['ccl_forma_meta'];

        $application = null;
        $table_name = null;

        foreach ($tables as $table) {
            $record = DB::table($table)
                ->where('application_id', $application_id)
                ->first();

            if ($record) {
                $application = $record;
                $table_name = $table;
                break;
            }
        }

        if (!$application) {
            abort(404, 'Application ID not found.');
        }

        // 2. Licence details
        $applicant = DB::table('cl_forma_lic')
            ->join($table_name, 'cl_forma_lic.application_id', '=', $table_name . '.application_id')
            ->where('cl_forma_lic.application_id', $application_id)
            ->select(
                'cl_forma_lic.application_id',
                'cl_forma_lic.issued_by',
                'cl_forma_lic.valid_from',
                'cl_forma_lic.valid_to',
                'cl_forma_lic.dateof_issue',
                'cl_forma_lic.license_number',
                'cl_forma_lic.approve_reason',
                $table_name . '.applicant_name AS name',
                $table_name . '.license_name',
                $table_name . '.form_name',
                $table_name . '.appl_type'
            )
            ->first();

        if ($applicant) {
            $applicant->status = (
                !empty($applicant->valid_to) &&
                \Carbon\Carbon::parse($applicant->valid_to)->startOfDay()->greaterThanOrEqualTo(today())
            ) ? 'Active' : 'Inactive';
        }

        if (!$applicant) {
            abort(404, 'Licence details not found.');
        }

        $appltype = strtoupper(trim($applicant->appl_type));

        // 3. QC / QSC staff
        $QCstaffDetails = DB::table('cl_staff_tbl')
            ->where('application_id', $application_id)
            ->whereRaw("UPPER(TRIM(staff_category)) IN ('QC', 'QSC')")
            ->where('staff_flag', '1')
            ->orderBy('id')
            ->get();

        // 4. Other staff
        $staffDetails = DB::table('cl_staff_tbl')
            ->where('application_id', $application_id)
            ->whereRaw("UPPER(TRIM(staff_category)) NOT IN ('QC', 'QSC')")
            ->where('staff_flag', '1')
            ->orderByRaw("
            CASE
                WHEN UPPER(TRIM(staff_category)) = 'B' THEN 1
                WHEN UPPER(TRIM(staff_category)) = 'C' THEN 2
                WHEN UPPER(TRIM(staff_category)) = 'OTHERS' THEN 3
                ELSE 4
            END
        ")
            ->orderBy('id')
            ->get();

        // 5. Bank solvency
        $bankvalidity = Tnelb_banksolvency_a::where(
            'application_id',
            $application_id
        )->first();

        // 6. Proprietor / Partner / Director
        $proprietors = DB::table('cl_ownership_table')
            ->where('application_id', $application_id)
            ->where('proprietor_flag', '1')
            ->orderBy('id')
            ->pluck('proprietor_name');

        // 7. Equipment
        $equiplist = Mst_equipment_tbl::where('equip_licence_name', 8)
            ->where('status', 1)
            ->orderBy('id')
            ->get();

        $equipmentlist = DB::table('tnelb_equimentsuser_cl')
            ->where('application_id', $application_id)
            ->get()
            ->keyBy('equipment_id');

        // 8. Licence grade
        $gradeNames = [
            'EA'  => 'Electrical Contractors Licence Grade A',
            'ESA' => 'ESA Grade Contractor Licence',
            'ESB' => 'ESB Grade Contractor Licence',
            'EB'  => 'EB Grade Contractor Licence',
        ];

        $grade_name_txt = $gradeNames[$applicant->license_name] ?? $applicant->license_name;

        $applicationTypes = [
            'R' => 'Renewal',
            'A' => 'Alteration',
            'N' => 'New',
            'D' => 'Digitisation',
        ];

        $licencehistory = DB::table('cl_forma_lic')
            ->where('license_number', $applicant->license_number)
            ->orderBy('dateof_issue', 'asc')
            ->get()
            ->map(function ($licence) {

                $licence->status = (
                    !empty($licence->valid_to) &&
                    \Carbon\Carbon::parse($licence->valid_to)->startOfDay()
                    ->gte(now()->startOfDay())
                ) ? 'Active' : 'Inactive';

                return $licence;
            });

        // dd($licencehistory); exit;


        $appl_txt = $applicationTypes[$appltype] ?? 'Other';

        // 9. Return web page
        return view('user_login.certificate_qr.verifycontractorlicense', compact(
            'applicant',
            'application_id',
            'appltype',
            'grade_name_txt',
            'appl_txt',
            'bankvalidity',
            'proprietors',
            'QCstaffDetails',
            'staffDetails',
            'equiplist',
            'equipmentlist',
            'licencehistory'
        ));
    }


    private function materializeMpdfImageFile(string $absolutePath): ?string
    {
        try {
            $raw = file_get_contents($absolutePath);

            return $raw === false ? null : $this->materializeMpdfImageBytes($raw, $absolutePath);
        } catch (\Throwable $e) {
            Log::warning('Failed to materialize image for licence PDF', [
                'path' => $absolutePath,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function resolveMpdfImagePath(?string $storedPath): ?string
    {
        $storedPath = trim(str_replace('\\', '/', (string) $storedPath));
        if ($storedPath === '') {
            return null;
        }

        if (preg_match('#^FORM_[A-Z]+/#', $storedPath)) {
            $storage = app(DocumentStorageService::class);
            if ($storage->exists($storedPath)) {
                $absolute = rtrim($storage->physicalRootPath(), '/\\')
                    . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, ltrim($storedPath, '/'));

                if (is_file($absolute)) {
                    return $this->materializeMpdfImageFile($absolute);
                }

                try {
                    $raw = $storage->exists($storedPath)
                        ? \Illuminate\Support\Facades\Storage::disk($storage->disk())->get($storedPath)
                        : null;
                    if ($raw !== null && $raw !== '') {
                        return $this->materializeMpdfImageBytes($raw, $storedPath);
                    }
                } catch (\Throwable) {
                    // fall through to alternate roots
                }
            }

            foreach (
                array_unique([
                    $storage->physicalRootPath(),
                    CompetencyDocumentSupport::storageRoot(),
                ]) as $root
            ) {
                $absolute = rtrim((string) $root, '/\\')
                    . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, ltrim($storedPath, '/'));
                if (is_file($absolute)) {
                    return $this->materializeMpdfImageFile($absolute);
                }
            }

            return null;
        }

        $candidates = [
            public_path(ltrim($storedPath, '/')),
            storage_path('app/' . ltrim($storedPath, '/')),
        ];

        foreach ($candidates as $absolute) {
            if (is_file($absolute)) {
                return $this->materializeMpdfImageFile($absolute);
            }
        }

        return null;
    }
}
