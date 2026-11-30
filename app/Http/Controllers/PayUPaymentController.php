<?php

namespace App\Http\Controllers;

use App\Models\CC_Forms_Meta;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\PayUService;
use App\Services\FormS\FormSSubmissionGuard;
use App\Models\PaymentTransactionModel;
use App\Services\PayUPaymentSettlementService;
use App\Services\Competency\PaymentFeeService;
use App\Services\Competency\FormPPaymentStatusRules;
use App\Services\Payments\PayUCallbackRules;
use Illuminate\Support\Facades\Log;

class PayUPaymentController extends BaseController
{
    public function initiate(Request $request, PayUService $payU, PayUPaymentSettlementService $settlement)
    {
        try {
            $request->validate([
                'application_id' => 'required',
                'amount' => 'required|numeric|min:0.01',
                'actual_fees' => 'nullable|numeric|min:0',
                'lateFee' => 'nullable|numeric|min:0',
                'lateMonths' => 'nullable|integer|min:0',
            ]);

            $applicationId = $request->application_id;

            $form = CC_Forms_Meta::findByApplicationId($applicationId);

            if (!$form) {
                return back()->with('error', 'Application not found');
            }

            // Paying is what submits a Form S application (it is saved as a draft until now), so
            // re-check the SAVED data here: DOB / passing year / experience chronology and the
            // Board meeting row. Nothing is charged or recorded when this fails.
            $formCode = strtoupper(trim((string) ($form->form_name ?? '')));

            // Only the applicant who owns the application may pay for it (Forms S and P).
            if (in_array($formCode, ['S', 'P'], true)) {
                // Do not reveal another applicant's saved data through the check message.
                $ownerId = (string) ($form->login_id ?? '');
                if ($ownerId === '' || $ownerId !== (string) (auth()->user()->login_id ?? '')) {
                    return back()->with('error', 'Application not found');
                }
            }

            if ($formCode === 'S') {
                if ($dataError = FormSSubmissionGuard::checkSavedApplication($form)) {
                    // initiate() is posted into the PayU popup window, so show the reason there.
                    return response()->view('user_login.payments.payu-error', ['message' => $dataError], 422);
                }
            }

            $amount = (float) $request->amount;
            $lateFee = (int) round((float) ($request->input('lateFee', 0)));
            $lateMonths = (int) ($request->input('lateMonths', 0));
            $applicationFee = $request->filled('actual_fees')
                ? (int) round((float) $request->input('actual_fees'))
                : max(0, (int) round($amount) - $lateFee);

            // Form P: the amount charged always comes from the fee tables, never from the browser.
            if ($formCode === 'P') {
                // Never charge twice: refuse when already paid / fee-exempt or an attempt already succeeded.
                if ($settlement->isApplicationPaid((string) $applicationId, $form)) {
                    return response()->view('user_login.payments.payu-error', [
                        'message' => 'The fee for this application has already been paid. No further payment is needed.',
                    ], 409);
                }

                // Earlier attempts still open: ask PayU what happened to them before starting another one.
                $prior = $settlement->checkPriorFormPAttempts((string) $applicationId);
                if (! ($prior['allowed'] ?? false)) {
                    return response()->view('user_login.payments.payu-error', [
                        'message' => $prior['message'] ?? 'An earlier payment attempt is still being processed. Please try again later.',
                    ], 409);
                }

                $fee = app(PaymentFeeService::class)->calculate(
                    (string) ($form->appl_type ?? 'N'),
                    (string) ($form->certificate_name ?? 'P'),
                    (string) ($form->certificate_no ?? '')
                );
                if ($fee === null || $fee['total'] <= 0) {
                    Log::warning('PayU initiate: Form P fee could not be determined', ['application_id' => $applicationId]);

                    return response()->view('user_login.payments.payu-error', [
                        'message' => 'The application fee could not be determined. Please try again or contact the Board.',
                    ], 422);
                }

                if (abs($amount - $fee['total']) > 0.009) {
                    Log::warning('PayU initiate: Form P amount from browser ignored', [
                        'application_id' => $applicationId,
                        'browser_amount' => $amount,
                        'server_amount' => $fee['total'],
                    ]);
                }

                $amount = (float) $fee['total'];
                $lateFee = $fee['late_fee'];
                $lateMonths = $fee['late_months'];
                $applicationFee = $fee['base'];
            }

            $txnid = 'TN' . strtoupper(Str::random(18));
            PaymentTransactionModel::create([
                'application_id' => $applicationId,
                'txnid' => $txnid,
                'amount' => $amount,
                'application_fee' => $applicationFee,
                'late_fee' => $lateFee,
                'late_months' => $lateMonths,
                'gateway' => 'PAYU',
                'status' => 'INITIATED',
            ]);

            // Pay Now means the applicant has submitted; renewal draft saves may still have app_status D.
            // Form P is the exception: it stays a D/N draft until the payment succeeds (settleSuccess).
            $statusAfterInitiate = FormPPaymentStatusRules::statusAfterInitiate(
                $formCode,
                (string) ($form->app_status ?? '')
            );
            if ($statusAfterInitiate !== null) {
                $form->update(['app_status' => $statusAfterInitiate]);
            }

            $data = [
                'key' => config('payu.key'),
                'txnid' => $txnid,
                'amount' => number_format($amount, 2, '.', ''),
                'productinfo' => 'TNELB Application Fee - ' . $applicationId,
                'firstname' => $form->applicant_name ?? 'Applicant',
                'email' => $form->applicant_email ?? (auth()->user()->email ?? 'noreply@example.com'),
                'phone' => $form->mobile ?? '9999999999',
                'surl' => route('payu.success'),
                'furl' => route('payu.failure'),
                'udf1' => $applicationId,
                'udf2' => (string) $lateFee,
                'udf3' => (string) $lateMonths,
                'udf4' => (string) $applicationFee,

                
            ];
            $data['hash'] = $payU->generatePaymentHash($data);


            return view('user_login.payments.payu-submit', [
                'data' => $data,
                'url' => config('payu.payment_url'),
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function success(Request $request, PayUService $payU, PayUPaymentSettlementService $settlement)
    {
        return $this->handlePayUCallback($request, $payU, $settlement, 'surl');
    }

    public function failure(Request $request, PayUService $payU, PayUPaymentSettlementService $settlement)
    {
        return $this->handlePayUCallback($request, $payU, $settlement, 'furl');
    }

    public function status(Request $request)
    {
        $request->validate([
            'application_id' => 'required|string',
        ]);

        $applicationId = trim((string) $request->application_id);
        $form = CC_Forms_Meta::findByApplicationId($applicationId);
        if (!$form) {
            return response()->json(['status' => 'not_found'], 404);
        }

        $loginId = (string) (auth()->user()->login_id ?? '');
        if ($loginId === '' || (string) ($form->login_id ?? '') !== $loginId) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $paymentTxn = PaymentTransactionModel::where('application_id', $applicationId)
            ->orderByDesc('id')
            ->first();

        if (!$paymentTxn) {
            return response()->json(['status' => 'pending']);
        }

        $gatewayStatus = strtoupper((string) $paymentTxn->status);
        if ($gatewayStatus === 'FAILED') {
            return response()->json([
                'status' => 'failed',
                'txnid' => $paymentTxn->txnid,
                'message' => $paymentTxn->error_message,
            ]);
        }

        if ($gatewayStatus !== 'SUCCESS') {
            return response()->json([
                'status' => 'pending',
                'txnid' => $paymentTxn->txnid,
                'gateway_status' => $paymentTxn->status,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'payload' => $this->buildSuccessPayload($paymentTxn, $form),
        ]);
    }

    /**
     * User-triggered PayU verify for pending / failed gateway rows (dashboard button).
     */
    public function checkStatus(Request $request, PayUPaymentSettlementService $settlement)
    {
        $request->validate([
            'application_id' => 'required|string',
        ]);

        $applicationId = trim((string) $request->application_id);
        $form = CC_Forms_Meta::findByApplicationId($applicationId);
        if (!$form) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'Application not found.',
            ], 404);
        }

        $loginId = (string) (auth()->user()->login_id ?? '');
        if ($loginId === '' || (string) ($form->login_id ?? '') !== $loginId) {
            return response()->json(['status' => 'forbidden', 'message' => 'Access denied.'], 403);
        }

        $paymentTxn = PaymentTransactionModel::where('application_id', $applicationId)
            ->orderByDesc('id')
            ->first();

        if (!$paymentTxn) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'No payment attempt found for this application.',
            ], 404);
        }

