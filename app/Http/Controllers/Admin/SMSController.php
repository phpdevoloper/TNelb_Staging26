<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tnelb_sms_tbl;
use App\Models\Tnelb_sms_title;
use App\Models\Tnelb_sms_title as ModelsTnelb_sms_title;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

use Illuminate\Support\Facades\Validator;

class SMSController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */


    protected $userId;
    protected $today;
    public function __construct()
    {


        $this->middleware(function ($request, $next) {
            if (!Auth::check()) {
                // Not logged in
                return redirect()->route('login');
            }

            // If logged in, store the user ID
            $this->userId = Auth::id();

            return $next($request);
        });

        $this->today = now()->toDateString();
    }

    public function index()
    {
        $sms_title = Tnelb_sms_title::all();

        $sms_title = Tnelb_sms_title::where('status', 1)

            ->orderBy('created_at', 'asc')
            ->get();

        // dd($sms_title); exit;


        return view('admincms.sms.index', compact('sms_title'));
    }

    public function smsshow()
    {

        $sms_title = Tnelb_sms_title::where('status', 1)
            ->orderBy('title_name')
            ->get();

       $sms_data = Tnelb_sms_tbl::orderBy('id', 'ASC')->get();

        // $sms_data = DB::table('tnelb_sms_tbl as sms')
        //     ->leftJoin(
        //         (new Tnelb_sms_title())->getTable() . ' as title',
        //         'title.id',
        //         '=',
        //         'sms.templ_id'
        //     )
        //     ->select(
        //         'sms.id',
        //         'sms.templ_id',
        //         'sms.templ_msg',
        //         'sms.status',
        //         'sms.created_at',
        //         'sms.title',
        //         'title.title_name as title'
        //     )
        //     ->orderByDesc('sms.id')
        //     ->get();

        // dd($sms_title-); exit;



        return view('admincms.sms.sms_templ', compact('sms_title', 'sms_data'));
    }



    public function storetitle(Request $request)
    {
        // Normalize title before validation
        $request->merge([
            'title_name' => strtoupper(trim($request->input('title_name', '')))
        ]);

        $tableName = (new Tnelb_sms_title())->getTable();

        $validator = Validator::make($request->all(), [
            'title_name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique($tableName, 'title_name'),
            ],
        ], [
            'title_name.required' => 'Please enter SMS Template Title Name.',
            'title_name.min'      => 'Title must contain at least 2 characters.',
            'title_name.max'      => 'Title cannot exceed 255 characters.',
            'title_name.unique'   => 'SMS Template Title already exists.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $form_module = Tnelb_sms_title::create([
                'title_name' => $request->title_name,
                'created_by' => $this->userId,
                'updated_by' => $this->userId,
                'status'     => 1,
                'ipaddress'  => $request->ip(),
            ]);

            return response()->json([
                'message' => 'SMS Template Title added successfully.',
                'data' => [
                    'id'         => $form_module->id,
                    'title_name' => $form_module->title_name,
                    'status'     => $form_module->status,
                    'created_at' => $form_module->created_at
                        ? $form_module->created_at->format('d-m-Y')
                        : '',
                ]
            ], 200);
        } catch (\Illuminate\Database\QueryException $e) {

            \Log::error('SMS Title Insert Error', [
                'message' => $e->getMessage(),
                'sql'     => $e->getSql(),
                'bindings' => $e->getBindings(),
            ]);

            return response()->json([
                'errors' => [
                    'title_name' => [$e->getMessage()]
                ]
            ], 500);
        }
    }

