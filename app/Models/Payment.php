<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model
{
    protected $guarded = ["id"];
    protected $casts = ["amount" => "decimal:2"];
    public function tenant()
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }
    public function officer()
    {
        return $this->belongsTo(User::class, "recorded_by");
    }
    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }
    public function detail()
    {
        return $this->hasOne(PaymentDetail::class);
    }

    public function receiptRootId()
    {
        return optional($this->detail)->receipt_root_id ?: $this->id;
    }

    public function receiptPayments()
    {
        $root = $this->receiptRootId();

        return static::where(function ($query) use ($root) {
            $query->whereKey($root)->orWhereHas('detail', function ($detail) use ($root) {
                $detail->where('receipt_root_id', $root);
            });
        });
    }

    public function receiptTotal()
    {
        return \App\Services\Ledger::sum($this->receiptPayments()->where('status', '!=', 'void')
            ->whereDoesntHave('reversal'), 'amount');
    }

    public function typeLabel()
    {
        return PaymentDetail::TYPES[optional($this->detail)->payment_type] ?? 'Legacy Payment';
    }

    public function coverageLabel()
    {
        if ($this->detail && $this->detail->period_from) {
            return $this->detail->period_from.' to '.$this->detail->period_to;
        }

        return 'Not Specified';
    }

    public function reversal()
    {
        return $this->hasOne(PaymentReversal::class);
    }
    public function scopeEffective($q)
    {
        return $q->where("status", "posted")->whereDoesntHave("reversal");
    }
    protected static function booted()
    {
        static::updating(function ($m) {
            if (
                $m->getOriginal("status") === "posted" &&
                array_diff(array_keys($m->getDirty()), [
                    "reconciliation_status",
                    "reconciled_by",
                    "reconciled_at",
                    "active_receipt_reference",
                    "updated_at",
                ])
            ) {
                throw new \LogicException("Posted payments are immutable. Reverse instead.");
            }
        });
        static::deleting(function () {
            throw new \LogicException("Payments must be retained.");
        });
    }
}
