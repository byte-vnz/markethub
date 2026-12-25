<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RentalBill extends Model
{
    protected $guarded = ["id"];
    protected $casts = ["amount" => "decimal:2"];

    public function periodLabel(): string
    {
        if (!$this->coverage_start && $this->detail) {
            return 'No period recorded';
        }
        return $this->coverage_start && $this->coverage_end
            ? $this->coverage_start.' – '.$this->coverage_end : $this->period;
    }

    public function detail()
    {
        return $this->hasOne(RentalBillDetail::class);
    }

    public function scopeOverlappingCoverage($query, string $from, string $to)
    {
        return $query->where(function ($bill) use ($from, $to) {
            $bill->where(function ($dated) use ($from, $to) {
                $dated->where('rental_bills.coverage_start', '<=', $to)->where('rental_bills.coverage_end', '>=', $from);
            })->orWhere(function ($legacy) use ($from, $to) {
                $legacy->whereNull('rental_bills.coverage_start')->whereBetween('rental_bills.period', [substr($from, 0, 7), substr($to, 0, 7)]);
            });
        });
    }

    public function scopeRentalObligations($query)
    {
        return $query->whereDoesntHave('detail', fn ($detail) => $detail->where('particulars', 'security_deposit'));
    }

    public function scopeAllocatableRent($query)
    {
        return $query->whereDoesntHave('detail', fn ($detail) => $detail->where('particulars', '!=', 'regular_rent'));
    }

    public function coverage(): array
    {
        if ($this->coverage_start) {
            return [$this->coverage_start, $this->coverage_end];
        }
        return [$this->period.'-01', \Carbon\CarbonImmutable::parse($this->period.'-01')->endOfMonth()->toDateString()];
    }
    public function assessment()
    {
        return $this->belongsTo(RentalAssessment::class, "rental_assessment_id");
    }
    public function tenant()
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }
    public function stall()
    {
        return $this->belongsTo(Stall::class);
    }
    public function assignment()
    {
        return $this->belongsTo(StallAssignment::class, "stall_assignment_id");
    }
    public function items()
    {
        return $this->hasMany(RentalBillItem::class);
    }
    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }
    public function adjustments()
    {
        return $this->hasMany(BillingAdjustment::class);
    }
    public function applied()
    {
        return (string) $this->allocations()
            ->whereHas("payment", function ($q) {
                $q->where("status", "posted")->whereDoesntHave("reversal");
            })
            ->sum("amount");
    }
    public function total()
    {
        return bcadd($this->amount, (string) $this->adjustments()->sum("amount"), 2);
    }
    public function balance()
    {
        return $this->status === "posted" ? bcsub($this->total(), $this->applied(), 2) : "0.00";
    }
    public function billingStatus()
    {
        if ($this->status !== "posted") {
            return ucfirst($this->status);
        }
        $balance = $this->balance();
        if (bccomp($balance, "0", 2) === 0) {
            if ($this->detail && bccomp($this->total(), '0', 2) === 0) {
                return 'No amount due';
            }
            return "Paid";
        }
        if ($this->due_date < today()->toDateString()) {
            return "Overdue";
        }
        return bccomp($this->applied(), "0", 2) > 0 ? "Partially paid" : "Unpaid";
    }
    protected static function booted()
    {
        static::updating(function ($m) {
            if ($m->getOriginal("status") === "posted") {
                throw new \LogicException("Posted bills are immutable. Use an adjustment.");
            }
        });
        static::deleting(function () {
            throw new \LogicException("Bills must be retained.");
        });
    }
}
