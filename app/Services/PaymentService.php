<?php
namespace App\Services;
use App\Http\Requests\PaymentRequest;
use App\Models\{User, Tenant, RentalBill, Payment, PaymentReversal, StallAssignment};
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
class PaymentService
{
    public function createDraft(User $actor, array $data)
    {
        $this->authorize($actor, "payments.record");
        $typed = array_key_exists('payment_type', $data);
        $d = Validator::make($data, PaymentRequest::paymentRules($typed))->validate();
        unset($d['save_another']);
        if ($d["payment_date"] !== today()->toDateString()) {
            $this->authorize($actor, "financial.backdate");
        }
        if (!$typed) {
            $d['receipt_reference'] = strtoupper(trim($d['receipt_reference']));
        }
        $d['method'] = $d['method'] ?? 'unspecified';
        $d['allocations'] = $d['allocations'] ?? [];
        $d["amount"] = Money::positive($d["amount"]);
        ksort($d["allocations"], SORT_NUMERIC);
        foreach ($d["allocations"] as $id => $amount) {
            $this->check(ctype_digit((string) $id), "Invalid bill identifier.");
            $d["allocations"][$id] = Money::positive($amount);
        }
        $assignmentId = $d['assignment_id'] ?? null;
        if (!$typed) {
            // Keep the fingerprint used by earlier versions for legacy retries.
            unset($d['assignment_id']);
        }
        $hash = hash('sha256', json_encode($d));
        try {
            return DB::transaction(function () use ($actor, $d, $hash, $typed, $assignmentId) {
                Tenant::withTrashed()->whereKey($d['tenant_id'])->lockForUpdate()->firstOrFail();
                $existing = Payment::where('idempotency_key', $d['idempotency_key'])->first();
                if ($existing) {
                    return $this->replay($existing, $actor, $hash);
                }

                $original = $this->correctionSource($actor, $d);
                if (!$typed) {
                    $this->validateLegacyReceipt($d['receipt_reference'], $original);
                }

                $rootId = null;
                if ($typed) {
                    $assignment = StallAssignment::whereKey($assignmentId)->lockForUpdate()->first();
                    $this->check($assignment && $assignment->tenant_id == $d['tenant_id'],
                        'Select an assignment belonging to this tenant.');
                    if (!empty($d['period_from'])) {
                        $this->check($d['period_from'] >= $assignment->start_date
                            && (!$assignment->end_date || $d['period_to'] <= $assignment->end_date),
                            'The coverage period must be within the selected stall assignment.');
                    }
                    $this->check(!$d['allocations'] || $d['payment_type'] === 'regular_rent',
                        'Only regular rental payments can be allocated to bills.');
                    $rootId = $this->resolveReceiptRoot($actor, $d, $original);
                }

                if ($d['allocations']) {
                    $this->validateAllocations($d['tenant_id'], $d['amount'], $d['allocations'], $assignmentId);
                }
                $p = Payment::create([
                    'reference' => 'P-'.strtoupper(substr(str_replace('-', '', $d['idempotency_key']), 0, 20)),
                    'tenant_id' => $d['tenant_id'],
                    'payment_date' => $d['payment_date'],
                    'amount' => $d['amount'],
                    'method' => $d['method'],
                    'receipt_reference' => $d['receipt_reference'],
                    'active_receipt_reference' => $typed ? null : $d['receipt_reference'],
                    'replacement_of_id' => $d['replacement_of_id'] ?? null,
                    'idempotency_key' => $d['idempotency_key'],
                    'request_hash' => $hash,
                    'status' => 'draft',
                    'reconciliation_status' => 'pending',
                    'recorded_by' => $actor->id,
                    'remarks' => $d['remarks'] ?? null,
                ]);
                if ($typed) {
                    $p->detail()->create([
                        'stall_assignment_id' => $assignmentId,
                        'receipt_root_id' => $rootId ?? $p->id,
                        'payment_type' => $d['payment_type'],
                        'period_from' => $d['period_from'] ?? null,
                        'period_to' => $d['period_to'] ?? null,
                    ]);
                }
                foreach ($d['allocations'] as $id => $amount) {
                    $p->allocations()->create(['rental_bill_id' => $id, 'amount' => $amount]);
                }
                Audit::record($actor, 'payment.recorded', $p, $original ? $this->auditValues($original) : [],
                    $this->auditValues($p));
                return $p;
            }, 3);
        } catch (QueryException $error) {
            // A simultaneous request for another tenant can still contend on the global UUID.
            if ((string) $error->getCode() === '23000') {
                $existing = Payment::where('idempotency_key', $d['idempotency_key'])->first();
                if ($existing) {
                    return $this->replay($existing, $actor, $hash);
                }
            }
            throw $error;
        }
    }

