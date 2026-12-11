<?php

namespace App\Http\Controllers;

use App\Models\CC_Forms_Meta;
use App\Services\Competency\CompetencyMetaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Models\Register;
use App\Models\Tnelb_banksolvency_a;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Intervention\Image\Colors\Rgb\Channels\Red;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LicenseController extends Controller
{
    public function index()
    {
        return view('previous_licenses');
    }

    public function verifylicense(Request $request)
    {

        $request->validate([
            'license_number' => 'required|string',
            'fromdate' => 'required|date',
            'todate' => 'required|date',
            'issuedt' => 'required|date',
        ], [
            'fromdate' => 'Enter a valid from date',
            'todate' => 'Enter a valid to date',
            'issuedt' => 'Enter a valid date of first issue',
        ]);

        $licenseNumber = $request->license_number;

        // ✅ Split letters and numbers
        if (preg_match('/^([A-Za-z]+)(\d+)$/', $licenseNumber, $matches)) {
            $licensePrefix = strtoupper($matches[1]); // W, WH, C, etc.
            $licenseNum    = $matches[2];
        } else {
            return response()->json(['exists' => false]);
        }

        // ✅ Determine table dynamically
        $tableMap = [
            'B'  => 'wcert',
            'W'  => 'wcert',
            'LB' => 'wcert',
            'H'  => 'whcert',
            'WH' => 'whcert',
            'LWH' => 'whcert',
            'C'  => 'scert',
            'S'  => 'scert',
            'LC' => 'scert',
        ];
        $table = $tableMap[$licensePrefix] ?? 'cl_forma_lic';

        $column_name = 'certno';

        if ($table === 'cl_forma_lic') {
            $licenseNum = $licenseNumber;
            $column_name = 'license_number';
        }

        $fromDate = Carbon::parse($request->fromdate)->toDateString();
        $toDate = Carbon::parse($request->todate)->toDateString();
        $issueDate = Carbon::parse($request->issuedt)->toDateString();

        $baseQuery = DB::table($table)
            ->where($column_name, $licenseNum);

        if ($table === 'cl_forma_lic') {
            $baseQuery->whereDate('issued_at', $issueDate)
                ->whereDate('expires_at', $toDate);
        } else {
            $baseQuery->whereDate('issuedt', $issueDate)
                ->whereDate('fromdate', $fromDate)
                ->whereDate('vdate', $toDate);
        }

        $query = $baseQuery->exists();

        if ($query == true) {
            if (!empty($request->type)) {
                $verifyField = $request->type == 'License' ? 'license_verify' : 'cert_verify';
                $updated = DB::table('tnelb_application_tbl')
                    ->where('application_id', $request->application_id)
                    ->update([$verifyField => 1]);
                if (! $updated) {
                    $metaTable = app(CompetencyMetaService::class)
                        ->metaTableForApplicationId((string) $request->application_id);
                    if ($metaTable && Schema::hasColumn($metaTable, $verifyField)) {
                        CC_Forms_Meta::updateByApplicationId(
                            (string) $request->application_id,
                            [$verifyField => 1]
                        );
                    }
                }
            }
        } else {
            if (!empty($request->type)) {
                $verifyField = $request->type == 'License' ? 'license_verify' : 'cert_verify';
                $updated = DB::table('tnelb_application_tbl')
                    ->where('application_id', $request->application_id)
                    ->update([$verifyField => 2]);
                if (! $updated) {
                    $metaTable = app(CompetencyMetaService::class)
                        ->metaTableForApplicationId((string) $request->application_id);
                    if ($metaTable && Schema::hasColumn($metaTable, $verifyField)) {
                        CC_Forms_Meta::updateByApplicationId(
                            (string) $request->application_id,
                            [$verifyField => 2]
                        );
                    }
                }
            }
        }

        return response()->json(['exists' => $query]);
    }



    public function verifylicenseformAcc(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:12',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter the valid date'
        ]);

        $licenseNumber = $request->license_number;

        $date = $request->date;

        $query1 = DB::table('wcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query2 = DB::table('whcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query3 = DB::table('scert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1
                    ->unionAll($query2)
                    ->unionAll($query3)
                    ->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }



    public function verifylicenseformAea(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter a valid date'
        ]);

        $licenseNumber = $request->license_number;
        $date = $request->date;

        $query1 = DB::table('ealicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }





    // --------------formA verifylicense------------------------

    public function verifylicenseformAccc(Request $request)
    {
        $input = $request->all();

        // Convert dd-mm-yyyy to Y-m-d BEFORE validation
        if (!empty($input['date'])) {
            try {
                $input['date'] = Carbon::createFromFormat('d-m-Y', $input['date'])->format('Y-m-d');
            } catch (\Exception $e) {
            }
        }

        // Use manual validator instead of $request->validate()
        $validator = Validator::make($input, [
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter the valid date'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Use sanitized $input
        $licenseNumber = $input['license_number'];
        $date = $input['date'];



        $query1 = DB::table('wcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query2 = DB::table('whcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query3 = DB::table('scert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1
                    ->unionAll($query2)
                    ->unionAll($query3)
                    ->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }

    // ---------------------------------------------Admin panel check license ----------------------

    // ----------------------Admin Panel CC check----------------------------
    public function verifyLicenseFormAccc_adminstaff(Request $request)
    {


        $request->validate([
            'license_number' => 'required|string|max:15',
            'date' => 'required|date_format:d-m-Y',
        ], [
            'date.date_format' => 'Enter the valid date in DD-MM-YYYY format'
        ]);

        // Get input
        $inputLicense = strtoupper(trim($request->license_number));
        $date = \Carbon\Carbon::createFromFormat('d-m-Y', $request->date)->format('Y-m-d');

        // Preserve original for DB match
        $original = $inputLicense;

        // Remove prefix (C, B, H, WH) to check stripped version also
        $stripped = preg_replace('/^(C|B|H|WH)/i', '', $inputLicense);

        // Main queries
        $query1 = DB::table('wcert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query2 = DB::table('whcert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query3 = DB::table('scert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query4 = DB::table('cl_forma_lic')
            ->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        // Merge and search using both original and stripped versions
        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query2)->unionAll($query3)->unionAll($query4),
                'all_licenses'
            )
            ->whereIn('license_number', [$original, $stripped])   // check both
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }


    // -----------------------history-------------------------------
    public function history_resultstaff(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:15',
            'date' => 'required|date_format:d-m-Y',
        ], [
            'date.date_format' => 'Enter the valid date in DD-MM-YYYY format'
        ]);

        // Get license and date
        $license = $request->license_number;

        // Remove prefixes (C, B, H, WH)
        // $license = preg_replace('/^(C|B|H|WH)/i', '', $licenseNumber);

        // Convert date format to Y-m-d
        $date = \Carbon\Carbon::createFromFormat('d-m-Y', $request->date)->format('Y-m-d');
        // dd($date);
        // exit;
        $history = DB::table('tnelb_applicant_cl_staffdetails as s')
            ->leftJoin('ccl_forma_meta as a', 's.application_id', '=', 'a.application_id')
            ->where('s.cc_number', $license)
            // ->where('s.cc_validity', $date)
            ->where('a.application_status', 'A')
            ->get();

        if ($history->count() == 0) {
            return response()->json(['exists' => false]);
        }

        $html = '';
        foreach ($history as $h) {
            $licenseData = DB::table('cl_forma_lic')
                ->where('application_id', $h->application_id)
                ->first();

            $renewalData = DB::table('cl_forma_lic')
                ->where('application_id', $h->application_id)
                ->first();

            $final = $licenseData ?? $renewalData;
            if ($final) {
                $expiry = \Carbon\Carbon::parse($final->expires_at)->format('d-m-Y');
                $issued_at = \Carbon\Carbon::parse($final->issued_at)->format('d-m-Y');
                $active = \Carbon\Carbon::parse($final->expires_at)->isFuture() ?
                    '<span class="fw-bold text-success">Active</span>' :
                    '<span class="fw-bold text-danger">Expired</span>';

                $html .= "<tr>
                <td class='text-center'>{$final->license_number}</td>
                <td class='text-center'>{$issued_at}</td>
                <td class='text-center'>{$expiry}</td>
                <td class='text-center'>{$active}</td>
            </tr>";
            } else {
                $html .= "<li><span class='text-muted'>No license record found.</span></li>";
            }
        }
        $html .= '';

        return response()->json(['exists' => true, 'html' => $html]);
    }





    //    --------------------Admin Panel EA Check --------------------------------------------------
    public function verifylicenseformAea_admin(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'license_number' => 'required|string|max:50',
            'first_issue'    => 'required|date',
            'validity_from'  => 'required|date',
            'validity_to'    => 'required|date|after_or_equal:validity_from',
        ], [
            'first_issue.required' => 'First issue date is required.',
            'validity_from.required' => 'Validity from date is required.',
            'validity_to.required' => 'Validity to date is required.',
            'validity_to.after_or_equal' =>
            'Validity to date must be on or after validity from date.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 422);
        }

        $licenseNumber = strtoupper(trim($request->license_number));

        $firstIssue = Carbon::parse($request->first_issue)->toDateString();
        $validityFrom = Carbon::parse($request->validity_from)->toDateString();
        $validityTo = Carbon::parse($request->validity_to)->toDateString();

        // Remove known license prefixes, longest prefixes first.
        foreach (['ESA', 'ESB', 'EA', 'EB', 'WH', 'C', 'B', 'H'] as $prefix) {
            if (Str::startsWith($licenseNumber, $prefix)) {
                $licenseNumber = substr($licenseNumber, strlen($prefix));
                break;
            }
        }

        /*
     * Replace first_issue_date and validity_from below
     * with the actual date columns in your database.
     */
        $queries = [
            DB::table('cl_forma_lic')->selectRaw(
                'CAST(license_number AS VARCHAR) AS license_number,
            dateof_issue, valid_from, valid_to AS validity_to'
            ),

            // DB::table('esalicense')->selectRaw(
            //     'CAST(certno AS VARCHAR) AS license_number,
            //      dateof_issue, valid_toAS validity_to'
            // ),

            // DB::table('esblicense')->selectRaw(
            //     'CAST(certno AS VARCHAR) AS license_number,
            //      dateof_issue, valid_to AS validity_to'
            // ),

            // DB::table('cl_forma_lic')->selectRaw(
            //     'CAST(license_number AS VARCHAR) AS license_number,
            //      dateof_issue, valid_to, expires_at AS validity_to'
            // ),

            // DB::table('eblicense')->selectRaw(
            //     'CAST(certno AS VARCHAR) AS license_number,
            //      dateof_issue, valid_to AS validity_to'
            // ),
        ];

        $allLicenses = array_shift($queries);

        foreach ($queries as $query) {
            $allLicenses->unionAll($query);
        }

        $exists = DB::query()
            ->fromSub($allLicenses, 'all_licenses')
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('dateof_issue', $firstIssue)
            ->whereDate('valid_from', $validityFrom)
            ->whereDate('validity_to', $validityTo)
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists
                ? 'Valid License'
                : 'Invalid License or license dates do not match.',
        ]);
    }






    // ----------------------Admin Panel CC check----------------------------

    public function verifyLicenseFormAccc_admin(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:15',
            'date' => 'required|date_format:d-m-Y',
        ], [
            'date.date_format' => 'Enter the valid date in DD-MM-YYYY format'
        ]);

        // Get license and date
        $licenseNumber = $request->license_number;

        // Remove prefixes (C, B, H, WH)
        $licenseNumber = preg_replace('/^(C|B|H|WH)/i', '', $licenseNumber);

        // Convert date format to Y-m-d
        $date = \Carbon\Carbon::createFromFormat('d-m-Y', $request->date)->format('Y-m-d');

        // Queries
        $query1 = DB::table('wcert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query2 = DB::table('whcert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query3 = DB::table('scert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')
            ->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        // Union all queries
        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query2)->unionAll($query3)->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', $licenseNumber) // stripped license
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }




    // ---------------S cert---------------------------

    public function verifylicensecc_slicense(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter the valid date'
        ]);

        // dd($request->all());exit;

        $licenseNumber = trim($request->license_number);

        // 🔥 If license starts with C202 → convert to LC202
        if (str_starts_with($licenseNumber, 'C202')) {
            $licenseNumber = 'L' . $licenseNumber;  // C202*** → LC202***
        }

        $date = $request->date;

        // Build union table
        $querySCERT = DB::table('scert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $queryTNELB = DB::table('cl_forma_lic')
            ->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $exists = DB::query()
            ->fromSub(
                $querySCERT->unionAll($queryTNELB),
                'all_licenses'
            )
            ->where('license_number', $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }

    // -----------------------------------


    // --------------b---------------------

    public function verifylicensecc_blicense(Request $request)
    {
        $request->validate([
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter the valid date'
        ]);

        // dd($request->all());exit;

        $licenseNumber = trim($request->license_number);

        // 🔥 If license starts with C202 → convert to LC202
        if (str_starts_with($licenseNumber, 'C202')) {
            $licenseNumber = 'L' . $licenseNumber;  // C202*** → LC202***
        }

        $date = $request->date;

        // Build union table
        $querySCERT = DB::table('wcert')
            ->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");



        $queryTNELB = DB::table('cl_forma_lic')
            ->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $exists = DB::query()
            ->fromSub(
                $querySCERT->unionAll($queryTNELB),
                'all_licenses'
            )
            ->where('license_number', $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }



    public function verifylicenseformAea_appl(Request $request)
    {
        $input = $request->all();

        // Convert dd-mm-yyyy to Y-m-d before validation
        if (!empty($input['date'])) {
            try {
                $input['date'] = Carbon::createFromFormat('d-m-Y', $input['date'])->format('Y-m-d');
            } catch (\Exception $e) {
            }
        }

        // Validate the converted input
        $validator = Validator::make($input, [
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter a valid date'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $licenseNumber = $input['license_number'];
        $date = $input['date']; // Already in Y-m-d format

        $query1 = DB::table('ealicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $query3 = DB::table('esblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query2 = DB::table('eblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query5 = DB::table('esalicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query4)->unionAll($query3)->unionAll($query2)->unionAll($query5),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }

    // ---------------------------------------------------------------------

    // -----------verifysblicence-----------------

    public function verifylicenseformsb_appl(Request $request)
    {


        $input = $request->all();

        // Convert dd-mm-yyyy to Y-m-d before validation
        if (!empty($input['date'])) {
            try {
                $input['date'] = Carbon::createFromFormat('d-m-Y', $input['date'])->format('Y-m-d');
            } catch (\Exception $e) {
            }
        }

        // Validate the converted input
        $validator = Validator::make($input, [
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter a valid date'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $licenseNumber = $input['license_number'];
        $date = $input['date']; // Already in Y-m-d format

        $query1 = DB::table('esblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $query3 = DB::table('ealicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query2 = DB::table('eblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query5 = DB::table('esalicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }


    // -----------verifysalicence-----------------

    public function verifylicenseformsa_appl(Request $request)
    {
        // dd($request->all());
        // exit;

        $input = $request->all();

        // Convert dd-mm-yyyy to Y-m-d before validation
        if (!empty($input['date'])) {
            try {
                $input['date'] = Carbon::createFromFormat('d-m-Y', $input['date'])->format('Y-m-d');
            } catch (\Exception $e) {
            }
        }

        // Validate the converted input
        $validator = Validator::make($input, [
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter a valid date'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $licenseNumber = $input['license_number'];
        $date = $input['date']; // Already in Y-m-d format

        $query1 = DB::table('esalicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $query3 = DB::table('ealicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query2 = DB::table('eblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query5 = DB::table('esblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }

    // -----------verifyeblicence-----------------

    public function verifylicenseformeb_appl(Request $request)
    {


        $input = $request->all();

        // Convert dd-mm-yyyy to Y-m-d before validation
        if (!empty($input['date'])) {
            try {
                $input['date'] = Carbon::createFromFormat('d-m-Y', $input['date'])->format('Y-m-d');
            } catch (\Exception $e) {
            }
        }

        // Validate the converted input
        $validator = Validator::make($input, [
            'license_number' => 'required|string|max:50',
            'date' => 'required|date',
        ], [
            'date.before' => 'Enter a valid date'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $licenseNumber = $input['license_number'];
        $date = $input['date']; // Already in Y-m-d format

        $query1 = DB::table('eblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $query3 = DB::table('ealicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query2 = DB::table('esalicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $query5 = DB::table('esblicense')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");

        $exists = DB::query()
            ->fromSub(
                $query1->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', (string) $licenseNumber)
            ->whereDate('expires_at', $date)
            ->exists();

        return response()->json([
            'exists' => $exists
        ]);
    }

    // QC DOB check--------------------
    public function checkLcAge(Request $request)
    {
        $cc = $request->cc_number;

        // Step 1: Find application from cl_forma_lic using lc number
        $license = DB::table('cl_forma_lic')->where('license_number', $cc)->first() ??
            DB::table('cl_forma_lic')->where('license_number', $cc)->first();

        if (!$license) {
            return response()->json(['status' => 'not_found']);
        }

        // Step 2: Get d_o_b from tnelb_application_tbl using application_id
        $applicant = DB::table('tnelb_application_tbl')
            ->where('application_id', $license->application_id)
            ->first();

        // dd($applicant->d_o_b);
        // exit;

        if (!$applicant || !$applicant->d_o_b) {
            return response()->json(['status' => 'not_found']);
        }

        // Step 3: Age calculation
        $dob = \Carbon\Carbon::parse($applicant->d_o_b);
        $age = $dob->diffInYears(now());

        if ($age > 75) {
            return response()->json(['status' => 'age_above_limit']);
        }

        return response()->json(['status' => 'ok']);
    }


    // ----------atleast one year validity--------------

    // --------checkvalidity_ea-----------------------

    public function checkCertificateValidity(Request $request)
    {
        // dd($request->all());
        // exit;
        $l_number = $request->l_number;
        $validity_date = $request->validity_date;

        $cert_order = $request->cert_order;

        $result = DB::selectOne(
            "SELECT * FROM check_certificate_validity_ea(:l_number, :validity_date, :cert_order)",
            [
                'l_number'      => $request->l_number,
                'validity_date' => $request->validity_date,
                'cert_order'    => (int) $request->cert_order,
            ]
        );

        return response()->json([
            'status' => $result->status,
            'msg' => $result->message,
            'form_name' => $result->result_license_name
        ]);
    }
    // tnelb_applicant_cl_staffdetails tnelb_applicant_cl_staffdetails

    // --------------------------------------------------------

    // b certificate check------------------
    public function checkCertificateValidity_b(Request $request)
    {
        // dd($request->all());
        // exit;
        $l_number = $request->l_number;
        $validity_date = $request->validity_date;

        $cert_order = $request->cert_order;

        $result = DB::selectOne(
            "SELECT * FROM check_certificate_validity_eb(:l_number, :validity_date, :cert_order)",
            [
                'l_number'      => $request->l_number,
                'validity_date' => $request->validity_date,
                'cert_order'    => (int) $request->cert_order,
            ]
        );

        return response()->json([
            'status' => $result->status,
            'msg' => $result->message,
            'form_name' => $result->result_license_name
        ]);
    }
    // ----------------------------------------------------------------------

    public function checkBankValidity(Request $request)
    {
        $bankValidity = $request->bank_validity;
        $appl_type = $request->appl_type;
        $old_application = $request->old_application;

        // BASIC VALIDATION
        if (!$bankValidity) {
            return response()->json([
                'status' => 'invalid_bank',
                'msg' => 'Bank Validity date is required.'
            ]);
        }

        try {
            $validityDate = Carbon::parse($bankValidity)->startOfDay();
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'invalid_bank',
                'msg' => 'Invalid Bank Validity date.'
            ]);
        }

        $today = Carbon::today();

        // MUST BE GREATER THAN TODAY
        if ($validityDate->lte($today)) {
            return response()->json([
                'status' => 'invalid_bank',
                'msg' => 'Bank Validity must be a future date.'
            ]);
        }

        // CHECK OLD APPLICATION BANK VALIDITY
        if (in_array($appl_type, ['A', 'R'])) {

            $bank_existingdata = Tnelb_banksolvency_a::where(
                'application_id',
                $old_application
            )->max('bank_validity');

            // dd($bank_existingdata); exit;

            if ($bank_existingdata) {
                // dd('Bank Validity must be greater than the old application Bank Validity date'); exit;

                $oldValidityDate = Carbon::parse($bank_existingdata)->startOfDay();

                if ($validityDate->lt($oldValidityDate)) {
                    return response()->json([
                        'status' => 'invalid_bank',
                        'msg' => 'Bank Validity must be greater than or equal to the old application Bank Validity date (' .
                            $oldValidityDate->format('d-m-Y') . ').'
                    ]);
                }
            }
        }

        // MUST HAVE AT LEAST 1 YEAR
        if ($validityDate->lt($today->copy()->addYear())) {
            return response()->json([
                'status' => 'invalid_bank',
                'msg' => 'Minimum 1 year required for Bank Solvency Validity Period.'
            ]);
        }

        return response()->json([
            'status' => 'valid',
            'msg' => 'Bank Validity is valid.'
        ]);
    }




    // --------------------------

    public function checkCertificateValidity_ea_a(Request $request)
    {
        // dd($request->all());
        // exit;



        $licenseNumber = trim($request->l_number);


        // $originalLicense = $licenseNumber;

        // ✅ Extract numeric part for DB comparison


        $validityDate  = $request->validity_date;
        $order         = (int) $request->cert_order; // 1,2,3...

        $isFirst = ($order === 1);

        // dd($licenseNumber);
        // exit;

        // -------------------------------
        // BASIC VALIDATION
        // -------------------------------
        if (!$licenseNumber) {
            return response()->json([
                'status' => 'invalid_license',
                'msg' => 'Certificate number is required.'
            ]);
        }

        // -------------------------------
        // FIRST CERTIFICATE RULE
        // -------------------------------
        if ($isFirst && !preg_match('/^C\d+$/i', $licenseNumber)) {
            return response()->json([
                'status' => 'invalid_license',
                'msg' => 'First certificate must be a valid C Certificate.'
            ]);
        }
        $licenseNumber = preg_replace('/[^0-9]/', '', $licenseNumber);

        // Normalize non-first
        if (!$isFirst) {
            $licenseNumber = preg_replace('/[^0-9]/', '', $licenseNumber);
        }

        // -------------------------------
        // CHECK FROM TABLES
        // -------------------------------
        $query1 = DB::table('wcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query2 = DB::table('whcert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query3 = DB::table('scert')->selectRaw("CAST(certno AS VARCHAR) AS license_number, vdate AS expires_at");
        $query4 = DB::table('cl_forma_lic')->selectRaw("CAST(license_number AS VARCHAR) AS license_number, expires_at");

        $license = DB::query()
            ->fromSub(
                $query1->unionAll($query2)->unionAll($query3)->unionAll($query4),
                'all_licenses'
            )
            ->where('license_number', $licenseNumber)
            ->first();

        if (!$license) {
            return response()->json([
                'status' => 'invalid_license',
                'msg' => 'Invalid certificate number or date.'
            ]);
        }

        // -------------------------------
        // DATE MATCH CHECK (ALL ROWS)
        // -------------------------------
        // if ($validityDate) {
        //     $entered = Carbon::parse($validityDate)->startOfDay();
        //     $dbDate  = Carbon::parse($license->expires_at)->startOfDay();

        //     if (!$entered->equalTo($dbDate)) {
        //         return response()->json([
        //             'status' => 'invalid_license',
        //             'msg' => 'Invalid certificate or validity date.'
        //         ]);
        //     }
        // }

        // -------------------------------
        // FIRST CERTIFICATE → 1 YEAR RULE
        // -------------------------------
        if ($isFirst) {
            // dd('11111');
            // exit;
            $dbDate  = Carbon::parse($validityDate);
            // dd($dbDate);
            // exit;
            $today = Carbon::today();
            if ($dbDate->lt($today->copy()->addYear())) {
                return response()->json([
                    'status' => 'less_than_one_year',
                    'msg' => 'Validity must be at least 1 year from today.'
                ]);
            }
        }

        return response()->json([
            'status' => 'valid'
        ]);
    }

    public function check_ealicence_validity_bk(Request $request)
    {

        dd($request->all());
        exit;
        try {

            $firstCertNo = $request->firstCertNo;
            $qc_validity_date = $request->qc_validity_date;
            $bank_validity = $request->bank_validity;
            $appl_type = $request->appl_type;
            $form_name = $request->form_name;


            $qc_validity_date = $request->qc_validity_date;
            $bank_validity    = $request->bank_validity;

            $result = DB::selectOne(
                "SELECT * FROM check_ealicence_validity(:form_name, :firstCertNo, :qc_validity_date, :bank_validity, appl_type)",
                [
                    'firstCertNo'   => $request->firstCertNo,
                    'qc_validity_date'   => $request->qc_validity_date,
                    'bank_validity' => $request->bank_validity,
                    'appl_type'     => $request->appl_type,
                    'form_code' => $request->form_name
                ]
            );

            return response()->json([
                'status'    => $result->status,                // OK / WARNING
                'msg'       => $result->message,               // warning text
                'form_name' => $result->result_license_name
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'ERROR',
                'msg'    => 'Validity check failed'
            ], 500);
        }
    }
    public function check_ealicence_validity(Request $request)
    {

    // dd($request->all()); exit;
        try {

            // ==========================================
            // STEP 1: EXISTING POSTGRESQL FUNCTION
            // ==========================================

            $result = DB::selectOne(
                "SELECT * FROM check_ealicence_validity(
                :form_code,
                :licence_no,
                :qc_validity,
                :bank_validity,
                :appl_type
            )",
                [
                    'form_code'     => $request->form_name,
                    'licence_no'    => $request->firstCertNo,
                    'qc_validity'   => $request->qc_validity_date,
                    'bank_validity' => $request->bank_validity,
                    'appl_type'     => $request->appl_type,
                ]
            );

            // ==========================================
            // STEP 2: EXISTING LICENCE VALIDITY DATE
            // ==========================================

            $licenceValidityDate = !empty($result->licence_validitydate)
                ? Carbon::parse($result->licence_validitydate)->subDay()
                : null;

            // ==========================================
            // STEP 3: GET QC CERTIFICATE NUMBER
            // ==========================================

            $staffCCNo = trim($request->staff_cc_no ?? '');

            $eightiethBirthday = null;
            $ageExpiryDate = null;
            $applicantDob = null;
            $ageExpiryApplied = false;

            if (!empty($staffCCNo)) {

                // Get latest active certificate
                $certificate = DB::table('cc_forms_cert')
                    ->where('certificate_no', $staffCCNo)
                    ->where('cert_status', 'A')
                    ->orderByDesc('cc_id')
                    ->first();

                if (!$certificate) {
                    return response()->json([
                        'status' => 'ERROR',
                        'message' => 'QC/QSC certificate not found: ' . $staffCCNo
                    ], 422);
                }

                // ==========================================
                // STEP 4: GET APPLICANT DETAILS
                // ==========================================

                $applicant = DB::table('cc_form_s_meta')
                    ->where('application_id', $certificate->application_id)
                    ->first();

                if (!$applicant) {
                    return response()->json([
                        'status' => 'ERROR',
                        'message' => 'Applicant details not found.'
                    ], 422);
                }

                // ==========================================
                // STEP 5: GET DATE OF BIRTH
                // ==========================================

                $applicantDob = DB::table('tnelb_registers')
                    ->where('login_id', $applicant->login_id)
                    ->value('date_of_birth');

                // if (empty($applicantDob)) {
                //     return response()->json([
                //         'status' => 'ERROR',
                //         'message' => 'Applicant date of birth not available.'
                //     ], 422);
                // }

                // ==========================================
                // STEP 6: CALCULATE 80TH BIRTHDAY
                // ==========================================

                $eightiethBirthday = Carbon::parse($applicantDob)
                    ->addYears(80);

                // One day before 80th birthday
                $ageExpiryDate = $eightiethBirthday
                    ->copy()
                    ->subDay();

                // ==========================================
                // STEP 7: COMPARE EXPIRY DATES
                // ==========================================

                if (
                    $licenceValidityDate === null ||
                    $ageExpiryDate->lt($licenceValidityDate)
                ) {

                    $licenceValidityDate = $ageExpiryDate->copy();

                    $ageExpiryApplied = true;
                }
            }

            // ==========================================
            // STEP 8: FINAL RESPONSE
            // ==========================================

            return response()->json([

                'status' => $result->status,

                'message' => $ageExpiryApplied
                    ? 'Licence validity is restricted due to the QC certificate holder reaching 80 years of age.'
                    : $result->based_on,

                'renewal_period' => $licenceValidityDate
                    ? $licenceValidityDate->format('Y-m-d')
                    : $result->renewal_period,

                'licence_validitydate' => $licenceValidityDate
                    ? $licenceValidityDate->format('Y-m-d')
                    : null,

                // QC certificate details
                'staff_cc_no' => $staffCCNo,

                // Applicant DOB
                'applicant_dob' => $applicantDob,

                // 80th birthday
                'eightieth_birthday' => $eightiethBirthday
                    ? $eightiethBirthday->format('Y-m-d')
                    : null,

                // One day before 80th birthday
                'age_expiry_date' => $ageExpiryDate
                    ? $ageExpiryDate->format('Y-m-d')
                    : null,

                // Whether age restriction determines final expiry
                'age_expiry_applied' => $ageExpiryApplied,

            ]);
        } catch (\Exception $e) {

            return response()->json([
                'status'  => 'ERROR',
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function check_ealicence_validity_bk05112026(Request $request)
    {
        //     dd($request->all());
        // exit;
        try {

            $result = DB::selectOne(
                "SELECT * FROM check_ealicence_validity(
                :form_code,
                :licence_no,
                :qc_validity,
                :bank_validity,
                :appl_type
            )",
                [
                    'form_code'     => $request->form_name,
                    'licence_no'    => $request->firstCertNo,
                    'qc_validity'   => $request->qc_validity_date,
                    'bank_validity' => $request->bank_validity,
                    'appl_type'     => $request->appl_type,
                ]
            );

            return response()->json([
                'status'         => $result->status,
                'message'        => $result->based_on,
                'renewal_period' => $result->renewal_period,
                'licence_validitydate' => $result->licence_validitydate
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'ERROR',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
