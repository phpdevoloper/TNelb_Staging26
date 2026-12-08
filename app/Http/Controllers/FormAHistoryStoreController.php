<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

use Illuminate\Http\Request;

class FormAHistoryStoreController extends Controller
{
    public function index(Request $request)
    {
//  dd($request->applicationId); exit;

        try {

        $applicationId = $request->applicationId;

            $tables = [
                 'ccl_forma_meta' => 'history_ccl_forma_meta',
                'cl_ownership_table' => 'history_cl_ownership_table',
                'cl_staff_tbl' => 'history_cl_staff_tbl',
                'tnelb_applicant_doc_A' => 'history_tnelb_applicant_doc_A',
                'tnelb_banksolvency_a' => 'history_tnelb_banksolvency_a',
                'tnelb_attachments_cl' => 'history_tnelb_attachments_cl',
                'tnelb_addressproof_cl' => 'history_tnelb_addressproof_cl',
                'tnelb_equimentsuser_cl' => 'history_tnelb_equimentsuser_cl',
                'equipmentforma_tbls' => 'history_equipmentforma_tbls',
                'cl_forma_signs' => 'history_cl_forma_signs'
                
            ];

            foreach ($tables as $sourceTable => $historyTable) {

                $records = DB::table($sourceTable)
                    ->where('application_id', $applicationId)
                    ->orderBy('id', 'ASC')
                    ->get();

                foreach ($records as $record) {

                    $data = (array) $record;

                    unset($data['id']);

                    if (array_key_exists('created_at', $data)) {
                        $data['created_at'] = now();
                    }

                    if (array_key_exists('updated_at', $data)) {
                        $data['updated_at'] = now();
                    }

                    DB::table($historyTable)->insert($data);
                }
            }

            return true;
        } catch (\Throwable $e) {

            \Log::error('Form A History Error', [
                'application_id' => $applicationId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function storedigitizerecords(Request $request)

    {
// dd($request->applicationId); exit;
        try {
            $applicationId = $request->applicationId;
            $tables = [
                'mapping_digi_cls' => 'history_mapping_digi_cls',
                'cl_ownership_table' => 'history_cl_ownership_table',
                'cl_staff_tbl' => 'history_cl_staff_tbl',
                'tnelb_applicant_doc_A' => 'history_tnelb_applicant_doc_A',
                'tnelb_banksolvency_a' => 'history_tnelb_banksolvency_a',
                'tnelb_attachments_cl' => 'history_tnelb_attachments_cl',
                'tnelb_addressproof_cl' => 'history_tnelb_addressproof_cl',
                'tnelb_equimentsuser_cl' => 'history_tnelb_equimentsuser_cl',
                'equipmentforma_tbls' => 'history_equipmentforma_tbls',
                'cl_forma_signs' => 'history_cl_forma_signs',
                'ccl_forma_meta' => 'history_ccl_forma_meta'
            ];

            foreach ($tables as $sourceTable => $historyTable) {

                $records = DB::table($sourceTable)
                    ->where('application_id', $applicationId)
                    ->orderBy('id', 'ASC')
                    ->get();

                foreach ($records as $record) {

                    $data = (array) $record;

                    unset($data['id']);

                    if (array_key_exists('created_at', $data)) {
                        $data['created_at'] = now();
                    }

                    if (array_key_exists('updated_at', $data)) {
                        $data['updated_at'] = now();
                    }

                    DB::table($historyTable)->insert($data);
                }
            }

            return true;
        } catch (\Throwable $e) {

            \Log::error('Form A History Error', [
                'application_id' => $applicationId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
