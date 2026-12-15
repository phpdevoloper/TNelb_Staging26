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

    /** Registered date of birth (Y-m-d) for a login, or null when none is on record. */
    public static function dateOfBirthFor(string $loginId): ?string
    {
        $loginId = trim($loginId);
        if ($loginId === '') {
            return null;
        }

        return \App\Casts\CalendarDate::ymd(static::where('login_id', $loginId)->value('date_of_birth'));
    }
}
