<?php

namespace App\Services;

use App\Http\Requests\DirectBillingRequest;
use App\Models\{Payment, PaymentDetail, RentalBill, RentalBillDetail, Stall, StallAssignment, Tenant, User};
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DirectBillingService
{
    private $calculator;

    public function __construct(RentalCalculationService $calculator)
    {
        $this->calculator = $calculator;
    }

    public static function canCreate(User $actor): bool
    {
        return $actor->active && $actor->can('billing.generate') && $actor->can('billing.post');
    }

    public function preview(User $actor, array $input): array
    {
        $this->authorize($actor);
        $data = Validator::make($input, DirectBillingRequest::billingRules(true))->validate();
        $assignment = StallAssignment::with('stall.category.businessCategory', 'stall.section', 'tenant', 'business')->findOrFail($data['assignment_id']);
        $basis = $this->describe($assignment, $assignment->stall);

        try {
            return $this->quote($assignment, $assignment->stall, $data, $basis);
        } catch (ValidationException $error) {
            return ['basis' => $basis, 'issue' => collect($error->errors())->flatten()->first()];
        }
    }

    public function save(User $actor, array $input): RentalBill
    {
        $this->authorize($actor);
        $data = Validator::make($input, DirectBillingRequest::billingRules() + ['submission_key' => 'required|uuid'])->validate();
        $key = strtolower($data['submission_key']);
        $amount = isset($data['final_amount']) ? Money::normalize($data['final_amount']) : null;
        $from = $data['period_from'] ?? null;
        $to = $data['period_to'] ?? null;
        $type = $data['particulars'];
        $remarks = $data['remarks'] ?? null;
        $hash = hash('sha256', json_encode([(int) $data['assignment_id'], $type, $from, $to, $amount, $remarks], JSON_THROW_ON_ERROR));
        $assignment = StallAssignment::findOrFail($data['assignment_id']);

        try {
            return DB::transaction(function () use ($actor, $assignment, $data, $key, $amount, $from, $to, $type, $remarks, $hash) {
                Tenant::withTrashed()->whereKey($assignment->tenant_id)->lockForUpdate()->firstOrFail();
                $stall = Stall::whereKey($assignment->stall_id)->lockForUpdate()->firstOrFail();
                $assignment = StallAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
                $existing = RentalBillDetail::where('submission_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    return $this->replay($existing, $actor, $hash);
                }

                $quote = $this->quote($assignment, $stall, $data, $this->describe($assignment, $stall));
                $computed = $quote['computed_amount'];
                $final = $amount ?? $computed;
                $this->check($final !== null && (bccomp($final, '0', 2) > 0 || $computed === '0.00'),
                    'final_amount', 'Enter a positive final amount unless the assessed rent is zero.');
                $overridden = $computed !== null && bccomp($computed, $final, 2) !== 0;

                if ($type === 'security_deposit') {
                    $deposit = $assignment->bills()->where('status', 'posted')->where('amount', $final)
                        ->where('coverage_start', $from)->where('coverage_end', $to)
                        ->whereHas('detail', fn ($detail) => $detail->where('particulars', 'security_deposit'));
                    $this->check(!$deposit->lockForUpdate()->first(), 'final_amount', 'An identical security deposit bill already exists.');
                }

                $bill = RentalBill::create([
                    'reference' => 'B-'.Str::uuid(), 'stall_assignment_id' => $assignment->id,
                    'tenant_id' => $assignment->tenant_id, 'stall_id' => $stall->id,
                    // Legacy period keys remain intact. Direct billing stores its real dates in coverage_start/end.
                    'period' => 'D'.strtoupper(Str::random(9)), 'coverage_start' => $from, 'coverage_end' => $to,
                    'due_date' => $to ?? today()->toDateString(), 'amount' => $final, 'status' => 'posted',
                    'created_by' => $actor->id, 'posted_by' => $actor->id, 'posted_at' => now(),
                ]);
                $bill->detail()->create([
                    'particulars' => $type, 'submission_key' => $key, 'request_hash' => $hash,
                    'computed_amount' => $computed, 'billing_days' => $quote['billing_days'],
                    'amount_overridden' => $overridden, 'remarks' => $remarks,
                    'basis' => $quote['basis'] + ['segments' => $quote['segments'], 'warnings' => $quote['warnings']],
                ]);

                if ($computed === null) {
                    $bill->items()->create(['description' => RentalBillDetail::LABELS[$type], 'amount' => $final]);
                } else {
                    foreach ($quote['segments'] as $segment) {
                        $bill->items()->create([
                            'description' => ($segment['override_id'] ? 'Approved rental override · ' : 'Base rent · ')
                                .$segment['from'].' to '.$segment['to'].' ('.$segment['days'].' days)',
                            'amount' => $segment['amount'],
                        ]);
                    }
                    if ($overridden) {
                        $bill->items()->create(['description' => 'Final amount adjustment at creation', 'amount' => bcsub($final, $computed, 2)]);
                    }
                }

                Audit::record($actor, 'bill.created_and_posted', $bill, [], [
                    'status' => 'posted', 'amount' => $final, 'computed_amount' => $computed,
                    'amount_overridden' => $overridden, 'particulars' => $type, 'stall_assignment_id' => $assignment->id,
                    'coverage_start' => $from, 'coverage_end' => $to,
                ]);
                return $bill;
            }, 3);
        } catch (QueryException $error) {
            // The database arbitrates simultaneous uses of a key, including those for different tenants.
            if (strpos($error->getMessage(), 'rental_bill_details_submission_key_unique') === false
                && strpos($error->getMessage(), 'rental_bill_details.submission_key') === false) {
                throw $error;
            }
            return $this->replay(RentalBillDetail::where('submission_key', $key)->useWritePdo()->firstOrFail(), $actor, $hash);
        }
    }

    private function quote(StallAssignment $assignment, Stall $stall, array $data, array $basis): array
    {
        $type = $data['particulars'];
        $deposit = $type === 'security_deposit';
        $from = $data['period_from'] ?? null;
        $to = $data['period_to'] ?? null;
        $warnings = [];
        $segments = [];
        $days = null;
        $computed = null;

        try {
            $basis = $this->calculator->stallRateBasis($stall) + $basis;
        } catch (ValidationException $error) {
            if (!$deposit) {
                throw $error;
            }
        }

        if ($from !== null) {
            $this->check($from >= '1000-01-01' && $to <= '9999-12-31', 'period_from', 'Choose a supported calendar date.');
            $this->check($from >= $assignment->start_date && (!$assignment->end_date || $to <= $assignment->end_date),
                'period_from', 'The billing period must fit within the selected assignment.');
        }

        if (!$deposit && $from !== null) {
            $this->check($type !== 'advance_rent' || $from > today()->toDateString(),
                'period_from', 'Advance Rental must start in the future.');
            $warnings = $this->rentalWarnings($assignment, $type, $from, $to);
            $segments = $this->segments($assignment, $basis['daily_rental'], $from, $to);
            $computed = array_reduce($segments, fn ($total, $line) => bcadd($total, $line['amount'], 2), '0.00');
            $this->check(bccomp($computed, '999999999999.99', 2) <= 0, 'period_to', 'The computed amount exceeds the supported monetary limit.');
            $days = array_sum(array_column($segments, 'days'));
        }

        return ['basis' => $basis, 'computed_amount' => $computed, 'billing_days' => $days, 'segments' => $segments, 'warnings' => $warnings];
    }

    private function segments(StallAssignment $assignment, string $base, string $from, string $to): array
    {
        $segments = [];
        $overrides = $assignment->rentalOverrides()->covering($from, $to)->orderBy('effective_from')->orderBy('id')
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->get();
        $cursor = $from;
        foreach ($overrides as $override) {
            $first = max($from, $override->effective_from);
            $last = min($to, $override->lastCoveredDate() ?? $to);
            $this->check($cursor !== null && $first >= $cursor, 'period_from', 'More than one approved override covers the same day.');
            if ($first > $cursor) {
                $segments[] = $this->segment($cursor, CarbonImmutable::parse($first)->subDay()->toDateString(), $base);
            }
            // The approved daily amount includes the verified area used when approving a per-area override.
            $segments[] = $this->segment($first, $last, $override->proposed_daily_rental, $override->id);
            $cursor = $last === $to ? null : CarbonImmutable::parse($last)->addDay()->toDateString();
        }
        if ($cursor !== null) {
            $segments[] = $this->segment($cursor, $to, $base);
        }
        return $segments;
    }

    private function segment(string $from, string $to, string $daily, ?int $overrideId = null): array
    {
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        return ['from' => $from, 'to' => $to, 'days' => $days, 'daily_rental' => $daily,
            'override_id' => $overrideId, 'amount' => bcmul($daily, (string) $days, 2)];
    }

    private function rentalWarnings(StallAssignment $assignment, string $type, string $from, string $to): array
    {
        $warnings = [];
        $bills = $assignment->bills()->rentalObligations()->overlappingCoverage($from, $to)
            ->whereIn('status', ['draft', 'posted'])->with(['detail' => function ($query) {
                if (DB::transactionLevel() > 0) {
                    $query->lockForUpdate();
                }
            }])
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->get();
        foreach ($bills as $bill) {
            $existingType = optional($bill->detail)->particulars ?? 'regular_rent';
            $this->check($bill->coverage() !== [$from, $to], 'period_from', 'A rental bill already covers these exact dates.');
            $this->check($existingType === 'regular_rent' && $type === 'regular_rent',
                'period_from', 'Advance Rental and other rental bills cannot cover the same days.');
        }
        if ($bills->isNotEmpty()) {
            $warnings[] = 'An existing rental bill covers part of this period. Review both obligations.';
        }

        $unlinked = PaymentDetail::where('stall_assignment_id', $assignment->id)->whereIn('payment_type', ['regular_rent', 'advance_rent'])
            ->where('period_from', '<=', $to)->where('period_to', '>=', $from)
            ->whereIn('payment_id', Payment::where('status', 'posted')->whereDoesntHave('reversal')->whereDoesntHave('allocations')->select('id'));
        if ($unlinked->exists()) {
            $warnings[] = 'An independent rental payment covers part of this period. The payment remains unallocated.';
        }
        return $warnings;
    }

    private function describe(StallAssignment $assignment, Stall $stall): array
    {
        $child = $stall->category;
        $parent = optional($child)->businessCategory;
        return [
            'tenant_name' => $assignment->tenant->name, 'business_name' => optional($assignment->business)->name,
            'stall_code' => $stall->code, 'section_name' => optional($stall->section)->name,
            'stall_category_id' => optional($child)->id, 'stall_category_name' => optional($child)->name,
            'business_category_id' => optional($parent)->id, 'business_category_name' => optional($parent)->name,
            'location_type' => $stall->location_type, 'floor_area' => (string) $stall->area,
        ];
    }

    private function replay(RentalBillDetail $detail, User $actor, string $hash): RentalBill
    {
        // The winning row may have committed after this transaction began.
        $bill = $detail->bill()->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $this->check((int) $bill->created_by === (int) $actor->id && hash_equals($detail->request_hash, $hash),
            'submission_key', 'This billing submission has already been used. Open a new billing form.');
        return $bill;
    }

    private function authorize(User $actor): void
    {
        if (!self::canCreate($actor)) {
            throw new AuthorizationException();
        }
    }

    private function check(bool $condition, string $field, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
