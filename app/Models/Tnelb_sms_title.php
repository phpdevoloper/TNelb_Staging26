<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tnelb_sms_title extends Model
{
    use HasFactory;

       protected $table = 'tnelb_sms_titles';

    // Primary key (PostgreSQL serial column)
    protected $primaryKey = 'id';

    // If primary key is auto-incrementing
    public $incrementing = true;

    // Primary key type
    protected $keyType = 'int';

    // Fillable fields for mass assignment


    

    protected $fillable = [
        'title_name',
        'created_by',
        'updated_by',
        'status',
        'ipaddress',
    ];


    // Timestamps are already handled (created_at / updated_at)
    public $timestamps = true;
}
