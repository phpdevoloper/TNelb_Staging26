<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Base for per-form issued certificate tables (N/R/D in one row per application).
 */
abstract class CompetencyCertificateModel extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'cc_id';

    protected $fillable = [
        'application_id',
        'certificate_no',
        'dateof_issue',
        'valid_from',
        'valid_to',
        'cert_status',
        'cert_pdf',
        'issued_by',
        'created_at',
        'updated_at',
        'qc',
        'qsc',
    ];

    /**
     * Date of issue of the latest earlier certificate carrying this certificate number
     * (any other application_id), or null when there is none.
     */
    public static function previousDateOfIssue(string $certificateNo, string $applicationId): ?string
    {
        $certificateNo = trim($certificateNo);
        if ($certificateNo === '') {
            return null;
        }

        $date = static::query()
            ->where('certificate_no', $certificateNo)
            ->where('application_id', '!=', $applicationId)
            ->orderByDesc('valid_to')
            ->value('dateof_issue');

        return $date ? (string) $date : null;
    }
}
