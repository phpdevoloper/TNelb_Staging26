<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Exception;

class SMSTemplateService
{
    public function generateMessage(int $tempId, array $variables): string
    {
        $template = DB::table('sms_template_tbl')
            ->where('temp_id', $tempId)
            ->where('status', 1)
            ->first();

        if (!$template) {
            throw new Exception('SMS template not found or inactive.');
        }

        $message = $template->templ_msg;

        foreach ($variables as $key => $value) {
            $placeholder = '{#' . $key . '#}';

            $message = str_ireplace(
                $placeholder,
                (string) $value,
                $message
            );
        }

        // dd($message); exit;

        return $message;
    }


    public function sendSms(int $templateId, string $mobile, array $variables)
    {
        // Generate SMS using database template

        $template = DB::table('sms_template_tbl')
            ->where('temp_id', $templateId)
            ->where('status', 1)
            ->first();

        if (!$template) {
            throw new Exception('SMS template not found or inactive.');
        }

        $message = $template->templ_msg;

        // Replace dynamic variables
        foreach ($variables as $key => $value) {

            $placeholder = '{#' . trim($key, '#{}') . '#}';

            $message = str_ireplace(
                $placeholder,
                (string) $value,
                $message
            );
        }

        $url = env('AMAZESMS_API_URL');

        $postData = [
            'key'        => env('AMAZESMS_API_KEY'),
            'from'       => env('AMAZESMS_SENDER_ID'),
            'to'         => '91' . ltrim($mobile, '+'),
            'body'       => $message,
            'templateid' => (string) $templateId,
            'entityid'   => env('AMAZESMS_ENTITY_ID'),
        ];

        $apiUrl = $url . '?' . http_build_query($postData);

        // Step 5: Execute cURL
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPGET => true,
        ]);

        $response = curl_exec($ch);

        if ($response === false) {

            $error = curl_error($ch);

            curl_close($ch);

            throw new Exception('SMS sending failed: ' . $error);
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new Exception('AmazeSMS HTTP Error: ' . $httpCode);
        }

        return $response;
    }
}