public function updateStatus(Request $request)
{
    $validator = Validator::make($request->all(), [

        'id' => 'required|integer|exists:tnelb_sms_tbl,id',

        'status' => 'required|in:0,1',

    ]);

    if ($validator->fails()) {

        return response()->json([
            'message' => 'Invalid SMS Template details.',
            'errors' => $validator->errors()
        ], 422);
    }

    try {

        $sms = Tnelb_sms_tbl::findOrFail($request->id);

        $sms->status = $request->status;
        $sms->save();

        return response()->json([

            'message' => 'SMS Template status updated successfully.',

            'status' => $sms->status,

        ], 200);

    } catch (\Throwable $e) {

        Log::error('SMS Template Status Update Error', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        return response()->json([
            'message' => 'Unable to update SMS Template status.'
        ], 500);
    }
}
    // public function storetempl(Request $request)
    // {
    //     $titleTable = (new Tnelb_sms_title())->getTable();

    //     $validator = Validator::make($request->all(), [

    //         'templ_id' => [
    //             'required',
    //             'integer',
    //             Rule::exists($titleTable, 'id'),
    //         ],

    //         'templ_msg' => 'required|string|max:1000',

    //     ], [

    //         'templ_id.required' => 'Please select SMS Template Title.',
    //         'templ_id.exists'   => 'Selected SMS Template Title is invalid.',
    //         'templ_msg.required' => 'Please enter SMS Template Message.',
    //         'templ_msg.max'      => 'SMS Template Message cannot exceed 1000 characters.',

    //     ]);

    //     if ($validator->fails()) {

    //         return response()->json([
    //             'errors' => $validator->errors()
    //         ], 422);
    //     }

    //     try {

    //         $sms = Tnelb_sms_tbl::create([

    //             'templ_id'  => $request->templ_id,
    //             'templ_msg' => trim($request->templ_msg),
    //             'status'    => '1',

    //         ]);

    //         $titleName = Tnelb_sms_title::where('id', $sms->templ_id)
    //             ->value('title_name');

    //         return response()->json([

    //             'message' => 'SMS Template added successfully.',

    //             'data' => [

    //                 'id'         => $sms->id,
    //                 'templ_id'   => $sms->templ_id,
    //                 'title'      => $titleName,
    //                 'templ_msg'  => $sms->templ_msg,
    //                 'status'     => $sms->status,
    //                 'created_at' => $sms->created_at
    //                     ? $sms->created_at->format('d-m-Y')
    //                     : '',

    //             ]

    //         ], 200);
    //     } catch (\Exception $e) {

    //         Log::error('SMS Template Insert Error', [
    //             'message' => $e->getMessage(),
    //             'trace'   => $e->getTraceAsString(),
    //         ]);

    //         return response()->json([

    //             'message' => 'Unable to save SMS Template.',
    //             'errors' => [
    //                 'templ_msg' => ['Database error: ' . $e->getMessage()]
    //             ]

    //         ], 500);
    //     }
    // }

    public function storetempl(Request $request)
    {

    // dd($request->all()); exit;
        $titleTable = (new Tnelb_sms_title())->getTable();

        // Validate request
        $validator = Validator::make($request->all(), [

            'title_id' => [
                'required',
                'integer',
                Rule::exists($titleTable, 'id'),
            ],

            'templ_msg' => 'required|string|max:1000',

        ], [

            'title_id.required' => 'Please select SMS Template Title.',
            'title_id.exists' => 'Selected SMS Template Title is invalid.',
            'templ_msg.required' => 'Please enter SMS Template Message.',
            'templ_msg.max' => 'SMS Template Message cannot exceed 1000 characters.',

        ]);

        if ($validator->fails()) {

            return response()->json([
                'errors' => $validator->errors()
            ], 422);
        }

        try {

            $sms = DB::transaction(function () use ($request) {

                /*
             * Get latest Template ID.
             * Lock the latest existing row instead of using
             * MAX() with FOR UPDATE.
             */
                $lastTemplate = Tnelb_sms_tbl::orderBy('templ_id', 'desc')
                    ->lockForUpdate()
                    ->first();

                // Generate next Template ID
                $newTemplateId = ($lastTemplate->templ_id ?? 0) + 1;
                $titleName = ModelsTnelb_sms_title::where('id', $request->title_id)
                                ->value('title_name');
                // Insert SMS Template
                return Tnelb_sms_tbl::create([

                    'templ_id' => $newTemplateId,

                    'title' => $titleName,

                    'templ_msg' => trim($request->templ_msg),

                    'status' => '1',

                    // Uncomment if tnelb_sms_tbl has title_id column
                    // 'title_id' => $request->title_id,

                ]);
            });

            // Get SMS Title Name
            $titleName = ModelsTnelb_sms_title::where('id', $request->title_id)
                ->value('title_name');

                // dd($titleName); exit;

            return response()->json([

                'message' => 'SMS Template added successfully.',

                'data' => [

                    'id' => $sms->id,

                    'templ_id' => $sms->templ_id,

                    'title' => $titleName,

                    'templ_msg' => $sms->templ_msg,

                    'status' => $sms->status,

                    'created_at' => $sms->created_at
                        ? $sms->created_at->format('d-m-Y')
                        : '',

                ]

            ], 200);
        } catch (\Throwable $e) {

            Log::error('SMS Template Insert Error', [

                'message' => $e->getMessage(),

                'file' => $e->getFile(),

                'line' => $e->getLine(),

            ]);

            return response()->json([

                'message' => 'Unable to save SMS Template.',

                'error' => $e->getMessage(),

                'file' => $e->getFile(),

                'line' => $e->getLine(),

            ], 500);
        }
    }
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }
}
