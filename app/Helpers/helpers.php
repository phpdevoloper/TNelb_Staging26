<?php

use App\Models\CC_Doc_Log;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Crypt;

if (!function_exists('calendar_date_ymd')) {
    /**
     * Calendar Y-m-d only (no UTC day-shift). Use for From/To experience dates.
     */
    function calendar_date_ymd($date): string
    {
        return (string) (\App\Casts\CalendarDate::ymd($date) ?? '');
    }
}

if (!function_exists('registered_dob_ymd')) {
    /**
     * The logged-in applicant's date of birth from tnelb_registers (Y-m-d), '' when none is on record.
     * Application forms show this read-only; the server overwrites any posted d_o_b with it.
     */
    function registered_dob_ymd(): string
    {
        $loginId = trim((string) (\Illuminate\Support\Facades\Auth::user()->login_id ?? ''));

        return (string) (\App\Models\TnelbRegister::dateOfBirthFor($loginId) ?? '');
    }
}

if (!function_exists('registered_dob_display')) {
    /** Registered date of birth as DD-MM-YYYY for the read-only DOB input, '' when none is on record. */
    function registered_dob_display(): string
    {
        $ymd = registered_dob_ymd();

        return $ymd !== '' ? Carbon::parse($ymd)->format('d-m-Y') : '';
    }
}

