<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentDetail extends Model
{
    public const TYPES = [
        'regular_rent' => 'Regular Rental Payment',
        'advance_rent' => 'Advance Rental Payment',
        'security_deposit' => 'Security Deposit',
    ];

    protected $primaryKey = 'payment_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['stall_assignment_id', 'receipt_root_id', 'payment_type', 'period_from', 'period_to'];

    protected static function booted()
    {
        static::updating(function () {
            throw new \LogicException('Payment details are immutable. Record a linked correction.');
        });
        static::deleting(function () {
            throw new \LogicException('Payment details must be retained.');
        });
    }

    public function assignment()
    {
        return $this->belongsTo(StallAssignment::class, 'stall_assignment_id');
    }
}
