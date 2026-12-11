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
    $application = app(CompetencyApplicationService::class)
        ->licensePdfApplication((string) $application_id);

    if (!$application) {
        abort(404, 'Application not found.');
    }

    $applicant = app(CompetencyApplicationService::class)
        ->licensePdfApplicant($application_id, $application);

    if (!$applicant) {
        abort(404, 'Certificate not found.');
    }

    $licenceName = $this->licencePdfMasterRow(
        $application->license_name ?? null
    );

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

    return view('verify-certificate', compact(
        'application',
        'applicant',
        'licenceName',
        'status',
        'isActive',
        'applicationType',
        'certificateList'
    ));
}


  

    public function verifycontractor_license($application_id) {

         $application = DB::table('ccl_forma_meta')->where('application_id', $application_id)->first() ??
                        DB::table('tnelb_esa_applications')->where('application_id', $application_id)->first() ??
                        DB::table('tnelb_eb_applications')->where('application_id', $application_id)->first() ??
                        DB::table('tnelb_esb_applications')->where('application_id', $application_id)->first() ;
        if($application){

            $proprietors = DB::table('proprietordetailsform_A')
                ->where('application_id', $application_id)
                ->where('proprietor_flag', '1')
                ->orderBy('id')->get();
                $draftCount = $proprietors->count();

            $staffs = DB::table('tnelb_applicant_cl_staffdetails')->where('application_id', $application_id)->orderBy('id', 'ASC')->get();
            $document = DB::table('tnelb_applicant_doc_A')->where('application_id', $application_id)->first();

            $license_details = DB::table('cl_forma_lic')
            ->where('application_id', $application_id)
            ->select('*')
            ->first();


        $banksolvency = Tnelb_banksolvency_a::where('application_id', $application_id)->where('status','1')->first()??
                        Tnelb_bankguarantee_a::where('application_id', $application_id)->where('status','1')->first();

         $equiplist = Mst_equipment_tbl::where('equip_licence_name', 7)
            ->where('status', 1)
            ->orderBy('id')
            ->get();

            $equipmentlist = DB::table('equipmentforma_tbls')
            // ->where('login_id', Auth::user()->login_id)
            ->where('application_id', $application_id)
            ->get();

            dd(
                $application,
                $proprietors,
                $staffs,
                $document,
                $license_details,
                $banksolvency,
                $equiplist,
                $equipmentlist
            );



        }
        else{
            dd('No Data Found');
        }




    }
}