    private function replay(Payment $existing, User $actor, string $hash)
    {
        $this->check($existing->recorded_by == $actor->id && hash_equals($existing->request_hash, $hash),
            'Submission key was used for different payment information.');
        return $existing;
    }

    private function correctionSource(User $actor, array $data)
    {
        if (empty($data['replacement_of_id'])) {
            return null;
        }

        $original = Payment::whereKey($data['replacement_of_id'])->lockForUpdate()->firstOrFail();
        $this->authorizeReceiptAccess($actor, $original);
        $this->check(
            ($original->status === 'void' || ($original->status === 'posted' && $original->reversal))
                && !Payment::where('replacement_of_id', $original->id)->exists(),
            'Correction must replace a voided draft or reversed payment that has not already been replaced.'
        );
        return $original;
    }

    private function validateLegacyReceipt(string $reference, ?Payment $original)
    {
        $this->check(!$original || !$original->detail, 'Select a payment type for this correction.');
        $this->check(!Payment::where('active_receipt_reference', $reference)->exists(),
            'This receipt reference is already reserved by an unreversed payment.');
        if (Payment::where('receipt_reference', $reference)->exists()) {
            $this->check($original && $original->receipt_reference === $reference,
                'Use the reversed payment correction action to reuse its receipt reference.');
        }
    }

    private function resolveReceiptRoot(User $actor, array $data, ?Payment $original)
    {
        if (!empty($data['receipt_root_id'])) {
            $root = Payment::with('detail')->findOrFail($data['receipt_root_id']);
            $this->authorizeReceiptAccess($actor, $root);
            $this->check($root->receiptRootId() == $root->id
                && $root->receipt_reference === $data['receipt_reference']
                && $root->payment_date === $data['payment_date'],
                'The receipt reference and payment date must match the receipt you are continuing.');
            return $root->id;
        }

        if ($original && $original->receipt_reference === $data['receipt_reference']
            && $original->payment_date === $data['payment_date']) {
            return $original->receiptRootId();
        }

        return null;
    }

    private function authorizeReceiptAccess(User $actor, Payment $payment)
    {
        if ($payment->recorded_by != $actor->id && !$actor->can('view', $payment)) {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        }
    }

    private function auditValues(Payment $payment)
    {
        return $payment->only(['tenant_id', 'payment_date', 'receipt_reference', 'amount', 'method',
            'status', 'replacement_of_id', 'reconciliation_status']) + ($payment->detail
            ? $payment->detail->only(['stall_assignment_id', 'receipt_root_id', 'payment_type', 'period_from', 'period_to'])
            : []);
    }

