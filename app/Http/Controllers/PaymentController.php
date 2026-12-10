<?php
namespace App\Http\Controllers;
use App\Models\{Payment, Tenant};
use App\Services\{PaymentService, Ledger};
use App\Http\Requests\PaymentRequest;
use Illuminate\Http\Request;
class PaymentController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize("payments.view");
        $q = Payment::with("tenant", "officer", "reversal", "allocations.bill.stall");
        $assignmentId = $r->validate(['assignment_id'=>'nullable|integer'])['assignment_id'] ?? null;
        $stallColumns = ['market_id'=>'market_id', 'section_id'=>'market_section_id', 'stall_id'=>'id'];
        $stallFilters = $r->validate(array_fill_keys(array_keys($stallColumns), 'nullable|integer'));
        $stallFilters = array_filter($stallFilters, function ($value) { return $value !== null; });
        if ($assignmentId !== null || $stallFilters) {
            $scope = function ($query) use ($assignmentId, $stallFilters, $stallColumns) {
                $query->whereHas('bill', function ($bill) use ($assignmentId, $stallFilters, $stallColumns) {
                    if ($assignmentId !== null) {
                        $bill->where('stall_assignment_id', $assignmentId);
                    }
                    if ($stallFilters) {
                        $bill->whereHas('stall', function ($stall) use ($stallFilters, $stallColumns) {
                            foreach ($stallFilters as $key => $value) {
                                $stall->where($stallColumns[$key], $value);
                            }
                        });
                    }
                });
            };
            $q->whereHas('allocations', $scope);
            if ($assignmentId !== null) {
                $q->with(['allocations' => $scope]);
            }
        }
        foreach (["tenant_id", "status", "recorded_by"] as $key) {
            if ($r->filled($key)) {
                $q->where($key, $r->$key);
            }
        }
        if ($r->filled("from")) {
            $q->where("payment_date", ">=", $r->from);
        }
        if ($r->filled("to")) {
            $q->where("payment_date", "<=", $r->to);
        }
        return view("payments.index", [
            "payments" => $q->latest()->paginate(20)->withQueryString(),
        ]);
    }
    public function create(Request $r)
    {
        $this->authorize("payments.record");
        $replacement = $r->replacement
            ? Payment::with("reversal")->findOrFail($r->replacement)
            : null;
        if ($replacement) {
            abort_unless($replacement->reversal || $replacement->status === "void", 422);
        }
        $filters = $r->validate(['tenant_id'=>'nullable|integer','assignment_id'=>'nullable|integer']);
        $tenantId = $filters['tenant_id'] ?? ($replacement ? $replacement->tenant_id : null);
        $assignmentId = $filters['assignment_id'] ?? null;
        $payableTenants = Tenant::withTrashed()->where(function ($query) use ($replacement) {
            $query->where('status', 'active')
                ->orWhereIn('tenants.id', Ledger::bills()->whereRaw(Ledger::balanceSql().'>0')->select('rental_bills.tenant_id'))
                ->when($replacement, function ($query) use ($replacement) {
                    $query->orWhere('tenants.id', $replacement->tenant_id);
                });
        });
        $tenant = $tenantId ? (clone $payableTenants)->findOrFail($tenantId) : null;
        $assignments = $tenant ? $tenant->assignments()->with('stall.market')->orderByDesc('start_date')
            ->orderByDesc('id')->get() : collect();
        abort_if($assignmentId !== null && !$assignments->contains('id', $assignmentId), 404);
        $bills = $tenant
            ? Ledger::bills()
                ->where("tenant_id", $tenant->id)
                ->whereRaw(Ledger::balanceSql() . ">0")
                ->when($assignmentId !== null, function ($query) use ($assignmentId) {
                    $query->where('stall_assignment_id', $assignmentId);
                })
                ->with("stall.market")
                ->get()
            : collect();
        return view("payments.create", [
            "replacement" => $replacement,
            "tenant" => $tenant,
            "tenants" => $payableTenants->orderBy("name")->get(),
            "bills" => $bills,
            "assignments" => $assignments,
            "assignmentId" => $assignmentId,
        ]);
    }
    public function store(PaymentRequest $r, PaymentService $s)
    {
        $p = $s->createDraft($r->user(), $r->validated());
        return redirect()
            ->route("payments.show", $p)
            ->with("success", "Payment recorded as draft. Review before posting.");
    }
    public function show(Payment $payment)
    {
        $this->authorize("view", $payment);
        return view("payments.show", [
            "payment" => $payment->load("tenant", "officer", "reversal", "allocations.bill.stall"),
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
