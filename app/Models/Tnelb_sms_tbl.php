<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tnelb_sms_tbl extends Model
{
    use HasFactory;

       protected $table = 'tnelb_sms_tbl';

    // Primary key (PostgreSQL serial column)
    protected $primaryKey = 'id';

    // If primary key is auto-incrementing
    public $incrementing = true;

    // Primary key type
    protected $keyType = 'int';

    // Fillable fields for mass assignment
    protected $fillable = [
       'templ_id',
       'templ_msg',
       'status',
       'flag',
       'title',
        'created_by',
        'updated_by',
   
        'ipaddress',
    ];

    // Timestamps are already handled (created_at / updated_at)
    public $timestamps = true;


}
