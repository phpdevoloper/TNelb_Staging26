<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CertificatedatechangeController extends BaseController
{
    // -------licence_date-------------------------

    public function index()
    {

        // $s_cert = DB::table('scert')->get();
        // $w_cert = DB::table('wcert')->get();

        $s_cert = DB::table('scert')


            ->orderBy('sno', 'asc')
            ->take(30)
            ->get();

        $w_cert = DB::table('wcert')
            ->orderBy('sno', 'asc')
            ->take(30)
            ->get();


        // $w_cert = DB::table('wcert')


        // ->orderBy('sno', 'asc')
        // ->get();

        return view('user_login.license_datechange.previous_licence_date_change', compact('s_cert', 'w_cert'));
    }


    public function getExpiry(Request $request)
    {

        // dd($request->all());
        // exit;
        $table = $request->type === 'S' ? 'scert' : 'wcert';

        $data = DB::table($table)
            ->where('certno', $request->certno)
            ->first();

        return response()->json([
            'vdate' => $data->vdate ?? null
        ]);
    }

    public function updateExpiry(Request $request)
    {
        $table = $request->type === 'S' ? 'scert' : 'wcert';

        DB::table($table)
            ->where('certno', $request->certno)
            ->update([
                'vdate' => $request->vdate
            ]);

        return response()->json(['status' => 'success']);
    }


    public function dob_change()
    {

        $registers = DB::table('tnelb_registers')
            ->get();

        return view('user_login.dob_change.index', compact('registers'));
    }

    public function getUserDob(Request $request)
    {
        $user = DB::table('tnelb_registers')
            ->where('mobile', $request->user_name)
            ->select('date_of_birth')
            ->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ]);
        }

        return response()->json([
            'success' => true,
            'dob' => $user->date_of_birth
        ]);
    }

    public function updateUserDob(Request $request)
    {
        $request->validate([
            'user_name' => 'required',
            'dob' => 'required|date',
        ]);

        $updated = DB::table('tnelb_registers')
            ->where('mobile', $request->user_name)
            ->update([
                'date_of_birth' => $request->dob,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Date of Birth updated successfully.',
        ]);
    }
}
