<?php
namespace App\Services;

use App\Models\{AssignmentBasisCorrection, Business, LeaseContract, Market, RentalAssessment, RentalBill, RentalOverride, Stall, StallAssignment, Tenant, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class InitialAssignmentCorrectionService
{
    private const FIELDS = ['name'=>'Business name','line_of_business'=>'Line of business',
        'permitted_goods'=>'Permitted goods or services','permit_reference'=>'Permit reference',
        'registration_reference'=>'Registration reference'];

    public static function normalize($value): string
    {
        return preg_replace('/\s+/u', ' ', trim((string) $value)) ?? trim((string) $value);
    }

    public static function changes(RentalAssessment $assessment, Business $business): array
    {
        $saved = $assessment->snapshot;
        $old = is_array($saved) && isset($saved['business']) && is_array($saved['business']) ? $saved['business'] : [];
        $changes = [];
        foreach (self::FIELDS as $field => $label) {
            $before = self::normalize($old[$field] ?? null);
            $after = self::normalize($business->$field);
            if ($before !== $after) {
                $changes[$field] = ['label'=>$label,'original'=>$before,'current'=>$after];
            }
        }
        $stallBased = isset($assessment->basis['stall_category_id']);
        $previousCategory = $stallBased ? ($old['business_category_id'] ?? null) : $assessment->business_category_id;
        if ((int) $previousCategory !== (int) $business->business_category_id) {
            $changes['business_category_id'] = ['label'=>'Business category',
                'original'=>$stallBased ? ($old['business_category_name'] ?? '(none)') : $assessment->business_category_name,
                'current'=>$business->businessCategory ? $business->businessCategory->name : '(none)'];
        }
        return $changes;
    }

    public static function blockingState(int $assignmentId): string
    {
        if (LeaseContract::where('stall_assignment_id',$assignmentId)->where(function ($query) {
            $query->where('status','!=','void')->orWhereNotNull('approved_at')
                ->orWhereNotNull('issued_at')->orWhereNotNull('signed_at');
        })->exists()) {
            return 'contract';
        }
        if (RentalBill::where('stall_assignment_id',$assignmentId)->exists()
            || RentalAssessment::where('stall_assignment_id',$assignmentId)->where('purpose','billing')->exists()
            || RentalOverride::where('stall_assignment_id',$assignmentId)->exists()) {
            return 'financial';
        }
        return 'initial';
    }

    public static function message(array $changes, string $state): string
    {
        $details = [];
        foreach ($changes as $change) {
            $details[] = $change['label'].': “'.($change['original'] === '' ? '(blank)' : $change['original'])
                .'” → “'.($change['current'] === '' ? '(blank)' : $change['current']).'”';
        }
        $action = $state === 'contract'
            ? 'A draft or approved contract exists for this assignment. Preserve its frozen basis; void an unapproved draft before review, or use the authorized renewal process. Any amendment requires separate legal approval.'
            : ($state === 'financial'
                ? 'Billing or rental override history exists. Preserve its frozen basis and use an authorized financial correction or renewal.'
                : 'No active contract or billing obligation exists. An assignment manager must use Review and Update Assignment Details before the first lease draft.');
        return implode('; ', $details).'. '.$action;
    }

    public static function materialChanges(array $changes): array
    {
        return array_intersect_key($changes, array_flip([
            'name','line_of_business','permitted_goods','business_category_id',
        ]));
    }

    public function preview(User $actor, StallAssignment $assignment): array
    {
        $this->authorize($actor);
        return $this->inspect(StallAssignment::findOrFail($assignment->id));
    }

    public function apply(User $actor, StallAssignment $assignment, array $input): RentalAssessment
    {
        $this->authorize($actor);
        $data = Validator::make($input, [
            'fingerprint'=>'required|string|size:64', 'confirmed'=>'accepted',
            'reason'=>'required|string|min:10|max:1000',
        ])->validate();
        return DB::transaction(function () use ($actor, $assignment, $data) {
            Tenant::whereKey($assignment->tenant_id)->lockForUpdate()->firstOrFail();
            $current = StallAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            $review = $this->inspect($current, true);
            $this->check(hash_equals($review['fingerprint'],$data['fingerprint']),
                'The reviewed business or rental terms changed. Reload the comparison before confirming.');
            $prior = $review['assessment'];
            $replacement = app(RentalCalculationService::class)->reviseInitial(
                $actor, $current, $prior, $review['resolved'], $review['business_snapshot']);
            $agreement = $review['agreement'];
            $updated = DB::table('rental_agreements')->where('id',$agreement->id)
                ->where('rental_assessment_id',$prior->id)->update([
                    'rental_assessment_id'=>$replacement->id,
                    'monthly_amount'=>$replacement->total_monthly_rental_cusa,
                    'updated_at'=>now(),
                ]);
            $this->check($updated === 1, 'The agreement changed during correction. Reload and review it again.');
            AssignmentBasisCorrection::create([
                'stall_assignment_id'=>$current->id,'old_assessment_id'=>$prior->id,
                'new_assessment_id'=>$replacement->id,'actor_id'=>$actor->id,
                'reason'=>$data['reason'],
                'old_values'=>['business'=>$prior->snapshot['business'] ?? [],
                    'category_id'=>$prior->business_category_id,'amount'=>$prior->total_monthly_rental_cusa],
                'new_values'=>['business'=>$review['business_snapshot'],
                    'category_id'=>$replacement->business_category_id,'amount'=>$replacement->total_monthly_rental_cusa],
            ]);
            Audit::record($actor,'assignment.initial_basis_corrected',$current,
                ['rental_assessment_id'=>$prior->id,'monthly_amount'=>$prior->total_monthly_rental_cusa],
                ['rental_assessment_id'=>$replacement->id,'monthly_amount'=>$replacement->total_monthly_rental_cusa,
                    'business_category_id'=>$replacement->business_category_id],$data['reason']);
            return $replacement;
        }, 3);
    }

    private function inspect(StallAssignment $assignment, bool $locked = false): array
    {
        $this->check($assignment->status === 'active' && $assignment->tenant->status === 'active',
            'Choose an active assignment and tenant for initial correction.');
        $agreement = $assignment->agreement()->when($locked, function ($query) { $query->lockForUpdate(); })->first();
        $prior = optional($agreement)->assessment;
        $this->check($prior && $prior->purpose === 'initial' && !$prior->isFixedDays(),
            'This correction requires a monthly assignment with an approved initial assessment. Review legacy or fixed-day terms separately.');
        $this->check((int) $prior->stall_assignment_id === (int) $assignment->id,
            'The recorded assessment belongs to another assignment.');
        $business = $assignment->business()->when($locked, function ($query) { $query->lockForUpdate(); })->first();
        $this->check($business && $business->status === 'active' && (int)$business->tenant_id === (int)$assignment->tenant_id,
            'Choose an active business owned by this assignment’s tenant.');
        $changes = self::changes($prior, $business);
        $this->check((bool) $changes, 'The assignment already matches the current business details; no correction is needed.');
        $this->check((bool) self::materialChanges($changes),
            'Only administrative references changed. They do not require an assignment reassessment; the saved rental basis remains unchanged.');
        $goods = self::normalize($business->permitted_goods);
        $this->check($goods !== '' && mb_strlen($goods) <= 180,
            'Complete verified permitted goods or services (1–180 characters) in the business record before reviewing the first lease basis.');
        $contracts = LeaseContract::where('stall_assignment_id',$assignment->id);
        $this->check(!$contracts->where(function ($query) {
            $query->where('status','!=','void')->orWhereNotNull('approved_at')
                ->orWhereNotNull('issued_at')->orWhereNotNull('signed_at');
        })->exists(), 'A draft, approved or executed contract exists. Preserve its assessment; void an unapproved draft before review, or use authorized renewal. An amendment requires separate legal approval.');
        $this->check(!RentalBill::where('stall_assignment_id',$assignment->id)->exists()
            && !RentalAssessment::where('stall_assignment_id',$assignment->id)->where('purpose','billing')->exists()
            && !RentalOverride::where('stall_assignment_id',$assignment->id)->exists(),
            'Billing or rental override history exists for this assignment. Use an authorized correction or renewal; no assessment will be changed.');
        $marketId = (int) $assignment->stall()->value('market_id');
        if ($locked) {
            Market::whereKey($marketId)->lockForUpdate()->firstOrFail();
        }
        $stallQuery = Stall::whereKey($assignment->stall_id);
        $stall = ($locked ? $stallQuery->lockForUpdate() : $stallQuery)->firstOrFail();
        $this->check((int) $stall->market_id === $marketId,
            'The stall market changed. Reload the comparison before confirming.');
        $business->setRelation('tenant',$assignment->tenant);
        $calculator = app(RentalCalculationService::class);
        $resolved = isset($prior->basis['stall_category_id']) ? $calculator->frozenBasis($prior) : $calculator->resolve(
            $business, $stall, $assignment->start_date, $prior->period, [], false);
        $snapshot = $business->only(array_keys(self::FIELDS)) + ['business_category_id' => $business->business_category_id,
            'business_category_name' => optional($business->businessCategory)->name];
        $fingerprint = hash('sha256', json_encode([$assignment->id,$prior->id,$business->id,
            $snapshot,$business->business_category_id,$resolved,
            $stall->only(['id', 'area', 'location_type', 'stall_category_id', 'market_section_id'])]));
        return ['assignment'=>$assignment,'agreement'=>$agreement,'assessment'=>$prior,
            'changes'=>$changes,'resolved'=>$resolved,'business_snapshot'=>$snapshot,
            'fingerprint'=>$fingerprint];
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->active && $actor->can('assignments.manage'),403);
    }

    private function check($condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['assignment'=>$message]);
        }
    }
}
