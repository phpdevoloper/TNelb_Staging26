<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankSolvency extends Model
{
    use HasFactory;

       
    protected $table = 'mst_bank_solvency';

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
        'amount',
        'updated_by',
        'ipaddress',
        'status',
        'form_name',
        'lic_name',
        'appl_type',
        'created_at',
        'updated_at',
    ];
}