if (!function_exists('institute_calendar_ymd')) {
    /**
     * Inclusive calendar length as years.months.days. From/To are Y-m-d.
     */
    function institute_calendar_ymd(?string $from, ?string $to): string
    {
        $from = trim((string) $from);
        $to = trim((string) $to);
        if ($from === '' || $to === '') {
            return '';
        }

        try {
            $fromDt = Carbon::parse($from)->startOfDay();
            $toDt = Carbon::parse($to)->startOfDay();
            if ($toDt->lt($fromDt)) {
                return '';
            }
            $diff = $fromDt->diff($toDt->copy()->addDay());
            if ($diff->invert || $diff->y < 0) {
                return '';
            }

            return $diff->y.'.'.$diff->m.'.'.$diff->d;
        } catch (\Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('format_institute_duration')) {
    /**
     * Display text for an institute period. Dates win over a stored value.
     * Legacy numeric duration 2.11 is 2 years and 11 months.
     */
    function format_institute_duration($duration, $from = null, $to = null): string
    {
        $computed = institute_calendar_ymd(calendar_date_ymd($from), calendar_date_ymd($to));
        $raw = $computed !== '' ? $computed : trim((string) $duration);
        if ($raw === '') {
            return '—';
        }

        $parts = array_map('intval', explode('.', $raw));
        $years = $parts[0] ?? 0;
        $months = $parts[1] ?? 0;
        $days = $parts[2] ?? 0;

        return $years.' Y, '.$months.' M, '.$days.' D';
    }
}

if (!function_exists('format_date_input')) {
    function format_date_input($date)
    {
        return $date ? \Carbon\Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d') : '';
    }
}

if (!function_exists('format_date')) {
    function format_date($date)
    {
        if (empty($date)) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('d-m-Y');
        } catch (\Throwable $e) {
            return $date; // Return original value if it is not a date.
        }
    }
}

if (!function_exists('format_date_other')) {
    function format_date_other($date)
    {
        return Carbon::parse($date)->format('d-m-Y h:i:s A'); // 12-hour format with AM/PM
    }
}


if (!function_exists('activeMenu')) {
    function activeMenu($pattern, $class = 'active') {
        return Request::is($pattern) ? $class : '';
    }
}

if (!function_exists('activeParent')) {
    function activeParent(array $patterns, $class = 'active') {
        foreach ($patterns as $pattern) {
            if (Request::is($pattern)) {
                return $class;
            }
        }
        return '';
    }
}

function calculateDaysDifference($givenDate)
{
    // Create DateTime objects for the given date and current date
    $now = new DateTime(); // current date
    $date = new DateTime($givenDate); // given date
    
    // Calculate the difference
    $interval = $now->diff($date);
    
    // Return the number of days
    return $interval->days;
}

if (!function_exists('format_edu_passing_month')) {
    /**
     * Education "month of passing": numeric 1–12 / 01–12 → Jan, Feb, …; recognises 3-letter names.
     *
     * @param  mixed  $month  Raw value from DB (e.g. month_passing)
     */
    function format_edu_passing_month($month): string
    {
        $raw = trim((string) ($month ?? ''));
        if ($raw === '') {
            return '';
        }

        static $labels = [
            '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
            '05' => 'May', '06' => 'Jun', '07' => 'Jul', '08' => 'Aug',
            '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dec',
        ];

        if (ctype_digit($raw)) {
            $key = str_pad($raw, 2, '0', STR_PAD_LEFT);

            return $labels[$key] ?? $raw;
        }

        $alpha = strtolower(substr($raw, 0, 3));
        $alphaMap = [
            'jan' => 'Jan', 'feb' => 'Feb', 'mar' => 'Mar', 'apr' => 'Apr',
            'may' => 'May', 'jun' => 'Jun', 'jul' => 'Jul', 'aug' => 'Aug',
            'sep' => 'Sep', 'oct' => 'Oct', 'nov' => 'Nov', 'dec' => 'Dec',
        ];

        return $alphaMap[$alpha] ?? $raw;
    }
}

if (!function_exists('safeDecrypt')) {
    /**
     * Safely decrypt a value. Returns null if value is empty or decryption fails.
     *
     * @param mixed $value
     * @return string|null
     */
    function safeDecrypt($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('displayProofNumber')) {
    /**
     * Show Aadhaar/PAN from encrypted cc_proof_doc.proof_no or legacy plain values.
     */
    function displayProofNumber($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return (string) (app(\App\Services\FormS\SensitiveProofCryptService::class)
            ->decryptProofNumber((string) $value) ?? '');
    }
}


if (!function_exists('format_total_exp_years')) {
    /**
     * Normalize work-experience years for storage/display (e.g. 2.0 instead of 2.00).
     *
     * @param  mixed  $duration
     * @param  mixed  $from
     * @param  mixed  $to
     * @return string|null
     */
    function format_total_exp_years($duration, $from = null, $to = null): ?string
    {
        $computed = institute_calendar_ymd(calendar_date_ymd($from), calendar_date_ymd($to));
        $raw = $computed !== '' ? $computed : trim((string) $duration);
        if ($raw === '') {
            return '—';
        }

        $parts = array_map('intval', explode('.', $raw));
        $years = $parts[0] ?? 0;
        $months = $parts[1] ?? 0;
        $days = $parts[2] ?? 0;

        return $years.' Y, '.$months.' M, '.$days.' D';
    }
}

if (! function_exists('numeric_total_exp_years')) {
    /**
     * Decimal years for cc_exp.total_exp (cast decimal:2).
     * Accepts 1.50, "1", "1.0.0", or display text "1 Y, 0 M, 0 D".
     */
    function numeric_total_exp_years(mixed $duration): ?string
    {
        $raw = trim((string) $duration);
        if ($raw === '' || $raw === '—' || strcasecmp($raw, 'null') === 0) {
            return null;
        }

        if (preg_match('/^(\d+)\s*Y,\s*(\d+)\s*M,\s*(\d+)\s*D$/i', $raw, $m)) {
            $yearsDec = (int) $m[1] + ((int) $m[2] / 12) + ((int) $m[3] / 365.25);

            return number_format(round($yearsDec * 100) / 100, 2, '.', '');
        }

        if (preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $raw, $m)) {
            $yearsDec = (int) $m[1] + ((int) $m[2] / 12) + ((int) $m[3] / 365.25);

            return number_format(round($yearsDec * 100) / 100, 2, '.', '');
        }

        if (is_numeric($raw)) {
            return number_format((float) $raw, 2, '.', '');
        }

        return null;
    }
}

if (! function_exists('legacy_total_exp_from_duration')) {
    /**
     * Legacy decimal-years value for experience[] / total_exp when only Y/M/D (or nothing) is stored.
     * Prefers an existing total_exp; otherwise builds from total_y / total_m / total_d.
     *
     * @param  mixed  $totalExp
     * @param  mixed  $years
     * @param  mixed  $months
     * @param  mixed  $days
     */
    function legacy_total_exp_from_duration($totalExp, $years = null, $months = null, $days = null): string
    {
        $formatted = format_total_exp_years($totalExp);
        if ($formatted !== null) {
            return $formatted;
        }

        $y = (int) ($years ?? 0);
        $m = (int) ($months ?? 0);
        $d = (int) ($days ?? 0);
        if ($y === 0 && $m === 0 && $d === 0) {
            return '';
        }

        $yearsDec = $y + ($m / 12) + ($d / 365.25);

        return number_format(round($yearsDec * 10) / 10, 1, '.', '');
    }
}


if (!function_exists('db_now')) {
    function db_now() {
        return DB::selectOne("SELECT date_trunc('second', NOW()::timestamp) AS db_now")->db_now;
    }
}

if (!function_exists('competency_document_log_download_url')) {
    /**
     * @param  \App\Models\DocumentsLog|\App\Models\CC_Doc_Log|null  $log
     */
    function competency_document_log_download_url($log): ?string
    {
        if (!$log) {
            return null;
        }

        $logId = $log->getKey();
        if ($logId === null) {
            return null;
        }

        if (\Illuminate\Support\Facades\Route::has('competency.documents.download')) {
            return route('competency.documents.download', $logId);
        }

        return route('form-s.documents.download', $logId);
    }
}

if (!function_exists('form_s_document_log_download_url')) {
    /** @deprecated Use competency_document_log_download_url() */
    function form_s_document_log_download_url(?\App\Models\DocumentsLog $log): ?string
    {
        return competency_document_log_download_url($log);
    }
}

if (!function_exists('competency_find_document_log')) {
    /**
     * Locate the active documents_log row for a competency workflow document group.
     *
     * @param  list<int>  $workflowAppPks  tnelb_application_tbl.id values (child first, then parent)
     */
    function competency_find_document_log(
        string $moduleType,
        int $moduleRefId,
        string $documentType = 'certificate',
        array $workflowAppPks = [],
        ?string $storedPath = null
    ): ?\App\Models\DocumentsLog {
        $workflowAppPks = array_values(array_unique(array_filter(array_map('intval', $workflowAppPks))));

        foreach ($workflowAppPks as $workflowAppPk) {
            if ($workflowAppPk <= 0) {
                continue;
            }

            $log = \App\Models\DocumentsLog::query()
                ->where('application_id', $workflowAppPk)
                ->where('module_type', $moduleType)
                ->where('module_ref_id', $moduleRefId)
                ->where('document_type', $documentType)
                ->where('is_active', true)
                ->orderByDesc('id')
                ->first();

            if ($log) {
                return $log;
            }
        }

        if ($storedPath !== null && trim($storedPath) !== '') {
            $storedPath = trim($storedPath);

            return \App\Models\DocumentsLog::query()
                ->where('is_active', true)
                ->where(function ($q) use ($storedPath) {
                    $q->where('file_path', $storedPath)
                        ->orWhere('old_file_path', $storedPath);
                })
                ->orderByDesc('id')
                ->first();
        }

        return null;
    }
}

if (!function_exists('competency_find_cc_document_log')) {
    /**
     * Locate the active cc_doc_log row for a competency workflow document group.
     *
     * @param  list<int>  $workflowAppPks  cc_form_s_meta.app_id values (child first, then parent)
     */
    function competency_find_cc_document_log(
        string $moduleType,
        int $moduleRefId,
        string $documentType = 'certificate',
        array $workflowAppPks = [],
        ?string $storedPath = null
    ): ?\App\Models\CC_Doc_Log {
        $workflowAppPks = array_values(array_unique(array_filter(array_map('intval', $workflowAppPks))));

        foreach ($workflowAppPks as $workflowAppPk) {
            if ($workflowAppPk <= 0) {
                continue;
            }

            $log = \App\Models\CC_Doc_Log::query()
                ->where('application_id', $workflowAppPk)
                ->where('module_type', $moduleType)
                ->where('module_ref_id', $moduleRefId)
                ->where('document_type', $documentType)
                ->where('is_active', true)
                ->orderByDesc('doc_id')
                ->first();

            if ($log) {
                return $log;
            }
        }

        if ($storedPath !== null && trim($storedPath) !== '') {
            $storedPath = trim($storedPath);

            return \App\Models\CC_Doc_Log::query()
                ->where('is_active', true)
                ->where(function ($q) use ($storedPath) {
                    $q->where('file_path', $storedPath)
                        ->orWhere('old_file_path', $storedPath);
                })
                ->orderByDesc('doc_id')
                ->first();
        }

        return null;
    }
}

if (!function_exists('form_s_find_document_log')) {
    /** @deprecated Use competency_find_document_log() */
    function form_s_find_document_log(
        string $moduleType,
        int $moduleRefId,
        string $documentType = 'certificate',
        array $workflowAppPks = [],
        ?string $storedPath = null
    ): ?\App\Models\DocumentsLog {
        return competency_find_document_log($moduleType, $moduleRefId, $documentType, $workflowAppPks, $storedPath);
    }
}

if (!function_exists('competency_document_path_url')) {
    /**
     * Build browser URL from stored DB path using external upload path configuration.
     * Example: {APP_URL}/competency/FORM_S/NEW/EDUCATION/260712_SC261111114_EDU_001.pdf
     */
    function competency_document_path_url(?string $storedPath): ?string
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return null;
        }

        $storedPath = trim(str_replace('\\', '/', $storedPath));

        if (str_starts_with($storedPath, 'http://') || str_starts_with($storedPath, 'https://')) {
            return $storedPath;
        }

        $storedPath = preg_replace('#^/?public/#', '', $storedPath) ?? $storedPath;
        $prefix = \App\Services\Competency\CompetencyDocumentSupport::publicUrlPrefix();
        if ($prefix !== '' && str_starts_with($storedPath, $prefix.'/')) {
            $storedPath = substr($storedPath, strlen($prefix) + 1);
        }

        if (preg_match('#^FORM_[A-Z]+/#', $storedPath)) {
            return \App\Services\Competency\CompetencyDocumentSupport::publicUrlForStoredPath($storedPath);
        }

        return '/' . ltrim($storedPath, '/');
    }
}

