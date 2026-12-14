<?php

namespace App\Http\Controllers;

use App\Models\Admin\Mst_equipment_tbl;
use App\Models\Tnelb_bankguarantee_a;
use App\Models\Tnelb_banksolvency_a;
use App\Services\Competency\CompetencyApplicationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CertificateController extends Controller
{


    public function verifyCertificate($application_id)
    {

    $tables = ['cc_forms_meta'];
     $application = null;
        $table_name = null;
         $application = DB::table('cc_forms_cert')
            ->join($table_name, 'cc_forms_cert.application_id', '=', $table_name . '.application_id')
            ->where('cc_forms_cert.application_id', $application_id)
            ->select(
                'cc_forms_cert.application_id',
                'cc_forms_cert.issued_by',
                'cc_forms_cert.valid_from',
                'cc_forms_cert.valid_to',
                'cc_forms_cert.dateof_issue',
                'cc_forms_cert.certificate_no',
                $table_name . '.applicant_name AS name',
                $table_name . '.license_name',
                $table_name . '.form_name',
                $table_name . '.appl_type'
            )
            ->first();

            dd($application);exit;

        if (!$application) {
            abort(404, 'Application not found.');
        }

        $applicant = app(CompetencyApplicationService::class)
            ->licensePdfApplicant($application_id, $application);

        if (!$applicant) {
            abort(404, 'Certificate not found.');
        }

        $licenceName = 'ss';

        if (!$licenceName) {
            abort(404, 'Licence details not found.');
        }

        // Certificate validity status
        $today = \Carbon\Carbon::today();

        $isActive = !empty($applicant->expires_at)
            && \Carbon\Carbon::parse($applicant->expires_at)
            ->startOfDay()
            ->greaterThanOrEqualTo($today);

        $status = $isActive ? 'Active' : 'Inactive';

        // Application type
        $applicationType = match ($application->appl_type) {
            'N' => 'New',
            'R' => 'Renewal',
            'D' => 'Digitization',
            default => 'Alteration',
        };

        // Certificate history
        $certificateList = app(CompetencyApplicationService::class)
            ->activeCertificatesForLogin((string) ($application->login_id ?? ''))
            ->filter(function ($certificate) use ($applicant) {
                return ($certificate->license_number ?? '')
                    !== ($applicant->license_number ?? '');
            })
            ->sortByDesc('issued_at')
            ->values();

        return view('user_login.certificate_qr.verifycertificate', compact(
            'application',
            'applicant',
            'licenceName',
            'status',
            'isActive',
            'applicationType',
            'certificateList'
        ));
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
}