        if (strtoupper((string) $paymentTxn->status) === 'SUCCESS') {
            return response()->json([
                'status' => 'success',
                'message' => 'Payment is already recorded as successful.',
                'payload' => $this->buildSuccessPayload($paymentTxn, $form),
            ]);
        }

        if (strtoupper((string) $paymentTxn->status) === 'FAILED') {
            $settlement->resetApplicationForPaymentRetry($paymentTxn);

            return response()->json([
                'status' => 'failed',
                'message' => $paymentTxn->error_message ?: 'Payment failed. You can pay again from your application.',
                'txnid' => $paymentTxn->txnid,
            ]);
        }

        $result = $settlement->refreshPendingFromPayU($paymentTxn);
        $paymentTxn = $result['payment'];
        $form = CC_Forms_Meta::findByApplicationId($applicationId);

        if ($result['outcome'] === PayUService::OUTCOME_SUCCESS) {
            return response()->json([
                'status' => 'success',
                'message' => 'Payment confirmed successfully.',
                'payload' => $this->buildSuccessPayload($paymentTxn, $form),
            ]);
        }

        if ($result['outcome'] === PayUService::OUTCOME_FAILED) {
            return response()->json([
                'status' => 'failed',
                'message' => $result['message'] ?? 'Payment failed. You can pay again from your application.',
                'txnid' => $paymentTxn->txnid,
            ]);
        }

        
        return response()->json([
            'status' => 'pending',
            'message' => $result['message'] ?? 'Payment is still in progress at the bank. Please try again later.',
            'txnid' => $paymentTxn->txnid,
        ]);
    }

    private function handlePayUCallback(
        Request $request,
        PayUService $payU,
        PayUPaymentSettlementService $settlement,
        string $source
    ) {
        $txnid = trim((string) $request->input('txnid', ''));
        $paymentTxn = null;

        try {
            if ($txnid === '') {
                return $this->renderPaymentFailure(null, 'Payment reference missing from PayU response.');
            }

            $paymentTxn = PaymentTransactionModel::where('txnid', $txnid)->first();
            if (!$paymentTxn) {
                return $this->renderPaymentFailure(null, 'Payment record not found.');
            }

            $terminalStatus = strtoupper((string) $paymentTxn->status);
            if ($terminalStatus === 'SUCCESS') {
                return $this->redirectToPaymentSuccessPopup($paymentTxn);
            }
            if ($terminalStatus === 'FAILED') {
                return $this->renderPaymentFailure(
                    $paymentTxn,
                    $paymentTxn->error_message ?: 'Payment failed or was cancelled at the payment gateway.'
                );
            }

            $callback = $request->all();

            $validation = $payU->validateCallback($callback, $paymentTxn);
            if (! $validation['valid']) {
                Log::warning('PayU post-back rejected', [
                    'txnid' => $txnid,
                    'source' => $source,
                    'reason' => $validation['reason'],
                    'status' => $callback['status'] ?? null,
                    'unmappedstatus' => $callback['unmappedstatus'] ?? null,
                ]);

                // Kept for audit only, nested so it can never be read back as a gateway answer; a trusted
                // callback already stored is left exactly as it was.
                $paymentTxn->update([
                    'gateway_response' => json_encode(PayUCallbackRules::storedValueAfterRejectedCallback(
                        $paymentTxn->gateway_response,
                        $callback,
                        $source,
                        $validation['reason'] ?? null
                    )),
                ]);

                return $this->renderPaymentFailure(
                    $paymentTxn->fresh(),
                    $validation['reason'] ?? 'Payment response could not be verified.'
                );
            }

            $outcome = $payU->resolveCallbackOutcome($callback);
            $message = $payU->outcomeUserMessage($outcome, $callback);

            if ($outcome === PayUService::OUTCOME_SUCCESS) {
                $paymentTxn->update([
                    'mihpayid' => $callback['mihpayid'] ?? $paymentTxn->mihpayid,
                    'payment_method' => $callback['mode'] ?? $paymentTxn->payment_method,
                    'gateway_response' => json_encode(array_merge($callback, ['_callback_source' => $source])),
                ]);
                $settlement->settleSuccess($paymentTxn, $callback);
                $paymentTxn->refresh();

                return $this->redirectToPaymentSuccessPopup($paymentTxn);
            }

            if ($outcome === PayUService::OUTCOME_FAILED) {
                $paymentTxn->update(array_merge([
                    'status' => 'FAILED',
                    'mihpayid' => $callback['mihpayid'] ?? $paymentTxn->mihpayid,
                    'payment_method' => $callback['mode'] ?? $paymentTxn->payment_method,
                    'gateway_response' => json_encode(array_merge($callback, ['_callback_source' => $source])),
                ], $payU->extractErrorFields($callback)));
                $settlement->resetApplicationForPaymentRetry($paymentTxn);

                return $this->renderPaymentFailure($paymentTxn->fresh(), $message);
            }

            $paymentTxn->update([
                'status' => 'PENDING',
                'mihpayid' => $callback['mihpayid'] ?? $paymentTxn->mihpayid,
                'payment_method' => $callback['mode'] ?? $paymentTxn->payment_method,
                'gateway_response' => json_encode(array_merge($callback, ['_callback_source' => $source])),
                'error_code' => null,
                'error_message' => null,
            ]);

            return $this->renderPaymentPending($paymentTxn->fresh(), $message);
        } catch (\Throwable $e) {
            Log::error('PayU callback handler failed', [
                'message' => $e->getMessage(),
                'txnid' => $txnid,
                'source' => $source,
                'trace' => $e->getTraceAsString(),
            ]);

            if ($paymentTxn) {
                return $this->renderPaymentFailure(
                    $paymentTxn,
                    'Payment received from PayU, but confirmation failed: ' . $e->getMessage()
                );
            }

            return $this->renderPaymentFailure(null, 'Payment confirmation failed. Please login and check application status.');
        }
    }

    private function redirectToPaymentSuccessPopup(PaymentTransactionModel $paymentTxn)
    {
        $form = CC_Forms_Meta::findByApplicationId((string) $paymentTxn->application_id);
        $payload = $this->buildSuccessPayload($paymentTxn, $form);

        $dashboardUrl = route('dashboard', array_merge(
            ['payu_success' => 1],
            $payload
        ));

        return response()
            ->view('user_login.payments.payu-return-bridge', [
                'dashboardUrl' => $dashboardUrl,
                'successPayload' => $payload,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function buildSuccessPayload(PaymentTransactionModel $paymentTxn, $form): array
    {
        $applType = strtoupper(trim((string) ($form->appl_type ?? 'N')));
        $formType = match ($applType) {
            'D' => 'Digitization Application',
            'A' => 'Alteration Application',
            'R' => 'Renewal Application',
            default => 'New Application',
        };

        return [
            'application_id' => $paymentTxn->application_id,
            'txnid' => $paymentTxn->txnid,
            'amount' => (int) round((float) $paymentTxn->amount),
            'applicant_name' => $form->applicant_name ?? 'N/A',
            'licence_name' => $form->certificate_name ?? ($form->form_name ?? 'N/A'),
            'form_type' => $formType,
            // Lets the dashboard return path pick the right PDF routes (Form P has its own).
            'form_name' => strtoupper(trim((string) ($form->form_name ?? ''))),
            'transaction_date' => now()->format('d/m/Y'),
        ];
    }

    private function renderPaymentFailure(?PaymentTransactionModel $payment, string $errorMessage = '')
    {
        $failurePayload = [
            'application_id' => $payment?->application_id,
            'txnid' => $payment?->txnid,
            'message' => $errorMessage !== '' ? $errorMessage : 'Payment failed or was cancelled.',
        ];

        return response()
            ->view('user_login.payments.payu-failure-bridge', [
                'payment' => $payment,
                'errorMessage' => $failurePayload['message'],
                'failurePayload' => $failurePayload,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function renderPaymentPending(?PaymentTransactionModel $payment, string $message = '')
    {
        $pendingPayload = [
            'application_id' => $payment?->application_id,
            'txnid' => $payment?->txnid,
            'message' => $message !== '' ? $message : 'Payment is still in progress. Please check your dashboard shortly.',
        ];

        return response()
            ->view('user_login.payments.payu-pending-bridge', [
                'payment' => $payment,
                'pendingMessage' => $pendingPayload['message'],
                'pendingPayload' => $pendingPayload,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}