if (!function_exists('cl_document_path_url')) {
    /**
     * Browser URL for Form A / contractor licence stored file paths (public disk).
     */
    function cl_document_path_url(?string $storedPath): ?string
    {
        $storedPath = trim((string) ($storedPath ?? ''));
        if ($storedPath === '' || strcasecmp($storedPath, 'pending') === 0) {
            return null;
        }
        $storedPath = str_replace('\\', '/', $storedPath);
        if (preg_match('#^https?://#i', $storedPath)) {
            return $storedPath;
        }
        if (preg_match('#public/(.+)$#i', $storedPath, $matches)) {
            $storedPath = $matches[1];
        }
        $storedPath = preg_replace('#^/?public/#', '', $storedPath) ?? $storedPath;
        $normalized = ltrim($storedPath, '/');
        if (preg_match('#^FORM_[A-Z]+/#', $normalized)) {
            return competency_document_path_url($normalized);
        }
        if (! str_contains($normalized, '/') && ! preg_match('#\.(pdf|jpe?g|png|gif|webp|bin)$#i', $normalized)) {
            return null;
        }

        return asset($normalized);
    }
}

if (!function_exists('digitization_document_url')) {
    /**
     * Browser URL for Form S/W/WH/P digitisation PDFs.
     * New files: FORM_(S/W/WH/P)/DIGITISATION/QC_QSC/...
     * Legacy files: uploads/digitization/scc|qc or a bare filename.
     */
    function digitization_document_url(?string $storedPath, string $legacyFolder = 'scc'): ?string
    {
        $path = trim((string) ($storedPath ?? ''));
        if ($path === '' || strcasecmp($path, 'pending') === 0) {
            return null;
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $normalized = preg_replace('#^/?public/#', '', $normalized) ?? $normalized;
        $prefix = \App\Services\Competency\CompetencyDocumentSupport::publicUrlPrefix();
        if ($prefix !== '' && str_starts_with($normalized, $prefix.'/')) {
            $normalized = substr($normalized, strlen($prefix) + 1);
        }

        if (preg_match('#^FORM_[A-Z]+/#', $normalized) || str_starts_with($normalized, 'uploads/digitization/')) {
            return \App\Services\Competency\CompetencyDocumentSupport::publicUrlForStoredPath($normalized);
        }

        $filename = basename($normalized);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }

        $legacyRelative = 'uploads/digitization/'.trim($legacyFolder, '/').'/'.$filename;
        if (is_file(public_path($legacyRelative))) {
            return asset($legacyRelative);
        }

        $storageRoot = rtrim(\App\Services\Competency\CompetencyDocumentSupport::storageRoot(), DIRECTORY_SEPARATOR);
        $storedFile = $storageRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $legacyRelative);
        if (is_file($storedFile)) {
            return \App\Services\Competency\CompetencyDocumentSupport::publicUrlForStoredPath($legacyRelative);
        }

        return asset($legacyRelative);
    }
}

