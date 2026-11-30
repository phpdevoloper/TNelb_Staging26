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
}