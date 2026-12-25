<?php
namespace App\Services;
use App\Models\{User, Stall, Tenant, Business, Market, StallAssignment, RentalAgreement};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class AssignmentService
{
    public function assignMany(User $actor, array $stallIds, array $data)
    {
        $this->authorize($actor);
        sort($stallIds, SORT_NUMERIC);
        if (count($stallIds) > 1 && trim($data['agreement_reference'] ?? '') !== '') {
            throw ValidationException::withMessages([
                'agreement_reference' => 'Leave the reference blank to generate a separate reference for each stall.',
            ]);
        }

        return DB::transaction(function () use ($actor, $stallIds, $data) {
            $tenantId = $data['tenant_id'] ?? Business::whereKey($data['business_id'])->value('tenant_id');
            $tenant = Tenant::withTrashed()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $this->check($tenant->isActiveAccount(), 'Choose an active tenant for a new assignment.');
            Stall::whereIn('id', $stallIds)->orderBy('id')->lockForUpdate()->get();
            $assignments = collect();
            foreach ($stallIds as $stallId) {
                try {
                    $assignments->push($this->assign($actor, ['stall_id' => $stallId] + $data));
                } catch (ValidationException $error) {
                    if (!isset($error->errors()['assignment'])) {
                        throw $error;
                    }
                    $code = Stall::whereKey($stallId)->value('code');
                    throw ValidationException::withMessages([
                        'assignment' => $code.': '.$error->errors()['assignment'][0],
                    ]);
                }
            }
            return $assignments;
        }, 3);
    }

    public function assign(User $actor, array $data)
    {
        $this->authorize($actor);
        if (isset($data['agreement_reference']) && is_string($data['agreement_reference'])
            && trim($data['agreement_reference']) === '') {
            $data['agreement_reference'] = null;
        }
        $rules = [
            "stall_id" => "required|integer|exists:stalls,id",
            "tenant_id" => "nullable|required_without:business_id|integer|exists:tenants,id",
            "business_id" => "nullable|integer|exists:businesses,id",
            "category_rate_id" => "nullable|integer",
            "rental_rate_id" => "prohibited",
            "start_date" => "required|date_format:Y-m-d|before_or_equal:today",
            "end_date" => "nullable|date_format:Y-m-d|after_or_equal:start_date",
            "agreement_reference" => "nullable|string|max:120|unique:rental_agreements,reference",
            "remarks" => "nullable|string|max:2000",
            "concurrent_authorization_reference" => "nullable|string|max:120",
            "concurrent_authorization_reason" => "nullable|string|max:1000",
            "helpers" => "nullable|array|max:2",
        ];
        if (config('billing.fixed_day_enabled', false)) {
            $rules += ['billing_interval_days'=>'nullable|integer|between:1,366',
                'daily_cusa'=>['nullable','regex:/\A[0-9]{1,12}(\.[0-9]{1,2})?\z/']];
        }
        $data['start_date'] = $data['start_date'] ?? today()->toDateString();
        $d = Validator::make($data, $rules)->validate();
        return DB::transaction(function () use ($actor, $d) {
            $tenantId = $d['tenant_id'] ?? Business::whereKey($d['business_id'])->value('tenant_id');
            $tenant = Tenant::withTrashed()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $this->check($tenant->isActiveAccount(), 'Choose an active tenant for a new assignment.');
            $stall = Stall::whereKey($d["stall_id"])->lockForUpdate()->firstOrFail();
            $this->check(in_array($stall->status, ['vacant', 'reserved'], true) && !$stall->assignments()
                ->where('active_stall_id', $stall->id)->lockForUpdate()->exists(),
                'This stall is unavailable or already has an active assignment.');
            $market = Market::whereKey($stall->market_id)->lockForUpdate()->firstOrFail();
            $section = $stall->section()->where('market_id', $market->id)->lockForUpdate()->first();
            $this->check($market->status === 'active' && $section && $section->status === 'active',
                'Market and section must be active.');
            $business = $this->assignmentBusiness($d, $tenant);
            $end = $d["end_date"] ?? "9999-12-31";
            $conflict = $this->overlapping($stall->assignments(), $d["start_date"], $end)->lockForUpdate()->exists();
            $this->check(!$conflict, "Assignment dates overlap an existing occupancy.");
            $assignment = StallAssignment::create([
                "stall_id" => $stall->id,
                "tenant_id" => $tenant->id,
                "business_id" => $business->id,
                "active_stall_id" => $stall->id,
                "start_date" => $d["start_date"],
                "end_date" => $d["end_date"] ?? null,
                "status" => "active",
                "remarks" => $d["remarks"] ?? null,
                "authorized_by" => $actor->id,
                "concurrent_authorization_reference" => $d["concurrent_authorization_reference"] ?? null,
                "concurrent_authorization_reason" => $d["concurrent_authorization_reason"] ?? null,
            ]);
            if (!empty($d["helpers"])) {
                app(TenantDataService::class)->saveHelpers($actor, $assignment, $d["helpers"]);
            }
            $assessment = app(RentalCalculationService::class)
                ->assess($actor, $assignment, $assignment->start_date, 'initial', $d);
            RentalAgreement::create([
                "stall_assignment_id" => $assignment->id,
                "rental_assessment_id" => $assessment->id,
                "reference" => $d["agreement_reference"] ?? 'RA-'.Str::uuid(),
                "monthly_amount" => $assessment->total_monthly_rental_cusa,
                "start_date" => $d["start_date"],
                "end_date" => $d["end_date"] ?? null,
            ]);
            $stall->update(["status" => "occupied", "updated_by" => $actor->id]);
            Audit::record(
                $actor,
                "assignment.created",
                $assignment,
                [],
                $assignment->getAttributes(),
            );
            return $assignment;
        }, 3);
    }

    private function overlapping($query, $start, $end)
    {
        return $query->where("start_date", "<=", $end)->where(function ($query) use ($start) {
            $query->whereNull("end_date")->orWhere("end_date", ">=", $start);
        });
    }

    public function assignmentBusiness(array $data, ?Tenant $tenant = null): Business
    {
        $query = Business::where('status', 'active');
        $tenantId = $tenant ? $tenant->id : ($data['tenant_id'] ?? null);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }
        if (isset($data['business_id'])) {
            $query->whereKey($data['business_id']);
        }
        if ($tenant) {
            $query->lockForUpdate();
        }
        $businesses = $query->limit(2)->get();
        if ($businesses->count() !== 1) {
            throw ValidationException::withMessages(['business_id'=>$businesses->isEmpty()
                ? 'Select an active business belonging to the tenant.'
                : 'This tenant has multiple active businesses. Choose the business for this stall.']);
        }
        $business = $businesses->first();
        if ($tenant) {
            $business->setRelation('tenant', $tenant);
        }
        return $business;
    }
    public function end(User $actor, StallAssignment $assignment, $date, $reason)
    {
        $this->authorize($actor);
        Validator::make(
            ["end_date" => $date, "reason" => $reason],
            [
                "end_date" => "required|date_format:Y-m-d|before_or_equal:today",
                "reason" => "required|string|min:5|max:1000",
            ],
        )->validate();
        return DB::transaction(function () use ($actor, $assignment, $date, $reason) {
            Tenant::withTrashed()->whereKey($assignment->tenant_id)->lockForUpdate()->firstOrFail();
            $stall = Stall::whereKey($assignment->stall_id)->lockForUpdate()->firstOrFail();
            $a = StallAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            $this->check(
                $a->status === "active" &&
                    $date >= $a->start_date &&
                    (!$a->end_date || $date <= $a->end_date),
                "Assignment is ended or end date is outside its term.",
            );
            $fixed = optional(optional($a->agreement)->assessment)->isFixedDays();
            $this->check(!$a->bills()->where('coverage_end', '>', $date)->exists()
                && ($fixed || !$a->bills()->whereNull('coverage_start')->doesntHave('detail')
                    ->where('period', '>', substr($date, 0, 7))->exists()),
                "Later bills exist. Resolve billing before ending this assignment.");
            if (!$fixed && $date < \Carbon\Carbon::parse($date)->endOfMonth()->toDateString()) {
                $this->check(
                    !$a->bills()->where("period", substr($date, 0, 7))->exists(),
                    "A bill covers the full month. End at the month boundary; partial-month corrections require approved policy.",
                );
            }
            $old = $a->getAttributes();
            $a->update(["end_date" => $date, "status" => "ended", "active_stall_id" => null]);
            optional($a->agreement)->update(["end_date" => $date]);
            $stall->update(["status" => "vacant", "updated_by" => $actor->id]);
            Audit::record($actor, "assignment.ended", $a, $old, $a->getAttributes(), $reason);
            return $a;
        }, 3);
    }
    public function transfer(User $actor, StallAssignment $assignment, array $data)
    {
        $this->authorize($actor);
        Validator::make($data, [
            "stall_id" => "required|integer|exists:stalls,id",
            "business_id" => "required|integer|exists:businesses,id",
            "rental_rate_id" => "prohibited",
            "start_date" => "required|date_format:Y-m-d|before_or_equal:today",
            "reason" => "required|string|min:5|max:1000",
        ])->validate();
        $initial = optional($assignment->agreement)->assessment;
        if ($initial && $initial->isFixedDays()) {
            $days = (int) $initial->basis['fixed_billing_days'];
            $offset = \Carbon\Carbon::parse($assignment->start_date)->diffInDays(\Carbon\Carbon::parse($data['start_date']), false);
            $this->check($days > 0 && $offset > 0 && $offset % $days === 0,
                'Renew or transfer on a fixed-day interval boundary.');
        } else {
            $this->check(substr($data["start_date"], 8) === "01",
                "Transfers start on a month boundary until proration policy is approved.");
        }
        $this->check(
            $data["start_date"] > $assignment->start_date,
            "Transfer must follow the original start date.",
        );
        return DB::transaction(function () use ($actor, $assignment, $data) {
            $tenant = Tenant::withTrashed()->whereKey($assignment->tenant_id)->lockForUpdate()->firstOrFail();
            $this->check($tenant->isActiveAccount(), 'Reactivate the tenant before creating a new term or transferring a stall.');
            Stall::whereIn("id", [$assignment->stall_id, $data["stall_id"]])
                ->orderBy("id")
                ->lockForUpdate()
                ->get();
            $this->end(
                $actor,
                $assignment,
                \Carbon\Carbon::parse($data["start_date"])->subDay()->toDateString(),
                $data["reason"],
            );
            $data["tenant_id"] = $assignment->tenant_id;
            $new = $this->assign($actor, $data);
            if (!$new->agreement->assessment->isFixedDays()) {
                $this->check(substr($data['start_date'], 8) === '01',
                    'The new monthly agreement must also start on the first day of a month.');
            }
            Audit::record(
                $actor,
                "assignment.transferred",
                $new,
                [],
                ["previous_assignment_id" => $assignment->id],
                $data["reason"],
            );
            return $new;
        }, 3);
    }
    private function authorize($actor)
    {
        if (!$actor->active || !$actor->can("assignments.manage")) {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        }
    }
    private function check($condition, $message)
    {
        if (!$condition) {
            throw ValidationException::withMessages(["assignment" => $message]);
        }
    }
}