if (!function_exists('proof_document_url')) {
    /**
     * Browser URL for Aadhaar/PAN uploads (versioned FORM_* or legacy encrypted blob).
     */
    function proof_document_url(?string $storedPath, string $legacyType = 'aadhaar'): ?string
    {
        if ($storedPath === null || trim($storedPath) === '') {
            return null;
        }

        $storedPath = trim(str_replace('\\', '/', $storedPath));

        if (str_starts_with($storedPath, 'http://') || str_starts_with($storedPath, 'https://')) {
            return $storedPath;
        }

        $legacyType = strtolower($legacyType) === 'pan' ? 'pan' : 'aadhaar';

        $identityQueryUrl = static function (string $type, string $path): string {
            if (\Illuminate\Support\Facades\Route::has('competency.identity')) {
                return route('competency.identity', ['type' => $type]).'?file='.rawurlencode($path);
            }

            return url('/competency/identity/'.$type).'?file='.rawurlencode($path);
        };

        // Aadhaar/PAN under FORM_* are encrypted .bin on disk. A URL that ends in
        // .pdf (including /competency/FORM_P/NEW/PROOF/file.pdf) 404s on staging
        // because nginx looks for a physical PDF. Stream through Laravel instead.
        if (preg_match('#^FORM_[A-Z]+/#', $storedPath) || str_starts_with($storedPath, 'uploads/digitization/')) {
            return $identityQueryUrl($legacyType, $storedPath);
        }

        $isEncryptedBlob = str_ends_with(strtolower($storedPath), '.bin')
            || ! str_contains($storedPath, '/');

        if ($isEncryptedBlob) {
            return $identityQueryUrl($legacyType, $storedPath);
        }

        return '/' . ltrim($storedPath, '/');
    }
}

