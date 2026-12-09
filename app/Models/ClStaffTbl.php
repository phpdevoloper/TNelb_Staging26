<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Staff / competency certificate rows attached to a contractor application (cl_staff_tbl). */
class ClStaffTbl extends Model
{
    use HasFactory;

    protected $table = 'cl_staff_tbl';

    protected $primaryKey = 'id';

    protected $fillable = [
        'login_id',
        'application_id',
        'staff_category',
        'staff_cc_no',
        'staff_cc_validity_from',
        'staff_cc_validity_to',
        'appointment_letter',
        'consent_letter',
        'staff_flag',
        'staff_cc_first_issue',
        'app_doc',
        'cons_doc',
        'row_index',
        'staff_status',
        'staff_designation',
        'staff_name',
        'form_name',
        'license_name',
        'appl_type',
    ];

    protected $casts = [
        'staff_cc_validity_from' => 'date',
        'staff_cc_validity_to' => 'date',
        'staff_cc_first_issue' => 'date',
        'row_index' => 'integer',
    ];

    /** Rows with staff_status = 'A' (active). */
    public function scopeActive($query)
    {
        return $query->where('staff_status', 'A');
    }

    public function scopeForCertificateNo($query, string $certificateNo)
    {
        return $query->where('staff_cc_no', $certificateNo);
    }

    /** Licence issued for this staff row's application. */
    public function licence()
    {
        return $this->hasOne(CLLicenceModel::class, 'application_id', 'application_id');
    }
}
