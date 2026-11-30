<?php

namespace App\Http\Controllers;

use App\Services\SMSTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SMSTemplateController extends Controller
{
    public function index(
        Request $request,
        SMSTemplateService $smsTemplateService
    ) {
        $request->validate([
            'temp_id' => 'required|integer',
            'variables' => 'required|array',
        ]);

        try {
            $message = $smsTemplateService->generateMessage(
                (int) $request->temp_id,
                $request->variables
            );

            return response()->json([
                'success' => true,
                'sms_message' => $message
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 404);
        }
    }
}