if (!function_exists('competency_document_url')) {
    /**
     * Resolve a browser URL for competency documents.
     * Versioned FORM_* paths: /competency/FORM_S/NEW/EDUCATION/...pdf
     *
     * @param  list<int>  $workflowAppPks
     */
    function competency_document_url(
        ?string $storedPath = null,
        string $moduleType = '',
        int $moduleRefId = 0,
        string $documentType = 'certificate',
        array $workflowAppPks = []
    ): ?string {
        $storedPath = $storedPath !== null ? trim((string) $storedPath) : '';

        if ($storedPath !== '') {
            return competency_document_path_url($storedPath);
        }

        $log = null;
        $ccLog = null;

        if ($moduleType !== '' && $moduleRefId > 0) {
            $log = competency_find_document_log($moduleType, $moduleRefId, $documentType, $workflowAppPks, null);
            $ccLog = $log ? null : competency_find_cc_document_log($moduleType, $moduleRefId, $documentType, $workflowAppPks, null);
        }

        if ($ccLog && ! empty($ccLog->file_path)) {
            return competency_document_path_url($ccLog->file_path);
        }

        if ($log && ! empty($log->file_path)) {
            return competency_document_path_url($log->file_path);
        }

        return null;
    }
}

if (!function_exists('form_s_document_url')) {
    /** @deprecated Use competency_document_url() */
    function form_s_document_url(
        ?string $storedPath = null,
        string $moduleType = '',
        int $moduleRefId = 0,
        string $documentType = 'certificate',
        array $workflowAppPks = []
    ): ?string {
        return competency_document_url($storedPath, $moduleType, $moduleRefId, $documentType, $workflowAppPks);
    }
}

if (!function_exists('competency_uses_versioned_storage')) {
    function competency_uses_versioned_storage(?string $formName): bool
    {
        return \App\Services\Competency\CompetencyDocumentSupport::usesVersionedStorage($formName);
    }
}

