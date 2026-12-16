<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserReportsController extends Controller
{
    public function user_mobreports()
    {

        $user_mob = DB::table('tnelb_registers')->get();

        return view('admin.secretary.user_reports.user_mob', compact('user_mob'));
    }



    public function mob_details($login_id)
    {
        $cc_tables = [
            'cc_form_s_meta'  => 'cc_forms_cert',
            'cc_form_w_meta'  => 'cc_form_w_cert',
            'cc_form_wh_meta' => 'cc_form_wh_cert',
            'cc_form_p_meta'  => 'cc_form_p_cert',
            'ccl_forma_meta'  => 'cl_forma_lic',
        ];

        $application_details = DB::table('tnelb_registers')
            ->where('login_id', $login_id)
            ->first();

        $applications = collect();

        foreach ($cc_tables as $table => $certificateTable) {

            $isFormA = ($table == 'ccl_forma_meta');

            $dateColumn = $isFormA ? 'dt_submit' : 'submitted_date';
            $statusColumn = $isFormA ? 'application_status' : 'app_status';
            $certificateColumn = $isFormA ? 'license_number' : 'certificate_no';

            $records = DB::table($table . ' as meta')
                ->leftJoin(
                    $certificateTable . ' as cert',
                    'cert.application_id',
                    '=',
                    'meta.application_id'
                )
                ->where('meta.login_id', $login_id)
                ->whereRaw("LOWER(TRIM(meta.payment_status)) IN (?, ?)", ['paid', 'y'])
                ->select(
                    'meta.application_id',
                    DB::raw("meta.$dateColumn as submitted_date"),
                    DB::raw("meta.$statusColumn as application_status"),
                    DB::raw("cert.$certificateColumn as certificate_no"),
                    'cert.created_at as certificate_created_at',
                    'meta.old_application'
                )
                ->get()
                ->map(function ($row) use ($table) {
                    $row->table_name = $table;
                    return $row;
                });

            $applications = $applications->merge($records);
        }

        $applications = $applications
            ->sortByDesc('submitted_date')
            ->values();

        // dd($application_details); exit;

        return view(
            'admin.secretary.user_reports.mob_details',
            compact('application_details', 'applications')
        );
    }

    public function user_lic_reports()
    {
        $tables = [
            'cc_form_s_meta'  => 'Form S',
            'cc_form_w_meta'  => 'Form W',
            'cc_form_wh_meta' => 'Form WH',
            'cc_form_p_meta'  => 'Form P',
            'ccl_forma_meta'  => 'Form A',
        ];

        $applications = collect();

        foreach ($tables as $table => $formName) {

            $isFormA = ($table === 'ccl_forma_meta');

            $dateColumn = $isFormA ? 'dt_submit' : 'submitted_date';
            $statusColumn = $isFormA ? 'application_status' : 'app_status';

            $records = DB::table($table . ' as meta')
                ->leftJoin(
                    'tnelb_registers as users',
                    'users.login_id',
                    '=',
                    'meta.login_id'
                )
                ->whereIn('meta.payment_status', ['Y', 'paid'])
                ->select(
                    'meta.application_id',
                    'meta.login_id',
                    'meta.old_application',
                    DB::raw("meta.$dateColumn as submitted_date"),
                    DB::raw("meta.$statusColumn as application_status"),
                    'users.mobile',
                    'users.date_of_birth'
                )
                ->get()
                ->map(function ($row) use ($table, $formName) {

                    $row->table_name = $table;
                    $row->form_name = $formName;

                    return $row;
                });

            $applications = $applications->merge($records);
        }

        // Latest submitted applications first
        $applications = $applications
            ->sortByDesc('submitted_date')
            ->values();

        return view(
            'admin.secretary.user_reports.all_userdata',
            compact('applications')
        );
    }
}
