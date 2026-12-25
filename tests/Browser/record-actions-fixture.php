<?php
use App\Models\{Business, Market, MarketSection, Payment, RentalBill, Stall, StallAssignment, Tenant, User};
use Illuminate\Support\Str;
function paymentFixture(string $password)
{
    $user = User::create(['name'=>'Fictional Collection Officer','email'=>'payments@example.test',
        'password'=>password_hash($password, PASSWORD_BCRYPT),'active'=>true]);
    $user->assignRole('Super Administrator');
    $market = Market::create(['name'=>'Fictional Training Market','code'=>'TRAIN','status'=>'active']);
    $section = MarketSection::create(['market_id'=>$market->id,'name'=>'Training Hall','code'=>'HALL','status'=>'active']);
    $tenant = Tenant::create(['name'=>'Elena Training','reference'=>'TRAIN-PAY-01','status'=>'active']);
    $business = Business::create(['name'=>'Fictional Produce Shop','line_of_business'=>'Training produce',
        'tenant_id'=>$tenant->id,'status'=>'active']);
    foreach (['TRAIN-A01','TRAIN-A02'] as $code) {
        $stall = Stall::create(['market_id'=>$market->id,'market_section_id'=>$section->id,'code'=>$code,
            'classification'=>'Training','area'=>'10.00','status'=>'occupied']);
        $assignment = StallAssignment::create(['tenant_id'=>$tenant->id,'business_id'=>$business->id,'stall_id'=>$stall->id,
            'status'=>'active','start_date'=>'2026-12-21','active_stall_id'=>$stall->id,'authorized_by'=>$user->id]);
        if ($code === 'TRAIN-A01') {
            $bill = RentalBill::create(['reference'=>'B-TRAIN-01','tenant_id'=>$tenant->id,
                'stall_assignment_id'=>$assignment->id,'stall_id'=>$stall->id,'period'=>'2026-11-01',
                'due_date'=>'2026-11-30','amount'=>'8364.00','status'=>'posted','created_by'=>$user->id]);
            $old = Payment::create(['reference'=>'P-TRAIN-LEGACY','tenant_id'=>$tenant->id,'payment_date'=>'2026-11-20',
                'amount'=>'100.00','method'=>'cash','receipt_reference'=>'0007','active_receipt_reference'=>'0007',
                'idempotency_key'=>(string) Str::uuid(),'request_hash'=>str_repeat('a',64),
                'status'=>'posted','recorded_by'=>$user->id,'posted_by'=>$user->id,'posted_at'=>now()]);
            $old->allocations()->create(['rental_bill_id'=>$bill->id,'amount'=>'100.00']);
        }
    }
}
function recordActionsFixture(string $password): void
{
    paymentFixture($password);
    $parent = App\Models\BusinessCategory::create(['code' => 'TRAIN-PRODUCE', 'name' => 'Fictional Produce']);
    $rate = $parent->rentalRates()->create(['minimum_rate' => '10.00', 'maximum_rate' => '15.00']);
    $child = $parent->stallCategories()->create(['name' => 'Fictional Fresh Produce', 'description' => 'Training category for classified market stalls.']);
    $parent->stallCategories()->create(['name' => 'Fictional Leafy Produce']);
    App\Models\Business::firstOrFail()->update(['business_category_id' => $parent->id]);
    foreach (App\Models\Stall::all() as $stall) {
        $stall->update(['area' => '4.00', 'stall_category_id' => $child->id, 'location_type' => $stall->id === 2 ? 'inner' : 'outer']);
        $stall->replicate()->fill(['code' => $stall->id === 2 ? 'TRAIN-B02' : 'TRAIN-B01', 'status' => 'vacant'])->save();
    }
    $viewer = User::create([
        'name' => 'Fictional Read-only Viewer', 'email' => 'viewer@example.test',
        'password' => password_hash($password, PASSWORD_BCRYPT), 'active' => true,
    ]);
    $viewer->assignRole('LGU Management Viewer');
    $viewer->givePermissionTo('tenants.view');

    $trainer = User::firstOrFail();
    $assignment = StallAssignment::firstOrFail();
    $market = Market::firstOrFail();
    App\Models\RentalRate::create([
        'market_id' => $market->id, 'classification' => 'Fictional legacy rate',
        'amount' => '2500.00', 'effective_from' => '2020-01-01', 'approval_reference' => 'Fictional test',
    ]);
    $policy = App\Models\RentalPolicy::create([
        'market_id' => $market->id, 'daily_cusa' => '0.00', 'billing_day_rule' => 'calendar',
        'max_concurrent_assignments' => 1, 'advance_deposit_authorized' => false, 'status' => 'draft',
    ]);
    $assessment = App\Models\RentalAssessment::create(array_fill_keys([
        'floor_area', 'minimum_rate', 'maximum_rate', 'rental_rate_sqm', 'daily_cusa', 'daily_rental',
        'monthly_rental', 'monthly_cusa', 'total_monthly_rental_cusa', 'advance_rental',
        'security_deposit', 'total_initial_payment',
    ], '40.00') + [
        'stall_assignment_id' => $assignment->id, 'business_id' => $assignment->business_id,
        'business_category_id' => $parent->id, 'business_category_rental_rate_id' => $rate->id,
        'rental_policy_id' => $policy->id, 'market_id' => $market->id, 'created_by' => $trainer->id,
        'period' => '2026-12', 'purpose' => 'initial', 'effective_from' => '2026-12-21',
        'market_name' => $market->name, 'stall_code' => $assignment->stall->code,
        'business_category_name' => $parent->name, 'location_type' => 'outer', 'billing_days' => 31,
        'basis' => [], 'snapshot' => [],
    ]);
    App\Models\RentalOverride::create([
        'stall_assignment_id' => $assignment->id, 'initial_assessment_id' => $assessment->id,
        'revision' => 1, 'submission_key' => (string) Str::uuid(), 'request_hash' => str_repeat('c', 64),
        'override_type' => 'daily_amount', 'automatic_rate_per_sqm' => '40.00', 'automatic_daily_rental' => '40.00',
        'proposed_daily_rental' => '45.00', 'override_daily_amount' => '45.00', 'rental_difference' => '5.00',
        'reason' => 'Fictional draft', 'effective_from' => '2027-01-01', 'status' => 'draft',
        'requested_by' => $trainer->id, 'updated_by' => $trainer->id,
    ]);
    $template = App\Models\ContractTemplate::create([
        'name' => 'Fictional Lease Template', 'version' => 'TEST-ACTIONS', 'path' => 'fixtures/template.docx',
        'source_checksum' => str_repeat('a', 64), 'checksum' => str_repeat('a', 64), 'created_by' => $trainer->id,
    ]);
    App\Models\LeaseContract::create(array_fill_keys([
        'floor_area', 'rental_rate_sqm', 'daily_cusa', 'daily_rental', 'monthly_rental', 'monthly_cusa',
        'total_monthly_rental_cusa', 'advance_rental', 'security_deposit', 'total_initial_payment',
    ], '40.00') + [
        'tenant_id' => $assignment->tenant_id, 'stall_assignment_id' => $assignment->id,
        'contract_template_id' => $template->id, 'control_number' => 'LEASE-TRAIN-01',
        'submission_key' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64),
        'start_date' => '2026-12-21', 'end_date' => '2027-12-20', 'execution_date' => '2026-12-21',
        'billing_days' => 31, 'permitted_goods' => 'Training goods', 'created_by' => $trainer->id,
        'status' => 'issued', 'pdf_path' => 'fixtures/lease.pdf', 'docx_path' => 'fixtures/lease.docx',
    ]);
    for ($index = 1; $index <= 25; $index++) {
        Stall::firstOrFail()->replicate()
            ->fill(['code' => sprintf('TRAIN-P%02d', $index), 'status' => 'vacant'])->save();
    }
    // Reproduce legacy imported data in the already-guarded disposable SQLite fixture.
    $connection = Illuminate\Support\Facades\DB::connection();
    $connection->statement('PRAGMA foreign_keys = OFF');
    try {
        Business::create(['name' => 'Fictional unlinked business', 'tenant_id' => 99999, 'status' => 'active']);
    } finally {
        $connection->statement('PRAGMA foreign_keys = ON');
    }
}

function verifyRecordActionReconciliation(): void
{
    $connection = Illuminate\Support\Facades\DB::connection();
    $business = Business::where('name', 'Fictional unlinked business')->firstOrFail();
    $audit = App\Models\AuditLog::where('action', 'businesses.reconciled')->sole();
    if ((int) $business->tenant_id !== 1 || (int) $audit->entity_id !== (int) $business->id ||
        (int) $audit->actor_id !== 1 || $audit->reason !== 'Verified fictional orphan for action QA.' ||
        ($audit->new_values['changed_fields'] ?? []) !== ['tenant_id'] ||
        !empty($connection->select('PRAGMA foreign_key_check'))) {
        throw new RuntimeException('The legacy ownership, audit entry, or foreign keys did not verify.');
    }
    echo "Verified fictional legacy ownership, one reconciliation audit, and a clean foreign-key check.\n";
}
