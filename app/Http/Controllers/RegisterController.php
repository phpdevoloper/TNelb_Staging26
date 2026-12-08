<?php

namespace App\Http\Controllers;

use App\Models\Admin\BankSolvency;
use App\Models\Admin\Mst_equipment_tbl;
use App\Models\Admin\TnelbFee;
use App\Models\CC_Education;
use App\Models\CC_Experience;
use App\Models\CC_Forms_Meta;
use App\Models\CC_Proof_doc;
use App\Models\EA_Application_model;
use App\Models\MstLicence;
use App\Models\OtpVerification;
use App\Models\Register;
use App\Services\Competency\CompetencyCertificateService;
use App\Services\Competency\FormPSchema;
use App\Services\Competency\FormWHSchema;
use App\Services\Competency\FormWSchema;
use App\Services\FormS\FormSApplicationWorkflowService;
use App\Services\FormS\FormSProofDocumentService;
use App\Services\FormS\SensitiveProofCryptService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\SMSTemplateService;
class RegisterController extends BaseController
{
    protected $today;

    // TESTING values — restore to 30 seconds / 5 per hour before go-live.
    private const OTP_RESEND_SECONDS = 20;

    private const OTP_HOURLY_CAP = 20;

    public function __construct()
    {
        parent::__construct();
        $this->middleware('web');
        $this->today = Carbon::today()->toDateString();
    }

