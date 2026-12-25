<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalBillDetail extends Model
{
    public const LABELS = [
        'regular_rent' => 'Regular Rental',
        'advance_rent' => 'Advance Rental',
        'security_deposit' => 'Security Deposit',
    ];

    protected $primaryKey = 'rental_bill_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['submission_key', 'request_hash'];
    protected $casts = ['basis' => 'array', 'computed_amount' => 'decimal:2', 'billing_days' => 'integer', 'amount_overridden' => 'boolean'];

    public function bill()
    {
        return $this->belongsTo(RentalBill::class, 'rental_bill_id');
    }

    protected static function booted(): void
    {
        $retain = static function () {
            throw new \LogicException('Direct billing details are immutable.');
        };
        static::updating($retain);
        static::deleting($retain);
    }
}
