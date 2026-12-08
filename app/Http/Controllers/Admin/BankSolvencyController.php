<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\BankSolvency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankSolvencyController extends Controller
{
    public function index()
    {
        $banksolvency = BankSolvency::where('status', '1')->first();

        return view('admincms.banksolvency.index', compact('banksolvency'));
    }

    public function banksolvency_store(Request $request)
    {
        $request->validate([
            'banksolvency' => [
                'required',
                'string',
                'max:15',
                'regex:/^(?=.{1,15}$)\d+(\.\d{1,2})?$/'
            ],
            'updated_by' => 'required|string|max:20',
        ], [
            'banksolvency.required' => 'Please enter Bank Solvency Amount.',
            'banksolvency.regex' => 'Please enter a valid amount.',
            'banksolvency.max' => 'Maximum 15 characters are allowed.',
        ]);

        try {

            DB::transaction(function () use ($request) {

                // Deactivate previous active records
                DB::table('mst_bank_solvency')
                    ->where('status', 1)
                    ->update([
                        'status' => 0,
                        'updated_at' => now()
                    ]);

                // Insert new active record
                DB::table('mst_bank_solvency')->insert([
                    'amount'     => $request->banksolvency,
                    'updated_by' => $request->updated_by,
                    'ipaddress'  => $request->ip(),
                    'status'     => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            return response()->json([
                'status'  => true,
                'message' => 'Bank Solvency Amount saved successfully.'
            ]);
        } catch (\Exception $e) {

            \Log::error('Bank Solvency Store Error: ' . $e->getMessage());

            return response()->json([
                'status'  => false,
                'message' => 'Unable to save Bank Solvency Amount.'
            ], 500);
        }
    }
}