    public function register()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('register');
    }

    /**
     * Check if the mobile number is valid and unique
     *
     * @return JsonResponse
     */
    public function checkMobile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mobile' => 'required|digits:10|unique:tnelb_registers,mobile',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mobile number is valid',
        ], 200);
    }

    /**
     * Generate OTP for the mobile number
     *
     * @return JsonResponse
     */
    public function generateOtp(
                Request $request,
                SMSTemplateService $smsTemplateService
            ) 
    {
        $validator = Validator::make($request->all(), [
            'mobile' => 'required|digits:10|unique:tnelb_registers,mobile',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $mobile = $request->mobile;

        // Get latest OTP record for this mobile
        $lastOtp = DB::table('sms_register_tbl_temp_user')
            ->where('mobile', $mobile)
            ->latest('id')
            ->first();

        // Check 30-minute block
        if (
            $lastOtp &&
            $lastOtp->blocked_until &&
            now()->lt($lastOtp->blocked_until)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Too many incorrect OTP attempts. Please try again after 30 minutes.',
                'blocked_until' => $lastOtp->blocked_until,
            ], 429);
        }

        // Preserve attempts across OTP resends unless the lock period has expired
        $failedAttempts = 0;

        if ($lastOtp && $lastOtp->blocked_until === null) {
            $failedAttempts = (int) $lastOtp->failed_attempts;
        }

        // Generate OTP
        $otp = (string) random_int(100000, 999999);
        $otpExpiry = now()->addMinutes(5);

        // Fetch SMS template
        $smsMessage = $smsTemplateService->generateMessage(1, [
            'var' => $otp
        ]);

        try {
            // Insert OTP record
           DB::table('sms_register_tbl_temp_user')->insert([
                'mobile' => $mobile,
                'otp' => $otp,
                'otp_expiry' => $otpExpiry,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'failed_attempts' => $failedAttempts,
                'attempts' => 0,
                'is_verified' => 0,
                'blocked_until' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /*
         * SEND SMS HERE
         * Mobile: $mobile
         * Message: $smsMessage
         * Connect your actual SMS gateway here.
         */

         return response()->json([
                'success' => true,
                'message' => 'OTP generated successfully.',
                'otp' => $otp, // Testing only; remove in production.
                'toast' => $smsMessage,
                'otp_expiry' => $otpExpiry,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('OTP generation error', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to generate OTP.',
            ], 500);
        }
    }
    /**
     * Verify OTP for the mobile number
     *
     * @return JsonResponse
     */

   
public function verifyOtp(Request $request)
{
    $validator = Validator::make($request->all(), [
        'mobile' => 'required|digits:10',
        'otp' => 'required|digits:6',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'errors' => $validator->errors(),
        ], 422);
    }

    $mobile = $request->mobile;
    $enteredOtp = (string) $request->otp;

    try {

        $result = DB::transaction(function () use ($mobile, $enteredOtp, $request) {

            // Fetch latest OTP record and lock it
            $otpRecord = DB::table('sms_register_tbl_temp_user')
                ->where('mobile', $mobile)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (!$otpRecord) {
                return [
                    'success' => false,
                    'message' => 'OTP not found. Please generate a new OTP.',
                    'status' => 404,
                ];
            }

            // Check whether mobile is blocked
            if (
                $otpRecord->blocked_until &&
                now()->lt($otpRecord->blocked_until)
            ) {
                return [
                    'success' => false,
                    'message' => 'You have entered an incorrect OTP 3 times. Please try again after 1 minute.',
                    'blocked_until' => $otpRecord->blocked_until,
                    'status' => 429,
                ];
            }

            // Check OTP expiry
            if (now()->greaterThan($otpRecord->otp_expiry)) {
                return [
                    'success' => false,
                    'message' => 'OTP has expired. Please generate a new OTP.',
                    'status' => 400,
                ];
            }

            // Check whether OTP is already verified
            if ($otpRecord->verified_at) {
                return [
                    'success' => false,
                    'message' => 'OTP has already been verified.',
                    'status' => 400,
                ];
            }

            // Calculate previous attempts
            $failedAttempts = (int) $otpRecord->failed_attempts;
            $totalAttempts = (int) $otpRecord->attempts;

            // Verify OTP
            if (!hash_equals((string) $otpRecord->otp, $enteredOtp)) {

                $failedAttempts++;
                $totalAttempts++;

                $blockedUntil = null;

                if ($failedAttempts >= 3) {
                    $blockedUntil = now()->addMinute();
                }

                // INSERT new record instead of UPDATE
                DB::table('sms_register_tbl_temp_user')->insert([
                    'mobile' => $mobile,
                    'otp' => $otpRecord->otp,
                    'otp_expiry' => $otpRecord->otp_expiry,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'attempts' => $totalAttempts,
                    'failed_attempts' => $failedAttempts,
                    'is_verified' => 0,
                    'verified_at' => null,
                    'blocked_until' => $blockedUntil,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($failedAttempts >= 3) {
                    return [
                        'success' => false,
                        'message' => 'You have entered an incorrect OTP 3 times. OTP verification is blocked for 1 minute.',
                        'attempts' => $totalAttempts,
                        'blocked_until' => $blockedUntil,
                        'status' => 429,
                    ];
                }

                return [
                    'success' => false,
                    'message' => 'Invalid OTP. ' . (3 - $failedAttempts) . ' attempt(s) remaining.',
                    'attempts' => $totalAttempts,
                    'attempts_remaining' => 3 - $failedAttempts,
                    'status' => 400,
                ];
            }

            // OTP correct
            $totalAttempts++;

            // INSERT new verified record instead of UPDATE
            DB::table('sms_register_tbl_temp_user')->insert([
                'mobile' => $mobile,
                'otp' => $otpRecord->otp,
                'otp_expiry' => $otpRecord->otp_expiry,
                 'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'attempts' => $totalAttempts,
                'failed_attempts' => 0,
                'is_verified' => 1,
                'verified_at' => now(),
                'blocked_until' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => 'Mobile number verified successfully.',
                'attempts' => $totalAttempts,
                'is_verified' => 1,
                'status' => 200,
            ];

        });

        $status = $result['status'];
        unset($result['status']);

        return response()->json($result, $status);

    } catch (\Throwable $e) {

        Log::error('OTP verification error', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Unable to verify OTP. Please try again.',
        ], 500);
    }
}

    public function verifyOtp_bk(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mobile' => 'required|digits:10',
            'otp' => 'required|digits:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $mobile = $request->input('mobile');
        $otp = $request->input('otp');

        $otpRecord = OtpVerification::where('mobile', $mobile)->first();

        if (! $otpRecord) {
            return response()->json([
                'success' => false,
                'message' => 'OTP not found. Please request a new OTP.',
            ], 422);
        }

        // Check if OTP has expired
        if ($otpRecord->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'OTP has expired. Please request a new OTP.',
            ], 422);
        }

        // Atomically count this attempt; parallel requests cannot exceed the limit.
        $claimed = OtpVerification::where('id', $otpRecord->id)
            ->where('attempts', '<', 5)
            ->increment('attempts');

        if ($claimed === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Too many failed attempts. Please request a new OTP.',
            ], 429);
        }

        // Check OTP value (constant-time)
        if (! hash_equals((string) $otpRecord->otp, (string) $otp)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP. Please try again.',
            ], 422);
        }

        // Mark OTP as verified and bind it to this browser session
        $otpRecord->markAsVerified();
        $request->session()->put('otp_verified_mobile', $mobile);

        return response()->json([
            'success' => true,
            'message' => 'OTP verified successfully. Proceed to registration.',
        ], 200);
    }

    public function store(Request $request,  SMSTemplateService $smsTemplateService)
    {
        $mobile = $request->input('mobile');

        // Check if OTP was verified for this mobile
        // $otpRecord = OtpVerification::where('mobile', $mobile)->first();
        $otpRecord = DB::table('sms_register_tbl_temp_user')
            ->where('mobile', $mobile)
            ->orderByDesc('id')
            ->first();

        // Check whether the latest OTP has been verified
        if (!$otpRecord || (int) $otpRecord->is_verified !== 1) {
            return response()->json([
                'success' => false,
                'message' => 'Please verify your OTP first.',
            ], 422);
        }

        // The form posts DD-MM-YYYY; normalise to YYYY-MM-DD so validation and the
        // date column never depend on how the DB/PHP parse ambiguous day-month order.
        $dobYmd = \App\Casts\CalendarDate::ymd($request->input('date_of_birth'));
        if ($dobYmd !== null) {
            $request->merge(['date_of_birth' => $dobYmd]);
        }

        $validator = Validator::make($request->all(), [
            'salutation' => 'required|in:Mr,Mrs,Ms,Dr',
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'date_of_birth' => 'required|date|before:today|after_or_equal:1935-01-01',
            'gender' => 'required|string',
            'mobile' => ['required', 'digits:10', Rule::unique('tnelb_registers', 'mobile')],
            'email' => [
                'nullable',
                'email',
                Rule::unique('tnelb_registers', 'email'),
            ],
            'address_line1' => 'required|string|max:100',
            'address_line2' => 'nullable|string|max:100',
            'city' => 'required|string|max:50',
            'state' => 'required|string|max:255',
            'district' => 'nullable|required_if:state,Tamil Nadu|string|max:255',
            'pincode' => 'required|digits:6',
        ], [
            'date_of_birth.date' => 'Date of birth must be a valid date.',
            'date_of_birth.before' => 'Date of birth must be in the past.',
            'date_of_birth.after_or_equal' => 'Year of birth cannot be earlier than 1935.',
        ]);

        // Add custom validation using after callback
        $validator->after(function ($validator) {
            $dob = $validator->getData()['date_of_birth'] ?? null;
            if ($dob) {
                $dobDate = Carbon::parse($dob);
                $age = $dobDate->diffInYears(Carbon::now());
                if ($age < 18) {
                    $validator->errors()->add('date_of_birth', 'You must be at least 18 years old to register.');
                }
            }

            $firstName = $validator->getData()['first_name'] ?? '';
            $lastName = $validator->getData()['last_name'] ?? '';
            if ($firstName && $lastName && $dob && !$validator->errors()->has('date_of_birth')) {
                $combinedName = strtoupper(preg_replace('/\s+/', '', $firstName . $lastName));
                $existing = Register::whereRaw("UPPER(REPLACE(CONCAT(first_name, last_name), ' ', '')) = ?", [$combinedName])
                    ->whereDate('date_of_birth', $dob)
                    ->first();
                if ($existing) {
                    $validator->errors()->add('last_name', 'An applicant with the same name and date of birth is already registered.');
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        // Generate Login ID
        $latestRecord = Register::latest('id')->first();
        if ($latestRecord && preg_match('/tnelb_(\d+)/', $latestRecord->login_id, $matches)) {
            $newRecord = (int) $matches[1] + 1;
        } else {
            $newRecord = 1120;
        }
        $newLoginId = 'tnelb_' . $newRecord;

        // Create registration record
    // Create registration record
            $register = Register::create([
                'salutation' => $validated['salutation'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'],
                'mobile' => $mobile,
                'email' => $validated['email'] ?? null,
                'address_line1' => $validated['address_line1'],
                'address_line2' => $validated['address_line2'] ?? null,
                'city' => $validated['city'],
                'state' => $validated['state'],
                'district' => filled($validated['district'] ?? null) ? $validated['district'] : 0,
                'pincode' => $validated['pincode'],
                'login_id' => $newLoginId,
            ]);

            // Generate SMS Template
            $smsMessage = $smsTemplateService->generateMessage(2, [
                'var1' => $mobile
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Registration successful!',
                'login_id' => $newLoginId,
                'mobile' => $mobile,
                'temp_msg' => $smsMessage,
            ], 200);

    
    }

    public function user_login()
    {
        return view('user_login.index');
    }

    public function cc_renew_form($appl_id)
    {

        if (! Auth::check()) {
            return redirect()->route('logout');
        }

        if (! $appl_id) {
            return redirect()->route('dashboard')->with('error', 'Application ID is required.');
        }
        $application = CC_Forms_Meta::findByApplicationId((string) $appl_id);
        if (! $application) {
            return redirect()->route('dashboard')->with('error', 'Application not found.');
        }

        if (
            FormWSchema::isFormW($application->form_name ?? '')
            && ! request()->attributes->get(FormWSchema::VIA_CONTROLLER_ATTR)
        ) {
            return app(FormWController::class)->renew($appl_id);
        }

        if (
            FormWHSchema::isFormWH($application->form_name ?? '')
            && ! request()->attributes->get(FormWHSchema::VIA_CONTROLLER_ATTR)
        ) {
            return app(FormWHController::class)->renew($appl_id);
        }

        if (FormPSchema::isFormP($application->form_name ?? '')) {
            return app(FormPController::class)->renew_form_p($appl_id);
        }

        $loginId = Auth::user()->login_id ?? session('login_id');
        if ($loginId && (string) ($application->login_id ?? '') !== (string) $loginId) {
            return redirect()->route('dashboard')->with('error', 'You can only renew your own application.');
        }

        if (app(FormController::class)->renewalAlreadyInProgress((string) $appl_id, (string) $loginId)) {
            return redirect()->route('dashboard')->with('error', 'A renewal application is already in progress for this certificate.');
        }

        $master = app(FormSApplicationWorkflowService::class)->masterApplication($application);
        $masterApplicationId = (string) $master->application_id;
        $formName = (string) ($application->form_name ?? 'S');

        $application_details = (object) $application->toArray();
        $application_details->license_name = $application_details->license_name
            ?? $application_details->certificate_name
            ?? null;
        $application_details->applicants_address = $application_details->applicants_address
            ?? $application_details->applicant_address
            ?? null;
        $application_details->previously_number = $application_details->previously_number
            ?? $application_details->previous_scc_no
            ?? null;
        $application_details->previously_issue_date = $application_details->previously_issue_date
            ?? $application_details->first_issue_date
            ?? null;
        $application_details->previously_valid_from = $application_details->previously_valid_from
            ?? $application_details->scc_from_date
            ?? null;
        $application_details->previously_valid_to = $application_details->previously_valid_to
            ?? $application_details->scc_to_date
            ?? null;
        $application_details->previously_date = $application_details->previously_date
            ?? $application_details->previously_valid_to
            ?? $application_details->scc_to_date
            ?? null;
        $application_details->competency_certificate_no = $application_details->competency_certificate_no
            ?? $application_details->wcc_no
            ?? null;
        $application_details->certificate_no = $application_details->certificate_no
            ?? $application_details->wcc_no
            ?? null;
        $application_details->certificate_issue_date = $application_details->certificate_issue_date
            ?? $application_details->wcc_issue_date
            ?? null;
        $application_details->certificate_valid_from = $application_details->certificate_valid_from
            ?? $application_details->wcc_from
            ?? null;
        $application_details->certificate_valid_to = $application_details->certificate_valid_to
            ?? $application_details->wcc_to
            ?? null;
        $application_details->certificate_date = $application_details->certificate_date
            ?? $application_details->certificate_valid_to
            ?? $application_details->wcc_to
            ?? null;
        $application_details->id = $application_details->id ?? $application_details->app_id ?? null;
        $application_details->license_verify = isset($application_details->license_verify)
            ? (int) $application_details->license_verify
            : (! empty($application_details->previously_number) ? 1 : 0);
        $application_details->cert_verify = isset($application_details->cert_verify)
            ? (int) $application_details->cert_verify
            : (! empty($application_details->competency_certificate_no) ? 1 : 0);

        $proofCrypt = app(SensitiveProofCryptService::class);
        $proofRows = CC_Proof_doc::where('application_id', $appl_id)
            ->whereIn('proof_name', [
                FormSProofDocumentService::PROOF_PAN,
            ])
            ->get();
        foreach ($proofRows as $proof) {
            $proofName = strtoupper(trim((string) ($proof->proof_name ?? '')));
            $proofNo = $proofCrypt->decryptProofNumber($proof->proof_no ?? null);
            if ($proofName === FormSProofDocumentService::PROOF_PAN) {
                if ($proofNo !== null && $proofNo !== '') {
                    $application_details->pancard = $proofNo;
                }
                if (! empty($proof->proof_doc)) {
                    $application_details->pan_doc = $proof->proof_doc;
                    $application_details->pancard_doc = $proof->proof_doc;
                }
            }
        }

        $licence_name = MstLicence::where('status', 1)
            ->where(function ($q) use ($formName, $application_details) {
                $q->where('form_code', $formName);
                if (! empty($application_details->certificate_name)) {
                    $q->orWhere('cert_licence_code', $application_details->certificate_name);
                }
            })
            ->first();

        if (! $licence_name) {
            abort(504, 'Form Not Found..');
        }

        $fees_details = TnelbFee::where('cert_licence_id', $licence_name->id)
            ->whereDate('start_date', '<=', $this->today)
            ->select('fees', 'start_date')
            ->orderByDesc('start_date')
            ->first();

        $edu_details = CC_Education::where('application_id', $appl_id)
            ->orderByDesc('year_of_passing')
            ->get()
            ->map(function (CC_Education $edu) {
                $row = (object) $edu->toArray();
                $row->id = $edu->edu_id;
                $row->month_of_passing = $row->month_of_passing ?? $row->month_passing ?? null;

                return $row;
            });

        $exp_details = CC_Experience::where('application_id', $appl_id)
            ->orderBy('exp_id')
            ->get()
            ->map(function (CC_Experience $exp) {
                $row = (object) $exp->toArray();
                $row->id = $exp->exp_id;
                $row->exp_id = $exp->exp_id;
                $row->support_document = $exp->support_document ?? $exp->upload_document ?? null;
                $row->upload_document = $row->support_document;
                $row->releive_document = $exp->relieve_document ?? $exp->releive_document ?? null;
                $row->relieve_document = $row->releive_document;

                return $row;
            });

        $apps_doc = CC_Proof_doc::where('application_id', $appl_id)->get();

        $certService = app(CompetencyCertificateService::class);
        $license_details = $certService->asLicenseDetails($appl_id, $formName)
            ?? $certService->asLicenseDetails((string) $application->application_id, $formName);

        $issuedForRenew = $license_details
            ? trim((string) ($license_details->license_number ?? $license_details->certificate_no ?? ''))
            : '';
        if ($issuedForRenew === '') {
            $issuedForRenew = trim((string) ($application_details->certificate_no ?? $application_details->wcc_no ?? ''));
        }
        if ($issuedForRenew !== '') {
            if (! $license_details) {
                $license_details = (object) [
                    'license_number' => $issuedForRenew,
                    'certificate_no' => $issuedForRenew,
                ];
            } else {
                if (trim((string) ($license_details->license_number ?? '')) === '') {
                    $license_details->license_number = $issuedForRenew;
                }
                if (trim((string) ($license_details->certificate_no ?? '')) === '') {
                    $license_details->certificate_no = $issuedForRenew;
                }
            }
            // Prefill Q8 (SCC being renewed) when meta has no previous_scc_no yet.
            if (trim((string) ($application_details->previously_number ?? '')) === '') {
                $application_details->previously_number = $issuedForRenew;
                $application_details->previous_scc_no = $issuedForRenew;
                $application_details->license_verify = 1;
            }
            if (empty($application_details->previously_issue_date) && ! empty($license_details->valid_from ?? $license_details->valid_from ?? null)) {
                $application_details->previously_issue_date = $license_details->valid_from ?? $license_details->valid_from;
            }
            if (empty($application_details->previously_valid_from) && ! empty($license_details->valid_from)) {
                $application_details->previously_valid_from = $license_details->valid_from;
            }
            if (empty($application_details->previously_valid_to) && ! empty($license_details->valid_to ?? $license_details->valid_to ?? null)) {
                $application_details->previously_valid_to = $license_details->valid_to ?? $license_details->valid_to;
                $application_details->previously_date = $application_details->previously_valid_to;
            }
        }

        $proofService = app(FormSProofDocumentService::class);
        $applicant_photo = $proofService->loadPhotoForView($appl_id)
            ?? (object) ['upload_path' => ''];
        $proof_doc = $proofService->loadSignForView($appl_id)
            ?? (object) ['uploaded_doc' => ''];

        $applicationid = $appl_id;

        return view('user_login.renew-form', compact(
            'applicationid',
            'application_details',
            'edu_details',
            'exp_details',
            'apps_doc',
            'license_details',
            'applicant_photo',
            'proof_doc',
            'licence_name',
            'fees_details'
        ));
    }

    public function apply_form_s()
    {
        if (! Auth::check()) {
            return redirect()->route('logout');
        }
        $authUser = Auth::user();

        $user = [
            'user_id' => $authUser->login_id,
            'salutation' => $authUser->salutation,
            'applicant_name' => $authUser->first_name . ' ' . $authUser->last_name,
        ];
        // var_dump($user);die;

        // $check_applications = Mst_Form_s_w::where('login_id', $user_id)
        //         ->where('form_name', 'S')
        //         ->exists();

        // if ($check_applications) {
        //     return redirect()->route('dashboard')->with('already_applied', true);
        // }

        return view('user_login.apply-form-s', compact('user'));
    }

    public function apply_form_w()
    {
        return app(FormWController::class)->create();
    }

    public function apply_form_wh()
    {
        return app(FormWHController::class)->create();
    }

    public function apply_form_a()
    {

        if (! Auth::check()) {
            return redirect()->route('logout');
        }

        $cert_licence_code = 'EA';

        $equiplist = Mst_equipment_tbl::where('equip_licence_name', 8)
            ->where('status', 1)
            ->orderBy('id')
            ->get();

        $form_code = MstLicence::where('cert_licence_code', $cert_licence_code)
            ->where('status', 1)
            ->orderBy('id')
            ->first();

        $loginId = Auth::user()->login_id;

        $applicationIds = EA_Application_model::where('login_id', $loginId)
            ->pluck('application_id');

        $today = Carbon::today();

        $activeLicense = DB::table('cl_forma_lic')
            ->whereIn('application_id', $applicationIds)
            ->whereDate('valid_from', '<=', $today)
            ->whereDate('valid_to', '>=', $today)
            ->orderByDesc('valid_to')
            ->first();

        $previousLicenceNo = '';
        $previousValidityFirstIssue = '';
        $previousValidityFrom = '';
        $previousValidityTo = '';

        if ($activeLicense) {

            $previousLicenceNo = $activeLicense->license_number;

            $previousValidityFirstIssue = $activeLicense->valid_from;

            $previousValidityFrom = $activeLicense->valid_from;

            $previousValidityTo = $activeLicense->valid_to;
        }

         $banksolvency_cms = BankSolvency::where('status', '1')->first();

        return view('user_login.apply-form-a', compact(
            'equiplist',
            'form_code',
            'previousLicenceNo',
            'previousValidityFirstIssue',
            'previousValidityFrom',
            'previousValidityTo', 'banksolvency_cms'
        ));
    }

    public function loginpage()
    {
        return view('loginpage');
    }

    public function apply_form($form_name, $application_id)
    {
        if (! Auth::check()) {
            return redirect()->route('logout');
        }

        $application = CC_Forms_Meta::findByApplicationId((string) $application_id)
            ?? DB::table('tnelb_application_tbl')->where('application_id', $application_id)->first();

        if (! $application) {
            return redirect()->back()->with('error', 'Application not found.');
        }

        // Return the view with the fetched data
        $viewName = ($form_name === 's') ? 'user_login.apply-form-s' : 'user_login.apply-form-w';

        // Return the dynamic view
        return view($viewName, compact('application', 'form_name'));
    }
}
