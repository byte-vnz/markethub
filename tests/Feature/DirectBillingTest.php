<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, Market, MarketSection, Payment, RentalBill, RentalBillDetail, Stall, StallAssignment, StallCategory, Tenant, User};
use App\Services\{AssignmentService, BillingService, Ledger, PaymentService};
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DirectBillingTest extends TestCase
{
    use RefreshDatabase;

    private $actor;
    private $parent;
    private $inner;
    private $outer;
    private $tenant;
    private $business;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-10 11:00:00');
        $this->seed(RoleSeeder::class);
        $this->actor = User::factory()->create(['active' => true]);
        $this->actor->givePermissionTo('billing.generate', 'billing.post', 'billing.view', 'stalls.manage', 'stalls.view',
            'assignments.manage', 'payments.record', 'payments.post', 'payments.view', 'rates.manage', 'rates.view');
        $this->actingAs($this->actor);
        $this->parent = BusinessCategory::create(['code' => 'TRAINING-PRODUCE', 'name' => 'Training produce']);
        $this->parent->rentalRates()->create(['minimum_rate' => '10.00', 'maximum_rate' => '15.00']);
        $childA = $this->parent->stallCategories()->create(['name' => 'Training fresh produce']);
        $childB = $this->parent->stallCategories()->create(['name' => 'Training dry produce']);
        $market = Market::create(['code' => 'TRAINING', 'name' => 'Training market']);
        $section = MarketSection::create(['market_id' => $market->id, 'code' => 'S1', 'name' => 'Training section']);
        $attributes = ['market_id' => $market->id, 'market_section_id' => $section->id, 'classification' => 'training', 'area' => '4.00'];
        $this->inner = Stall::create($attributes + ['stall_category_id' => $childA->id, 'location_type' => 'inner', 'code' => 'INNER']);
        $this->outer = Stall::create($attributes + ['stall_category_id' => $childB->id, 'location_type' => 'outer', 'code' => 'OUTER']);
        $this->tenant = Tenant::create(['reference' => 'TRAINING', 'name' => 'Training tenant', 'status' => 'active']);
        $trade = BusinessCategory::create(['code' => 'TRAINING-TRADE', 'name' => 'Unrelated training trade']);
        $trade->rentalRates()->create(['minimum_rate' => '75.00', 'maximum_rate' => '80.00']);
        $this->business = Business::create(['tenant_id' => $this->tenant->id, 'business_category_id' => $trade->id, 'name' => 'Training business']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_direct_backdated_and_future_rent_use_each_stall_and_save_one_posted_bill_per_submission(): void
    {
        $inner = $this->assign($this->inner);
        $outer = $this->assign($this->outer);
        $this->assertCount(2, $this->parent->stallCategories);
        $this->assertSame('40.00', $inner->agreement->assessment->daily_rental);
        $this->assertSame('60.00', $outer->agreement->assessment->daily_rental);
        $this->assertEquals($this->parent->id, $inner->agreement->assessment->business_category_id);
        $this->assertEquals($this->business->business_category_id, $inner->agreement->assessment->snapshot['business']['business_category_id']);
        $this->get('/billing/create')->assertOk()->assertSee('Save Billing')->assertDontSee('Billing policy');

        $original = $this->payload($inner, '2026-12-01', '2026-12-31') + ['final_amount' => '1000.00', 'remarks' => 'Reviewed training amount'];
        $preview = $this->postJson('/billing/preview', $original);
        $preview->assertOk()->assertJsonPath('billing_days', 31)->assertJsonPath('computed_amount', '1240.00');
        $this->post('/billing', $original)->assertRedirect('/billing/1');
        $this->post('/billing', $original)->assertRedirect('/billing/1');
        $first = RentalBill::findOrFail(1);
        $this->assertSame('posted', $first->status);
        $this->assertSame('1000.00', $first->balance());
        $this->assertSame('1240.00', $first->detail->computed_amount);
        $this->assertTrue($first->detail->amount_overridden);
        $this->assertSame('2026-12-31', $first->due_date);
        $this->assertSame('40.00', $first->detail->basis['daily_rental']);
        $this->assertSame('1000.00', Ledger::sum($first->items(), 'amount'));
        $this->get('/billing/1')->assertOk()->assertSee('Manual final amount PHP 1000.00')->assertDontSee('Post reviewed bill');
        $this->assertDatabaseHas('audit_logs', ['action' => 'bill.created_and_posted', 'entity_id' => $first->id]);

        $future = $this->payload($outer, '2027-01-11', '2027-01-31');
        $this->post('/billing', $future)->assertRedirect('/billing/2');
        $this->assertSame('1260.00', RentalBill::findOrFail(2)->amount);
        $this->assertSame(0, Payment::count());
        $this->assertSame(2, RentalBillDetail::count());
        $this->post('/billing', array_replace($original, ['final_amount' => '999.99']))->assertSessionHasErrors('submission_key');
        $this->post('/billing', array_replace($original, ['submission_key' => (string) Str::uuid()]))->assertSessionHasErrors('period_from');

        $this->parent->rentalRates()->first()->update(['minimum_rate' => '12.00']);
        $this->post('/billing', $this->payload($inner, '2027-03-01', '2027-03-10'))->assertRedirect('/billing/3');
        $this->assertSame('480.00', RentalBill::findOrFail(3)->amount);
        $this->assertSame('1000.00', $first->fresh()->amount);
        $this->assertSame('40.00', $inner->agreement->assessment->fresh()->daily_rental);
    }

    public function test_overlap_rules_cover_advance_bills_legacy_generation_and_independent_collections(): void
    {
        $assignment = $this->assign($this->inner);
        $advance = $this->payload($assignment, '2027-02-01', '2027-02-19', 'advance_rent');
        $this->post('/billing', $advance)->assertRedirect('/billing/1');
        $this->post('/billing', $this->payload($assignment, '2027-02-15', '2027-02-28'))->assertSessionHasErrors('period_from');
        $this->post('/billing', $this->payload($assignment, '2027-02-15', '2027-02-28', 'advance_rent'))->assertSessionHasErrors('period_from');
        Carbon::setTestNow('2027-02-10 11:00:00');
        $this->actor->givePermissionTo('financial.backdate');
        $this->post('/billing/generate', ['assignment_ids' => [$assignment->id], 'billing_mode' => 'fixed_days',
            'period_start' => '2027-02-01', 'due_date' => '2027-02-28'])
            ->assertSessionHasErrors(['billing' => 'A saved bill already covers part of this interval.']);

        $this->post('/billing', $this->payload($assignment, '2027-03-01', '2027-03-10'))->assertRedirect('/billing/2');
        $payment = app(PaymentService::class)->createDraft($this->actor, [
            'tenant_id' => $this->tenant->id, 'assignment_id' => $assignment->id,
            'payment_type' => 'advance_rent', 'payment_date' => '2027-02-10', 'period_from' => '2027-03-08', 'period_to' => '2027-03-25',
            'amount' => '250.00', 'receipt_reference' => 'TRAINING-7', 'idempotency_key' => (string) Str::uuid(),
        ]);
        app(PaymentService::class)->post($this->actor, $payment);
        $this->postJson('/billing/preview', $this->payload($assignment, '2027-03-08', '2027-03-20'))
            ->assertOk()->assertJsonCount(2, 'warnings');
        $this->post('/billing', $this->payload($assignment, '2027-03-08', '2027-03-20'))->assertRedirect('/billing/3');
        $this->assertSame('520.00', RentalBill::findOrFail(3)->balance());
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertSame('250.00', Ledger::sum(Ledger::effectivePaymentLines(), 'pa.amount'));
    }

    public function test_deposit_is_separate_and_cannot_receive_a_regular_payment_allocation(): void
    {
        $assignment = $this->assign($this->inner);
        $parameters = $this->payload($assignment, null, null, 'security_deposit');
        $this->post('/billing', $parameters)->assertSessionHasErrors('final_amount');
        $this->post('/billing', $parameters + ['final_amount' => '500.50'])->assertRedirect('/billing/1');
        $bill = RentalBill::firstOrFail();
        $this->assertNull($bill->detail->computed_amount);
        $this->assertNull($bill->detail->billing_days);
        $this->assertNull($bill->coverage_start);
        $this->assertSame('2027-01-10', $bill->due_date);
        $this->assertSame('No period recorded', $bill->periodLabel());
        $this->assertSame(0, Ledger::bills()->count());
        $this->get('/billing?particulars=security_deposit')->assertOk()->assertSee($bill->reference);
        $this->get('/payments/create?tenant_id='.$this->tenant->id)->assertOk()->assertDontSee($bill->reference);
        $this->post('/payments', ['tenant_id' => $this->tenant->id, 'assignment_id' => $assignment->id,
            'payment_type' => 'regular_rent', 'payment_date' => '2027-01-10', 'period_from' => '2027-01-01', 'period_to' => '2027-01-10',
            'amount' => '10.00', 'receipt_reference' => 'TRAINING-8', 'idempotency_key' => (string) Str::uuid(),
            'allocations' => [$bill->id => '10.00'], 'method' => 'cash'])
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->assertSame('500.50', $bill->balance());
    }

    public function test_missing_mapping_invalid_dates_and_unauthorized_posts_fail_without_financial_writes(): void
    {
        $assignment = $this->assign($this->inner);
        $this->post('/billing', $this->payload($assignment, '2027-01-15', '2027-01-10'))->assertSessionHasErrors('period_to');
        $this->post('/billing', $this->payload($assignment, '2026-10-01', '2026-10-06'))->assertSessionHasErrors('period_from');
        $this->inner->update(['stall_category_id' => null]);
        $this->post('/billing', $this->payload($assignment, '2027-01-01', '2027-01-31'))->assertSessionHasErrors('stall_category_id');
        $this->actor->revokePermissionTo('billing.post');
        $this->get('/billing/create')->assertForbidden();
        $this->post('/billing', $this->payload($assignment, '2027-01-01', '2027-01-31'))->assertForbidden();
        $this->assertDatabaseCount('rental_bills', 0);
    }

    public function test_mapped_categories_are_audited_and_the_designated_rate_is_shared(): void
    {
        $this->post('/manage/categories', ['name' => 'Training roots', 'status' => 'active', 'business_category_id' => $this->parent->id])
            ->assertRedirect('/manage/categories');
        $this->get('/manage/categories')->assertOk()->assertSee('Training roots')->assertSee('Training produce');
        $rate = $this->parent->rentalRates()->create(['minimum_rate' => '20.00', 'maximum_rate' => '33.00']);
        $endpoint = '/manage/stalls/rental-preview';
        $details = ['stall_category_id' => $this->outer->stall_category_id, 'area' => '4.00', 'location_type' => 'outer'];
        $this->postJson($endpoint, $details)->assertJsonValidationErrors('stall_category_id');
        $this->parent->update(['stall_rental_rate_id' => $rate->id]);
        $this->postJson($endpoint, $details)->assertOk()->assertJsonPath('daily_rental', '132.00');
        $this->assertDatabaseHas('stall_categories', ['name' => 'Training roots', 'created_by' => $this->actor->id]);
        $viewer = User::factory()->create(['active' => true]);
        $viewer->givePermissionTo('stalls.view');
        $this->actingAs($viewer)->get('/manage/stalls/'.$this->outer->id)->assertOk()->assertDontSee('Current stall rent');
        $this->get('/manage/categories/'.$this->outer->stall_category_id)->assertOk()->assertDontSee('Inherited rental rates');
    }

    public function test_approved_override_itemizes_covered_days_without_rewriting_agreement(): void
    {
        $assignment = $this->assign($this->inner);
        $assessment = $assignment->agreement->assessment;
        DB::table('rental_overrides')->insert([
            'stall_assignment_id' => $assignment->id, 'initial_assessment_id' => $assessment->id, 'revision' => 1,
            'submission_key' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64),
            'override_type' => 'daily_amount', 'override_daily_amount' => '65.00', 'automatic_rate_per_sqm' => '10.00',
            'automatic_daily_rental' => '40.00', 'proposed_daily_rental' => '65.00', 'rental_difference' => '25.00',
            'reason' => 'Fictional approved override fixture', 'effective_from' => '2027-02-01', 'effective_until' => '2027-02-28',
            'status' => 'approved', 'requested_by' => $this->actor->id, 'approved_by' => $this->actor->id,
            'approved_at' => now(), 'updated_by' => $this->actor->id,
        ]);
        $this->post('/billing', $this->payload($assignment, '2027-01-30', '2027-03-01'))->assertRedirect('/billing/1');
        $bill = RentalBill::firstOrFail();
        $this->assertSame('1940.00', $bill->amount);
        $this->assertSame([2, 28, 1], array_column($bill->detail->basis['segments'], 'days'));
        $this->assertSame(['40.00', '65.00', '40.00'], array_column($bill->detail->basis['segments'], 'daily_rental'));
        $this->assertSame('40.00', $assessment->fresh()->daily_rental);
        $this->assertSame(3, $bill->items()->count());
    }

    public function test_category_mapping_previews_validates_legacy_values_and_replays_safely(): void
    {
        $assignment = $this->assign($this->inner);
        $this->post('/billing', $this->payload($assignment, '2027-01-01', '2027-01-30'))->assertRedirect('/billing/1');
        $original = RentalBill::firstOrFail()->getRawOriginal();
        $legacy = StallCategory::create(['name' => 'Legacy training classification']);
        $this->outer->update(['stall_category_id' => $legacy->id]);
        $temporary = tempnam(sys_get_temp_dir(), 'stall-map-');
        $mapping = ['parents' => [['stall_category_id' => $legacy->id, 'business_category_id' => $this->parent->id,
            'expected_business_category_id' => null]], 'stalls' => [['stall_id' => $this->outer->id,
            'expected_stall_category_id' => $legacy->id, 'stall_category_id' => $this->inner->stall_category_id]]];
        try {
            file_put_contents($temporary, json_encode($mapping));
            $this->artisan('stalls:map-categories', ['--mapping' => $temporary])->expectsOutput('2 proposed mapping(s). Preview only.')->assertExitCode(0);
            $this->assertNull($legacy->fresh()->business_category_id);
            $options = ['--mapping' => $temporary, '--apply' => true, '--actor' => $this->actor->id, '--reason' => 'Reviewed fictional inventory'];
            $bad = $mapping;
            $bad['stalls'][0]['expected_stall_category_id'] = null;
            file_put_contents($temporary, json_encode($bad));
            $this->artisan('stalls:map-categories', $options)->assertExitCode(1);
            $this->assertNull($legacy->fresh()->business_category_id);
            file_put_contents($temporary, json_encode($mapping));
            $this->artisan('stalls:map-categories', $options)->expectsOutput('2 mapping(s) saved.')->assertExitCode(0);
            $this->artisan('stalls:map-categories', $options)->expectsOutput('0 mapping(s) saved.')->assertExitCode(0);
            $this->assertEquals($this->parent->id, $legacy->fresh()->business_category_id);
            $this->assertEquals($this->inner->stall_category_id, $this->outer->fresh()->stall_category_id);
            $this->assertSame($original, RentalBill::firstOrFail()->getRawOriginal());
        } finally {
            unlink($temporary);
        }
    }

    private function assign(Stall $stall): StallAssignment
    {
        return app(AssignmentService::class)->assign($this->actor, [
            'stall_id' => $stall->id, 'business_id' => $this->business->id, 'start_date' => '2026-11-30',
        ]);
    }

    private function payload(StallAssignment $assignment, ?string $from, ?string $to, string $type = 'regular_rent'): array
    {
        return ['assignment_id' => $assignment->id, 'particulars' => $type, 'period_from' => $from,
            'period_to' => $to, 'submission_key' => (string) Str::uuid()];
    }
}
