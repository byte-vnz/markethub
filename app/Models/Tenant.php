<?php
namespace App\Models;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Tenant extends Model
{
    use SoftDeletes;

    protected $guarded = ["id"];
    protected $attributes = ['status'=>'active'];
    protected $hidden = ['government_id_number', 'registration_draft'];
    protected $casts = ['government_id_number' => 'encrypted', 'registration_draft' => 'encrypted:array',
        'registered_at'=>'datetime'];
    protected static function booted()
    {
        static::creating(function ($tenant) {
            if (!app()->environment('testing') || trim((string) $tenant->reference) === '') {
                $tenant->reference = app(\App\Services\TenantReferenceService::class)->allocate();
            }
            if ($tenant->status === 'active' && $tenant->registered_at === null) {
                $tenant->registered_at = $tenant->created_at ?? now();
            }
        });
        static::updating(function ($tenant) {
            if ($tenant->isDirty('reference')) {
                throw new \LogicException('Tenant references cannot be changed after creation.');
            }
        });
        static::deleting(function ($tenant) {
            if ($tenant->isForceDeleting() || $tenant->status !== 'inactive') {
                throw new \LogicException('Use tenant account deactivation to retain the tenant record.');
            }
        });
        static::restoring(function ($tenant) {
            if ($tenant->status !== 'active') {
                throw new \LogicException('Use tenant account reactivation to restore the tenant record.');
            }
        });
    }

    public function isActiveAccount(): bool
    {
        return $this->status === 'active' && !$this->trashed();
    }

    public function scopeActive($query)
    {
        return $query->where('tenants.status', 'active');
    }
    public function helpers()
    {
        return $this->hasMany(TenantHelper::class);
    }
    public function getMaskedGovernmentIdNumberAttribute()
    {
        return $this->governmentId()['masked'];
    }

    public function governmentId(): array
    {
        try {
            $value = ($this->attributes['government_id_number'] ?? '') === ''
                ? null : $this->getAttribute('government_id_number');
            if ($value !== null && !self::isGovernmentIdNumber($value)) {
                throw new DecryptException('Saved government ID has an unexpected format.');
            }
        } catch (DecryptException | \TypeError | \ErrorException $exception) {
            return ['value'=>null, 'masked'=>null, 'unreadable'=>true];
        }
        $masked = $value === null || $value === '' ? null
            : (mb_strlen($value) > 4 ? '••••'.mb_substr($value, -4) : '••••');
        return ['value'=>$value, 'masked'=>$masked, 'unreadable'=>false];
    }

    public static function isRegistrationDraft($draft): bool
    {
        if (!is_array($draft) || !is_string($draft['version'] ?? null)
            || !is_array($draft['businesses'] ?? []) || !is_array($draft['assignments'] ?? [])) {
            return false;
        }
        foreach ($draft['businesses'] ?? [] as $businessId) {
            if (!is_int($businessId) && !(is_string($businessId) && ctype_digit($businessId))) {
                return false;
            }
        }
        foreach ($draft['assignments'] ?? [] as $selection) {
            if (!is_array($selection) || !isset($selection['business_id']) ||
                (!is_int($selection['business_id']) &&
                    !(is_string($selection['business_id']) && ctype_digit($selection['business_id'])))) {
                return false;
            }
            foreach ($selection as $field => $value) {
                if ($field === 'helpers') {
                    if (!is_array($value)) {
                        return false;
                    }
                    foreach ($value as $helper) {
                        if (!is_array($helper) || array_filter($helper, static function ($item) {
                            return $item !== null && !is_scalar($item);
                        })) {
                            return false;
                        }
                    }
                } elseif ($value !== null && !is_scalar($value)) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function isGovernmentIdNumber(string $value): bool
    {
        return trim($value) !== '' && mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value) <= 120 && !preg_match('/[\x00-\x1F\x7F]/', $value)
            && !self::isEncryptionEnvelope($value);
    }

    private static function isEncryptionEnvelope(string $value): bool
    {
        $decoded = base64_decode($value, true);
        $payload = $decoded === false ? null : json_decode($decoded, true);
        return is_array($payload) && isset($payload['iv'], $payload['value'], $payload['mac']);
    }
    public function businesses()
    {
        return $this->hasMany(Business::class);
    }
    public function contracts()
    {
        return $this->hasMany(LeaseContract::class);
    }
    public function assignments()
    {
        return $this->hasMany(StallAssignment::class);
    }
    public function bills()
    {
        return $this->hasMany(RentalBill::class);
    }
    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
