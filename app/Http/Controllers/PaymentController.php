<?php
namespace App\Http\Controllers;
use App\Models\{Payment, PaymentDetail, Tenant, PaymentAllocation};
use Illuminate\Support\Facades\DB;
use App\Services\{PaymentService, Ledger};
use App\Http\Requests\PaymentRequest;
use Illuminate\Http\Request;
class PaymentController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize("payments.view");
        $stallColumns = ['market_id' => 'market_id', 'section_id' => 'market_section_id', 'stall_id' => 'id'];
        $filters = $r->validate(array_fill_keys(array_merge(array_keys($stallColumns),
            ['assignment_id', 'tenant_id', 'recorded_by']), 'nullable|integer|min:1') + [
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($r->filled('from') ? '|after_or_equal:from' : ''),
            'coverage_from' => 'nullable|date_format:Y-m-d',
            'coverage_to' => 'nullable|date_format:Y-m-d'.($r->filled('coverage_from') ? '|after_or_equal:coverage_from' : ''),
            'payment_type' => 'nullable|in:legacy,'.implode(',', array_keys(PaymentDetail::TYPES)),
            'receipt_reference' => 'nullable|string|max:120',
            'status' => 'nullable|in:draft,posted,void,reversed',
        ]);
        $q = Payment::query()->with('tenant', 'officer', 'reversal', 'allocations.bill.stall', 'detail.assignment.stall');
        $q->leftJoin('payment_details AS pd', 'pd.payment_id', '=', 'payments.id')->select('payments.*');
        $amountColumn = 'payments.amount';
        $assignmentId = $filters['assignment_id'] ?? null;
        $stallFilters = array_filter(array_intersect_key($filters, $stallColumns));
        if ($assignmentId || $stallFilters) {
            $stallScope = function ($stall) use ($stallFilters, $stallColumns) {
                foreach ($stallFilters as $key => $value) {
                    $stall->where($stallColumns[$key], $value);
                }
            };
            $allocationScope = function ($allocation) use ($assignmentId, $stallFilters, $stallScope) {
                $allocation->whereHas('bill', function ($bill) use ($assignmentId, $stallFilters, $stallScope) {
                    if ($assignmentId) {
                        $bill->where('stall_assignment_id', $assignmentId);
                    }
                    if ($stallFilters) {
                        $bill->whereHas('stall', $stallScope);
                    }
                });
            };
            $q->where(function ($scope) use ($assignmentId, $stallFilters, $stallScope, $allocationScope) {
                $scope->whereHas('detail.assignment', function ($assignment) use ($assignmentId, $stallFilters, $stallScope) {
                    if ($assignmentId) {
                        $assignment->whereKey($assignmentId);
                    }
                    if ($stallFilters) {
                        $assignment->whereHas('stall', $stallScope);
                    }
                })->orWhere(function ($legacy) use ($allocationScope) {
                    $legacy->whereNull('pd.payment_id')->whereHas('allocations', $allocationScope);
                });
            });
            $q->with(['allocations' => $allocationScope]);
            $allocated = PaymentAllocation::whereColumn('payment_id', 'payments.id')->selectRaw('SUM(amount)');
            $allocationScope($allocated);
            $q->selectRaw('COALESCE(CASE WHEN pd.payment_id IS NULL THEN ('.$allocated->toSql().') ELSE payments.amount END, 0)
                AS scoped_amount', $allocated->getBindings());
            $amountColumn = 'scoped_amount';
        }
        foreach (['tenant_id', 'recorded_by', 'receipt_reference'] as $key) {
            if (isset($filters[$key])) {
                $q->where('payments.'.$key, $filters[$key]);
            }
        }
        if (isset($filters['status'])) {
            $filters['status'] === 'reversed'
                ? $q->whereHas('reversal')
                : $q->where('payments.status', $filters['status'])->whereDoesntHave('reversal');
        }
        foreach (['from' => ['payment_date', '>='], 'to' => ['payment_date', '<='],
            'coverage_from' => ['pd.period_to', '>='], 'coverage_to' => ['pd.period_from', '<=']] as $key => [$column, $operator]) {
            if (isset($filters[$key])) {
                $q->where($column, $operator, $filters[$key]);
            }
        }
        if (isset($filters['payment_type'])) {
            $filters['payment_type'] === 'legacy'
                ? $q->whereNull('pd.payment_type')
                : $q->where('pd.payment_type', $filters['payment_type']);
        }
        $net = (clone $q)->where('payments.status', '!=', 'void')->whereDoesntHave('reversal')
            ->addSelect('pd.payment_type');
        $totals = DB::query()->fromSub($net->toBase(), 'filtered')
            ->selectRaw("COALESCE(payment_type, 'legacy') AS bucket, SUM(".
                ($amountColumn === 'scoped_amount' ? 'scoped_amount' : 'amount').') AS total')
            ->groupBy('payment_type')->pluck('total', 'bucket')->map(function ($total) {
                return bcadd((string) $total, '0', 2);
            });
        return view('payments.index', [
            'payments' => $q->latest('payments.payment_date')->orderByDesc('payments.id')->paginate(20)->withQueryString(),
            'totals' => $totals,
            'total' => $totals->reduce(function ($sum, $amount) {
                return bcadd($sum, $amount, 2);
            }, '0.00'),
            'types' => PaymentDetail::TYPES,
        ]);
    }

    public function create(Request $r)
    {
        $this->authorize('payments.record');
        $filters = $r->validate(array_fill_keys(['tenant_id', 'assignment_id', 'replacement', 'receipt'], 'nullable|integer|min:1'));
        $replacement = isset($filters['replacement'])
            ? Payment::with('reversal', 'detail')->findOrFail($filters['replacement']) : null;
        if ($replacement) {
            abort_unless($r->user()->can('view', $replacement) || $replacement->recorded_by == $r->user()->id, 403);
            abort_unless($replacement->reversal || $replacement->status === 'void', 422);
        }
        $receipt = isset($filters['receipt']) ? Payment::with('detail')->findOrFail($filters['receipt']) : null;
        if ($receipt && $receipt->receiptRootId() != $receipt->id) {
            $receipt = Payment::findOrFail($receipt->receiptRootId());
        }
        if ($receipt) {
            abort_unless($r->user()->can('view', $receipt) || $receipt->recorded_by == $r->user()->id, 403);
        }
        $tenantId = $filters['tenant_id'] ?? optional($replacement)->tenant_id ?? optional($receipt)->tenant_id;
        $assignmentId = $filters['assignment_id'] ?? ($replacement && $tenantId == $replacement->tenant_id
            ? optional($replacement->detail)->stall_assignment_id : null);
        $payableTenants = Tenant::withTrashed()->where(function ($query) use ($replacement) {
            $query->whereHas('assignments')
                ->orWhereIn('tenants.id', Ledger::bills()->whereRaw(Ledger::balanceSql().'>0')->select('rental_bills.tenant_id'))
                ->when($replacement, function ($query) use ($replacement) {
                    $query->orWhere('tenants.id', $replacement->tenant_id);
                });
        });
        $tenant = $tenantId ? (clone $payableTenants)->findOrFail($tenantId) : null;
        $assignments = $tenant ? $tenant->assignments()->with('stall.market', 'business')
            ->orderByDesc('start_date')->orderByDesc('id')->get() : collect();
        abort_if($assignmentId !== null && !$assignments->contains('id', $assignmentId), 404);
        $bills = $tenant ? Ledger::bills()->where('tenant_id', $tenant->id)
            ->whereRaw(Ledger::balanceSql().'>0')
            ->when($assignmentId, function ($query) use ($assignmentId) {
                $query->where('stall_assignment_id', $assignmentId);
            })->with('stall.market')->get() : collect();
        $receiptTotal = $receipt ? $receipt->receiptTotal() : null;
        $tenants = $payableTenants->orderBy('name')->get();
        $types = PaymentDetail::TYPES;
        return view('payments.create', compact('replacement', 'tenant', 'tenants', 'bills', 'assignments',
            'assignmentId', 'receipt', 'receiptTotal', 'types'));
    }

    public function store(PaymentRequest $r, PaymentService $s)
    {
        $payment = $s->createDraft($r->user(), $r->validated());
        $redirect = $r->validated()['save_another'] ?? null;
        $detail = $payment->detail;
        $response = $redirect && $detail
            ? redirect()->route('payments.create', [
                'tenant_id' => $payment->tenant_id,
                'assignment_id' => $detail->stall_assignment_id,
                'receipt' => $payment->receiptRootId(),
            ])
            : redirect()->route('payments.show', $payment);

        if ($detail) {
            $warnings = [];
            $assignment = $detail->assignment;
            if ($detail->period_from && ($detail->period_from < $assignment->start_date
                || ($assignment->end_date && $detail->period_to > $assignment->end_date))) {
                $warnings[] = __('payments.coverage_outside_assignment');
            }
            if ($payment->payment_date < $assignment->start_date) {
                $warnings[] = __('payments.paid_before_assignment');
            }
            if ($detail->payment_type !== 'security_deposit' && !$assignment->bills()
                ->where(function ($bill) use ($detail) {
                    $bill->where(function ($fixed) use ($detail) {
                        $fixed->where('coverage_start', '<=', $detail->period_to)
                            ->where('coverage_end', '>=', $detail->period_from);
                    })->orWhere(function ($monthly) use ($detail) {
                        $monthly->whereNull('coverage_start')->whereBetween('period', [
                            substr($detail->period_from, 0, 7), substr($detail->period_to, 0, 7),
                        ]);
                    });
                })->exists()) {
                $warnings[] = __('payments.no_matching_bill');
            }
            $sameReference = Payment::where('receipt_reference', $payment->receipt_reference)
                ->where('payments.id', '!=', $payment->receiptRootId())
                ->where('payments.id', '!=', $payment->id)
                ->whereDoesntHave('detail', function ($query) use ($payment) {
                    $query->where('receipt_root_id', $payment->receiptRootId());
                })->exists();
            if ($sameReference) {
                $warnings[] = 'A separate receipt uses this reference. Verify the Treasury receipt before posting.';
            }
            $peer = $payment->receiptPayments()->where('payments.id', '!=', $payment->id)
                ->where('status', '!=', 'void')->whereDoesntHave('reversal')
                ->where('amount', $payment->amount)
                ->whereHas('detail', function ($query) use ($detail) {
                    $query->where('stall_assignment_id', $detail->stall_assignment_id)
                        ->where('payment_type', $detail->payment_type)
                        ->where('period_from', $detail->period_from)->where('period_to', $detail->period_to);
                })->exists();
            if ($peer) {
                $warnings[] = 'This receipt contains a matching payment line. Verify that both entries are intended.';
            }
            if ($detail->payment_type !== 'security_deposit' && $detail->period_from && PaymentDetail::where('stall_assignment_id', $detail->stall_assignment_id)
                ->where('payment_id', '!=', $payment->id)->where('payment_type', '!=', 'security_deposit')
                ->where('period_from', '<=', $detail->period_to)->where('period_to', '>=', $detail->period_from)
                ->whereIn('payment_id', Payment::where('status', '!=', 'void')->whereDoesntHave('reversal')->select('id'))
                ->exists()) {
                $warnings[] = 'Rental coverage overlaps an existing record for this assignment. Partial payments may overlap.';
            }
            $response->with('payment_warnings', $warnings);
        }
        return $response->with('success', 'Payment recorded as draft. Review before posting.');
    }

    public function show(Payment $payment)
    {
        $this->authorize('view', $payment);
        $payment->load('tenant', 'officer', 'reversal', 'allocations.bill.stall', 'detail.assignment.stall', 'detail.assignment.business');
        return view('payments.show', [
            'payment' => $payment,
            'receiptTotal' => $payment->receiptTotal(),
        ]);
    }

    public function post(Request $r, Payment $payment, PaymentService $s)
    {
        $s->post($r->user(), $payment);
        return back()->with("success", "Payment posted; pending Treasury reconciliation.");
    }
    public function reverse(Request $r, Payment $payment, PaymentService $s)
    {
        $s->reverse($r->user(), $payment, $r->reason);
        return back()->with("success", "Reversal recorded. Original payment preserved.");
    }
    public function reconcile(Request $r, Payment $payment, PaymentService $s)
    {
        $s->reconcile($r->user(), $payment, $r->reason);
        return back()->with("success", "Treasury confirmation recorded.");
    }
    public function cancel(Request $r, Payment $payment, PaymentService $s)
    {
        $s->cancelDraft($r->user(), $payment, $r->reason);
        return back()->with(
            "success",
            "Draft voided and retained. Record a linked correction if needed.",
        );
    }
}