if (!function_exists('competency_media_url')) {
    /**
     * Resolve a browser URL for applicant photo/signature (or other competency media).
     * Versioned FORM_* paths are served via documents_log download route.
     */
    function competency_media_url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = trim($path);

        // $log = \App\Models\DocumentsLog::query()
        //     ->where('is_active', true)
        //     ->where(function ($q) use ($path) {
        //         $q->where('file_path', $path)
        //             ->orWhere('old_file_path', $path);
        //     })
        //     ->orderByDesc('id')
        //     ->first();

        // if ($log) {
        //     return competency_document_path_url($log->file_path);
        // }

        $ccLog = CC_Doc_Log::query()
            ->where('is_active', true)
            ->where(function ($q) use ($path) {
                $q->where('file_path', $path)
                    ->orWhere('old_file_path', $path);
            })
            ->orderByDesc('doc_id')
            ->first();

        if ($ccLog) {
            return competency_document_path_url($ccLog->file_path);
        }

        if (preg_match('#^FORM_[A-Z]+/#', $path)) {
            return competency_document_path_url($path);
        }

        return str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? $path
            : url($path);
    }
}

if (! function_exists('competency_stored_file_exists')) {
    /**
     * True only when a stored document path (from the DB / CC_Doc_Log) points at a file that physically exists.
     * A DB row whose file is missing from disk must not count as "already uploaded".
     */
    function competency_stored_file_exists(?string $path): bool
    {
        $path = trim(str_replace('\\', '/', (string) $path));
        if ($path === '') {
            return false;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return true;
        }

        $candidates = [$path];
        $ccLog = CC_Doc_Log::query()
            ->where('is_active', true)
            ->where(function ($q) use ($path) {
                $q->where('file_path', $path)->orWhere('old_file_path', $path);
            })
            ->orderByDesc('doc_id')
            ->first();
        if ($ccLog && trim((string) $ccLog->file_path) !== '') {
            array_unshift($candidates, trim(str_replace('\\', '/', (string) $ccLog->file_path)));
        }

        $prefix = \App\Services\Competency\CompetencyDocumentSupport::publicUrlPrefix();
        $root = rtrim(\App\Services\Competency\CompetencyDocumentSupport::storageRoot(), '/\\');
        foreach ($candidates as $candidate) {
            $relative = preg_replace('#^/?public/#', '', $candidate) ?? $candidate;
            if ($prefix !== '' && str_starts_with($relative, $prefix.'/')) {
                $relative = substr($relative, strlen($prefix) + 1);
            }
            $relative = ltrim($relative, '/');
            if (is_file($root.'/'.$relative) || is_file(public_path($relative))) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('form_s_encode_contractor_emp_cate')) {
    /**
     * Persist Electrical contractor grade + licence in cc_exp.emp_cate as GRADE||LICENCE.
     * The licence is letters/digits in capitals (App\Services\Competency\WorkLicenceNumber::normalise).
     */
    function form_s_encode_contractor_emp_cate(?string $category, ?string $licence): ?string
    {
        $category = $category !== null ? trim($category) : '';
        $licence = \App\Services\Competency\WorkLicenceNumber::normalise($licence);
        if ($category === '' && $licence === '') {
            return null;
        }
        if ($licence === '') {
            return $category;
        }
        if ($category === '') {
            return '||'.$licence;
        }

        return $category.'||'.$licence;
    }
}

if (! function_exists('form_s_decode_contractor_emp_cate')) {
    /**
     * @return array{category: string, licence: string}
     */
    function form_s_decode_contractor_emp_cate(?string $stored): array
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return ['category' => '', 'licence' => ''];
        }
        if (str_contains($stored, '||')) {
            $parts = explode('||', $stored, 2);

            return [
                'category' => trim((string) ($parts[0] ?? '')),
                'licence' => \App\Services\Competency\WorkLicenceNumber::normalise((string) ($parts[1] ?? '')),
            ];
        }
        if (preg_match('/^(ESA|EA|ESB|EB)\s*,\s*(\d+)\s*$/i', $stored, $m)) {
            return [
                'category' => strtoupper($m[1]),
                'licence' => $m[2],
            ];
        }

        return ['category' => $stored, 'licence' => ''];
    }
}

?>