    public function post(User $actor, Payment $payment)
    {
        $this->authorize($actor, "payments.post");
        return DB::transaction(function () use ($actor, $payment) {
            Tenant::withTrashed()->whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->status === "posted") {
                return $p;
            }
            $this->check($p->status === "draft", "Only drafts may be posted.");
            $allocations = $p
                ->allocations()
                ->orderBy("rental_bill_id")
                ->pluck("amount", "rental_bill_id")
                ->map(function ($v) {
                    return (string) $v;
                })
                ->all();
            if ($allocations || !$p->detail) {
                $this->check(!$p->detail || $p->detail->payment_type === 'regular_rent',
                    'Only regular rental payments can be allocated to bills.');
                $this->validateAllocations($p->tenant_id, $p->amount, $allocations,
                    optional($p->detail)->stall_assignment_id);
            }
            $before = $this->auditValues($p);
            $p->update(["status" => "posted", "posted_by" => $actor->id, "posted_at" => now()]);
            Audit::record(
                $actor,
                "payment.posted",
                $p,
                $before,
                $this->auditValues($p),
            );
            return $p;
        }, 3);
    }

    public function cancelDraft(User $actor, Payment $payment, $reason)
    {
        $this->authorize($actor, "payments.record");
        Validator::make(
            ["reason" => $reason],
            ["reason" => "required|string|min:5|max:1000"],
        )->validate();
        return DB::transaction(function () use ($actor, $payment, $reason) {
            Tenant::withTrashed()->whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($p->recorded_by != $actor->id && !$actor->can("payments.reverse")) {
                throw new \Illuminate\Auth\Access\AuthorizationException();
            }
            if ($p->status === "void") {
                return $p;
            }
            $this->check($p->status === "draft", "Posted payments require a reversal.");
            $before = $this->auditValues($p);
            $p->update(["status" => "void", "active_receipt_reference" => null]);
            Audit::record($actor, "payment.draft_voided", $p, $before, $this->auditValues($p), $reason);
            return $p;
        }, 3);
    }
    public function reverse(User $actor, Payment $payment, $reason)
    {
        $this->authorize($actor, "payments.reverse");
        Validator::make(
            ["reason" => $reason],
            ["reason" => "required|string|min:5|max:1000"],
        )->validate();
        return DB::transaction(function () use ($actor, $payment, $reason) {
            Tenant::withTrashed()->whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->check($p->status === "posted", "Only posted payments may be reversed.");
            if ($p->reversal) {
                return $p->reversal;
            }
            $p->update(["active_receipt_reference" => null]);
            $r = PaymentReversal::create([
                "payment_id" => $p->id,
                "reason" => $reason,
                "reversed_by" => $actor->id,
            ]);
            Audit::record($actor, "payment.reversed", $p, $this->auditValues($p), ["status" => "reversed"], $reason);
            return $r;
        }, 3);
    }
    public function reconcile(User $actor, Payment $payment, $reason)
    {
        $this->authorize($actor, "payments.reconcile");
        Validator::make(
            ["reason" => $reason],
            ["reason" => "required|string|min:5|max:1000"],
        )->validate();
        return DB::transaction(function () use ($actor, $payment, $reason) {
            Tenant::withTrashed()->whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->check(
                $p->status === "posted" && !$p->reversal,
                "Only unreversed posted payments can be confirmed.",
            );
            if ($p->reconciliation_status === "confirmed") {
                return $p;
            }
            $p->update([
                "reconciliation_status" => "confirmed",
                "reconciled_by" => $actor->id,
                "reconciled_at" => now(),
            ]);
            Audit::record(
                $actor,
                "payment.reconciled",
                $p,
                [],
                ["reconciliation_status" => "confirmed"],
                $reason,
            );
            return $p;
        }, 3);
    }
    private function validateAllocations($tenantId, $amount, array $allocations, $assignmentId = null)
    {
        $total = "0.00";
        $ids = array_keys($allocations);
        sort($ids, SORT_NUMERIC);
        $bills = RentalBill::whereIn("id", $ids)
            ->orderBy("id")
            ->lockForUpdate()
            ->get()
            ->keyBy("id");
        foreach ($allocations as $id => $value) {
            $bill = $bills->get($id);
            $this->check(
                $bill && $bill->tenant_id == $tenantId && $bill->status === "posted"
                    && ($assignmentId === null || $bill->stall_assignment_id == $assignmentId),
                "All allocations must belong to posted bills for the selected tenant and assignment.",
            );
            $value = Money::positive((string) $value);
            $this->check(
                bccomp($value, $bill->balance(), 2) <= 0,
                "Allocation exceeds the outstanding bill balance.",
            );
            $total = bcadd($total, $value, 2);
        }
        $this->check(
            bccomp($total, $amount, 2) === 0,
            "Allocate the entire payment exactly. Advance credit requires an approved policy.",
        );
    }
    private function authorize($actor, $permission)
    {
        if (!$actor->active || !$actor->can($permission)) {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        }
    }
    private function check($ok, $message)
    {
        if (!$ok) {
            throw ValidationException::withMessages(["payment" => $message]);
        }
    }
}
