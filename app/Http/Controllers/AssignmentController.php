<?php
namespace App\Http\Controllers;
use App\Models\{StallAssignment, Stall, Business};
use App\Services\{AssignmentService, RentalCalculationService};
use App\Http\Requests\AssignmentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
class AssignmentController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize("assignments.view");
        $q = StallAssignment::with("stall", "tenant", "business", "agreement.assessment");
        if ($r->filled("tenant_id")) {
            $q->where("tenant_id", $r->tenant_id);
        }
        if ($r->filled("stall_id")) {
            $q->where("stall_id", $r->stall_id);
        }
        return view("assignments.index", [
            "assignments" => $q->latest()->paginate(20)->withQueryString(),
        ]);
    }
    public function create(Request $request)
    {
        $this->authorize("assignments.manage");
        return view("assignments.form", [
            "stalls" => Stall::whereIn("status", ["vacant", "reserved"])
                ->inActiveSection()
                ->whereIn('location_type', ['inner', 'outer'])->where('area', '>', 0)
                ->whereHas('market', function ($query) { $query->where('status', 'active'); })
                ->with("market")
                ->orderBy("code")
                ->get(),
            "businesses" => $this->businesses()->with("tenant")
                ->when($request->filled('tenant_id'), function ($query) use ($request) {
                    $query->where('tenant_id', filter_var($request->query('tenant_id'), FILTER_VALIDATE_INT) ?: 0);
                })->get(),
        ]);
    }
    public function store(AssignmentRequest $r, AssignmentService $s)
    {
        $assignment = $s->assign($r->user(), $r->validated());
        $response = redirect()
            ->route("assignments.index")
            ->with("success", "Stall assigned successfully.");
        $assessment = $assignment->agreement->assessment;
        $warnings = [];
        if (!$assignment->tenant->phone || !$assignment->business->permit_reference || !$assignment->end_date) {
            $warnings[] = 'Some optional tenant, permit or term details are incomplete and can be added later.';
        }
        if ($assessment->isFixedDays() && !config('billing.fixed_day_enabled')) {
            $warnings[] = 'No single effective monthly policy was available. Base rent uses the configured '.$assessment->billing_days.'-day interval.';
        }
        if ($warnings) {
            $response->with('assignment_warning', implode(' ', $warnings));
        }
        if (!$assessment->isFixedDays() && $r->user()->can('rentals.override.request')
            && $r->user()->can('tenants.view') && $r->user()->can('billing.view')) {
            $response->with('assignment_rental_tenant_id', $assignment->tenant_id);
        }
        return $response;
    }
    public function preview(AssignmentRequest $request, AssignmentService $service, RentalCalculationService $calculator)
    {
        $data = $request->validated();
        $business = $service->assignmentBusiness($data);
        $stall = Stall::findOrFail($data['stall_id']);
        $amounts = $calculator->resolveAssignment($business, $stall, $data['start_date'] ?? today()->toDateString(), $data);
        return response()->json(Arr::only($amounts, [
            'business_category_name', 'location_type', 'floor_area', 'rental_rate_sqm', 'daily_rental',
            'monthly_rental', 'billing_days', 'billing_cycle',
        ]))->header('Cache-Control', 'private, no-store');
    }
    public function end(Request $r, StallAssignment $assignment, AssignmentService $s)
    {
        $s->end($r->user(), $assignment, $r->end_date, $r->reason);
        return back()->with("success", "Assignment ended. History retained.");
    }
    public function transferForm(StallAssignment $assignment)
    {
        $this->authorize("assignments.manage");
        abort_unless($assignment->tenant->isActiveAccount(), 422, 'Reactivate the tenant before creating a new term or transferring a stall.');
        $assessment = optional($assignment->agreement)->assessment;
        return view("assignments.transfer", [
            "assignment" => $assignment,
            "originalInterval" => optional($assessment)->isFixedDays() ? $assessment->billing_days : null,
            "stalls" => Stall::where(function ($query) use ($assignment) {
                $query->whereIn("status", ["vacant", "reserved"])
                    ->orWhere("id", $assignment->stall_id);
            })
                ->inActiveSection()
                ->whereNotNull("location_type")
                ->with("market")
                ->orderBy("code")
                ->get(),
            "businesses" => $this->businesses()->where("tenant_id", $assignment->tenant_id)->get(),
        ]);
    }
    public function transfer(AssignmentRequest $r, StallAssignment $assignment, AssignmentService $s)
    {
        $s->transfer(
            $r->user(),
            $assignment,
            $r->validated(),
        );
        return redirect()
            ->route("assignments.index")
            ->with("success", "Transfer / renewal saved with separate assignment history.");
    }

    private function businesses()
    {
        return Business::with(['businessCategory.rentalRates' => function ($query) { $query->orderBy('id'); }])->where("status", "active")
            ->whereHas("tenant", function ($query) {
                $query->where("status", "active");
            })->whereHas("businessCategory", function ($query) {
                $query->where("is_active", true);
            })->orderBy("name");
    }
}
