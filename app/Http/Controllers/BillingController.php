<?php
namespace App\Http\Controllers;
use App\Http\Requests\{DirectBillingRequest, GenerateBillingRequest};
use App\Models\{RentalBill, RentalBillDetail, StallAssignment};
use App\Services\{BillingService, DirectBillingService, Ledger};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class BillingController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize("billing.view");
        $q = RentalBill::with('tenant', 'stall', 'detail');
        $filters = $r->validate([
            'tenant_id'=>'nullable|integer', 'assignment_id'=>'nullable|integer',
            'period'=>'nullable|date_format:Y-m', 'period_start'=>'nullable|date_format:Y-m-d',
            'particulars'=>'nullable|in:regular_rent,advance_rent,security_deposit',
        ]);
        $tenantId = $filters['tenant_id'] ?? null;
        if ($tenantId !== null) {
            $q->where('tenant_id', $tenantId);
        }
        if (isset($filters['assignment_id'])) {
            $q->where('stall_assignment_id', $filters['assignment_id']);
        }
        if (!empty($filters['period_start'])) {
            $q->where(function ($bills) use ($filters) {
                $bills->where('coverage_start', $filters['period_start'])->orWhere('period', $filters['period_start']);
            });
        } elseif (!empty($filters['period'])) {
            $q->where(function ($bills) use ($filters) {
                $month = $filters['period'];
                $last = \Carbon\CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
                $bills->whereBetween('coverage_start', [$month.'-01', $last])->orWhereBetween('period', [$month, $last]);
            });
        }
        if (isset($filters['particulars'])) {
            if ($filters['particulars'] === 'regular_rent') {
                $q->allocatableRent();
            } else {
                $q->whereHas('detail', fn ($detail) => $detail->where('particulars', $filters['particulars']));
            }
        }
        if ($r->filled("status")) {
            $q->where("status", $r->status);
        }
        return view('billing.index', [
            'bills' => $q->latest()->paginate(20)->withQueryString(),
            'tenantId' => $tenantId,
            'canCreate' => DirectBillingService::canCreate($r->user()),
            'showFixedFilter' => config('billing.fixed_day_enabled') || $r->filled('period_start')
                || RentalBill::whereNotNull('coverage_start')->exists(),
        ]);
    }
    public function create(Request $r)
    {
        abort_unless(DirectBillingService::canCreate($r->user()), 403);
        $filters = $r->validate(['tenant_id' => 'nullable|integer', 'assignment_id' => 'nullable|integer']);
        $assignments = StallAssignment::with('stall.market', 'tenant', 'business')
            ->when(isset($filters['tenant_id']), fn ($query) => $query->where('tenant_id', $filters['tenant_id']))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')->orderBy('id')->get();

        return response()->view('billing.direct-create', [
            'assignments' => $assignments, 'selectedAssignment' => $filters['assignment_id'] ?? null,
            'particulars' => RentalBillDetail::LABELS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $r, DirectBillingService $service)
    {
        return response()->json($service->preview($r->user(), $r->all()))->header('Cache-Control', 'private, no-store');
    }

    public function store(DirectBillingRequest $request, DirectBillingService $service)
    {
        $bill = $service->save($request->user(), $request->validated());
        return redirect()->route('billing.show', $bill)->with('success', 'Billing saved.');
    }

    public function legacyCreate(Request $r)
    {
        $this->authorize("billing.generate");
        $assignments = StallAssignment::with('stall', 'tenant', 'agreement.assessment')->where('status', 'active')->get();
        [$fixed, $monthly] = $assignments->partition(function (StallAssignment $assignment) {
            return optional(optional($assignment->agreement)->assessment)->isFixedDays();
        });
        $showFixed = config('billing.fixed_day_enabled') || $fixed->isNotEmpty();
        $mode = $showFixed && $r->query('billing_mode') === 'fixed_days' ? 'fixed_days' : 'monthly';

        return view("billing.create", [
            'assignments' => $mode === 'fixed_days' ? $fixed : $monthly,
            'mode' => $mode,
            'showFixed' => $showFixed,
        ]);
    }
    public function generate(GenerateBillingRequest $r, BillingService $s)
    {
        $d = $r->validated();
        $field = ($d['billing_mode'] ?? null) === 'fixed_days' ? 'period_start' : 'period';
        try {
            $count = DB::transaction(function () use ($r, $s, $d, $field) {
                $assignments = StallAssignment::whereIn('id', $d['assignment_ids'])->orderBy('tenant_id')->orderBy('id')->get();
                foreach ($assignments as $assignment) {
                    $s->generate($r->user(), $assignment, $d[$field], $d['due_date']);
                }
                return $assignments->count();
            });
        } catch (ValidationException $error) {
            $messages = $error->errors();
            if ($field === 'period_start' && isset($messages['period'])) {
                $messages['period_start'] = $messages['period'];
                unset($messages['period']);
                throw ValidationException::withMessages($messages);
            }
            throw $error;
        }
        return redirect()
            ->route('billing.index', [$field => $d[$field]])
            ->with("success", $count . " draft bill(s) ready for review. Nothing was posted.");
    }
    public function show(RentalBill $bill)
    {
        $actor = request()->user();
        if (!DirectBillingService::canCreate($actor) || (int) $bill->created_by !== (int) $actor->id || !$bill->detail) {
            $this->authorize('view', $bill);
        }
        return view("billing.show", [
            "bill" => $bill->load("tenant", "stall", "assessment", "detail", "items", "adjustments", "allocations.payment.reversal"),
        ]);
    }
    public function post(Request $r, RentalBill $bill, BillingService $s)
    {
        $s->post($r->user(), $bill);
        return back()->with("success", "Bill posted.");
    }
    public function adjust(Request $r, RentalBill $bill, BillingService $s)
    {
        $s->adjust(
            $r->user(),
            $bill,
            $r->only(["amount", "reason", "approval_reference", "idempotency_key"]),
        );
        return back()->with("success", "Adjustment appended to the bill.");
    }
    public function receivables(Request $r)
    {
        $this->authorize("billing.view");
        $q = Ledger::bills()
            ->with('tenant', 'stall', 'detail')
            ->whereRaw(Ledger::balanceSql() . ">0");
        $assignmentId = $r->validate(['assignment_id'=>'nullable|integer'])['assignment_id'] ?? null;
        if ($assignmentId !== null) {
            $q->where('stall_assignment_id', $assignmentId);
        }
        if ($r->filled("tenant_id")) {
            $q->where("tenant_id", $r->tenant_id);
        }
        if ($r->boolean("overdue")) {
            $q->where("due_date", "<", today()->toDateString());
        }
        return view("billing.receivables", [
            "bills" => $q->orderBy("due_date")->paginate(20)->withQueryString(),
            "total" => Ledger::sum($q, Ledger::balanceSql()),
        ]);
    }
}
