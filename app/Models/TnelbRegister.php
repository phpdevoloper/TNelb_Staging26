<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Applicant registration record (tnelb_registers). */
class TnelbRegister extends Model
{
    use HasFactory;

    protected $table = 'tnelb_registers';

    protected $primaryKey = 'id';

    protected $fillable = [
        'salutation',
        'first_name',
        'last_name',
        'gender',
        'mobile',
        'email',
        'address',
        'state',
        'district',
        'pincode',
        'login_id',
        'address_line1',
        'address_line2',
        'city',
        'date_of_birth',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->salutation} {$this->first_name} {$this->last_name}");
    }

    public static function getMobileNo(string $loginId): ?string
    {
        return static::where('login_id', $loginId)->value('mobile');
    }
}
