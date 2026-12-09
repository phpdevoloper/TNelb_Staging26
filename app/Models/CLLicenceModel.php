<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Issued licence row from cl_forma_lic (one per application / licence number). */
class CLLicenceModel extends Model
{
    use HasFactory;

    protected $table = 'cl_forma_lic';

    protected $primaryKey = 'id';

    protected $fillable = [
        'application_id',
        'license_number',
        'dateof_issue',
        'valid_from',
        'valid_to',
        'lic_status',
        'lic_pdf',
        'issued_by',
        'cert_status',
        'cert_pdf',
        'actual_validityto',
    ];

    protected $casts = [
        'dateof_issue' => 'date',
        'valid_from' => 'date',
        'valid_to' => 'date',
        'actual_validityto' => 'date',
        'issued_by' => 'integer',
    ];

    /** lic_status is char(5), so PostgreSQL pads it with spaces. */
    public function getLicStatusAttribute($value)
    {
        return $value === null ? null : trim($value);
    }

    public function scopeForApplication($query, string $applicationId)
    {
        return $query->where('application_id', $applicationId);
    }

    public function scopeForLicenceNumber($query, string $licenseNumber)
    {
        return $query->where('license_number', $licenseNumber);
    }
}
