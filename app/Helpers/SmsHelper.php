
<?php

if (!function_exists('sendsms')) {

    function sendsms($msg_in, $mobile, $template_id)
    {
        $url = 'AMAZESMS_API_URL';

        $postData = [
            'username'        => env('AMAZESMS_USERNAME'),
            'password'        => env('AMAZESMS_PASSWORD'),
            'signature'       => env('AMAZESMS_SENDER_ID'),
            'mnumber'         => $mobile,
            'message'         => $msg_in,
            'dlt_entity_id'   => env('AMAZESMS_ENTITY_ID'),
            'dlt_template_id' => $template_id,
        ];

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($postData),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded'
            ],
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($response === false) {
            return [
                'success' => false,
                'error' => $error
            ];
        }

        return [
            'success' => ($httpCode >= 200 && $httpCode < 300),
            'http_code' => $httpCode,
            'response' => $response
        ];
    }
}
