<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guardian extends Model
{
    use BelongsToSchool;

    protected $fillable = ['title', 'first_name', 'last_name', 'gender', 'phone', 'alt_phone', 'email', 'occupation', 'address'];

    public static function normalizePhone(?string $phone): ?string
    {
        $phone = preg_replace('/[\s\-\(\)\.]/', '', (string) $phone);

        return $phone === '' ? null : $phone;
    }

    public function setPhoneAttribute($value): void
    {
        $this->attributes['phone'] = self::normalizePhone($value);
    }

    public function setAltPhoneAttribute($value): void
    {
        $this->attributes['alt_phone'] = self::normalizePhone($value);
    }

    /** Same-school guardians sharing this phone number (last 10 digits) or email. */
    public static function duplicatesFor(int $schoolId, ?string $phone, ?string $email, ?int $exceptId = null)
    {
        $phone = self::normalizePhone($phone);
        $tail = $phone ? substr(preg_replace('/\D/', '', $phone), -10) : null;
        if (! $tail && ! $email) {
            return collect();
        }

        return static::withoutGlobalScopes()->where('school_id', $schoolId)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(function ($q) use ($tail, $email) {
                if ($tail) {
                    $q->orWhere('phone', 'like', '%'.$tail)->orWhere('alt_phone', 'like', '%'.$tail);
                }
                if ($email) {
                    $q->orWhere('email', $email);
                }
            })->limit(5)->get();
    }

    public function links(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    public function activeLinks(): HasMany
    {
        return $this->hasMany(StudentGuardian::class)->where('status', 'active');
    }

    public function fullName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->first_name.' '.$this->last_name);
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }
}
