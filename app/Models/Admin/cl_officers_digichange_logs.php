<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class cl_officers_digichange_logs extends Model
{
    use HasFactory;

     protected $table = 'cl_officers_digichange_logs';

    /**
     * The primary key associated with the table.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'application_id',
        'license_number',
        'old_valid_from',
        'old_date_ofissue',
        'old_valid_to',
        'dateof_issue',
        'valid_from',
        'valid_to',
        'lic_status',
        'license_type',
        'appl_type',
        'created_at',
        'updated_at',
        'ipaddress',
        'processed_by'
    ];
}
