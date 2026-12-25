<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessCategoryRentalRate, Market, MarketSection, RentalBill, RentalPolicy, Stall, Tenant, User};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FixedDayBillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private $actor;
    private $market;
    private $section;
    private $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 25));
        $this->seed(RoleSeeder::class);
        $this->actor = User::create(['name'=>'Fictional billing officer','email'=>'fixed-day@example.test','password'=>'unused','active'=>true]);
        $this->actor->assignRole('Super Administrator');
        $this->actingAs($this->actor);
        $this->market = Market::create(['code'=>'WORKFLOW','name'=>'Fictional market']);
        $this->section = MarketSection::create(['market_id'=>$this->market->id,'code'=>'A','name'=>'Fictional section']);
        $this->category = BusinessCategory::create(['code'=>'WORKFLOW','name'=>'Fictional business category','is_active'=>true]);
        BusinessCategoryRentalRate::create($this->approval() + [
            'business_category_id'=>$this->category->id,'minimum_rate'=>'4.75','maximum_rate'=>'5.00',
        ]);
    }

    public function test_registration_preview_and_save_use_the_same_fixed_days_and_record_only_cusa()
    {
        config(['billing.fixed_day_enabled'=>true]);
        $stall = $this->stall('WEEKLY');
        $selection = ['stall_id'=>$stall->id,'start_date'=>'2026-11-02','billing_interval_days'=>9,'daily_cusa'=>'3.25'];
        $preview = $selection + ['business_category_id'=>$this->category->id];
        $this->postJson(route('tenants.rental-preview'), array_replace($preview, ['billing_interval_days'=>367]))
            ->assertStatus(422)->assertJsonValidationErrors('billing_interval_days');
        $this->postJson(route('tenants.rental-preview'), $preview)->assertOk()
            ->assertJsonPath('billing_cycle', 'fixed_days')->assertJsonPath('cusa_chargeable', false)
            ->assertJsonPath('period_label', '2026-11-02 – 2026-11-10')
            ->assertJsonPath('billing_days', 9)->assertJsonPath('monthly_cusa', '29.25')
            ->assertJsonPath('total_monthly_rental_cusa', '213.75');

        $registration = [
            'profile_form'=>'1','status'=>'active','first_name'=>'Fictional','last_name'=>'Stallholder',
            'submission_key'=>(string) Str::uuid(),
            'businesses'=>['fruit'=>['business_category_id'=>$this->category->id,'status'=>'active','permitted_goods'=>'Fictional fruit']],
            'pending_assignments'=>[$selection + ['business_key'=>'fruit']],
        ];
        $this->post('/manage/tenants', $registration)->assertSessionHasNoErrors()->assertRedirect();
        $tenant = Tenant::firstOrFail();
        $this->assertNull($tenant->registration_draft);
        $assessment = $tenant->assignments()->firstOrFail()->agreement->assessment;
        $this->assertTrue($assessment->isFixedDays());
        $this->assertSame('213.75', $assessment->total_monthly_rental_cusa);
        $this->get('/manage/tenants/'.$tenant->id.'?tab=rental')->assertOk()
            ->assertSee('CUSA for records only')->assertDontSee('Manual override request');
    }

    public function test_blank_interval_uses_the_same_seven_days_in_preview_and_assignment_forms()
    {
        config(['billing.fixed_day_enabled'=>true]);
        $preview = ['stall_id'=>$this->stall('PREVIEW')->id,'business_category_id'=>$this->category->id,
            'start_date'=>'2026-11-02','billing_interval_days'=>''];
        $this->postJson(route('tenants.rental-preview'), $preview)->assertOk()
            ->assertJsonPath('billing_days', 7)->assertJsonPath('total_monthly_rental_cusa', '166.25');
        $assignment = $this->assignment('DEFAULT', '2026-11-02', ['billing_interval_days'=>'']);
        $this->assertSame(7, $assignment->agreement->assessment->billing_days);
        $this->assertSame('166.25', $assignment->agreement->monthly_amount);

        $this->post('/manage/tenants', [
            'profile_form'=>'1','status'=>'active','first_name'=>'Fictional','last_name'=>'Registration',
            'submission_key'=>(string) Str::uuid(),
            'businesses'=>['fruit'=>['business_category_id'=>$this->category->id,'status'=>'active','permitted_goods'=>'Fictional fruit']],
            'pending_assignments'=>[['business_key'=>'fruit','stall_id'=>$preview['stall_id'],
                'start_date'=>$preview['start_date'],'billing_interval_days'=>'']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $tenant = Tenant::where('last_name', 'Registration')->firstOrFail();
        $this->assertSame(7, $tenant->assignments()->firstOrFail()->agreement->assessment->billing_days);
    }

    public function test_native_forms_generate_separate_draft_periods_and_reject_mixed_modes_atomically()
    {
        $monthly = $this->assignment('MONTHLY', '2026-11-01');
        config(['billing.fixed_day_enabled'=>true]);
        $fixed = $this->assignment('WEEKLY', '2026-11-02', ['daily_cusa'=>'3.25']);
        $this->get(route('assignments.transfer-form', $monthly))->assertOk()
            ->assertSee('New start date (first day of a month)')->assertSee('Billing interval (days)');

        $this->get(route('billing.legacy.create'))->assertOk()->assertSee('MONTHLY')->assertDontSee('WEEKLY');
        $this->get(route('billing.legacy.create', ['billing_mode'=>'fixed_days']))->assertOk()
            ->assertSee('Fixed-day period start')->assertSee('WEEKLY')->assertDontSee('MONTHLY');
        $payload = ['billing_mode'=>'fixed_days','period_start'=>'2026-11-02','due_date'=>'2026-11-30'];
        $this->post(route('billing.generate'), $payload + ['assignment_ids'=>[$fixed->id, $monthly->id]])
            ->assertSessionHasErrors('period_start');
        $this->post(route('billing.generate'), ['billing_mode'=>'monthly','period'=>'2026-11','due_date'=>'2026-11-30',
            'assignment_ids'=>[$fixed->id, $monthly->id]])->assertSessionHasErrors('period');
        $this->assertSame(0, RentalBill::count());

        foreach (['2026-11-02','2026-11-09'] as $start) {
            $this->post(route('billing.generate'), array_replace($payload, ['period_start'=>$start,'assignment_ids'=>[$fixed->id]]))
                ->assertSessionHasNoErrors()->assertRedirect(route('billing.index', ['period_start'=>$start]));
        }
        $this->assertSame(2, RentalBill::where('status','draft')->count());
        $this->get(route('billing.index', ['period'=>'2026-11']))->assertOk()->assertSee('2026-11-08')->assertSee('2026-11-15');
        $this->get(route('billing.index', ['period_start'=>'2026-11-09']))->assertOk()->assertSee('2026-11-15')->assertDontSee('2026-11-08');
        $bill = RentalBill::where('period','2026-11-09')->firstOrFail();
        $this->get(route('billing.show', $bill))->assertOk()->assertSee('CUSA for records only')->assertSee('2026-11-15');

        config(['billing.fixed_day_enabled'=>false]);
        $this->get(route('assignments.create'))->assertOk()->assertDontSee('Billing interval');
        $this->get(route('assignments.transfer-form', $fixed))->assertOk()
            ->assertSee('Use a 7-day interval boundary after the original start on 2026-11-02.')
            ->assertSee('If renewing on a monthly basis, the new term must also start on the first day of a month.')
            ->assertDontSee('Billing interval (days)');
        $this->get(route('billing.legacy.create', ['billing_mode'=>'fixed_days']))->assertOk()->assertSee('WEEKLY');
        $this->post(route('billing.generate'), array_replace($payload, ['period_start'=>'2026-11-16','assignment_ids'=>[$fixed->id]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('billing.generate'), ['assignment_ids'=>[$monthly->id],'period'=>'2026-11','due_date'=>'2026-12-01'])
            ->assertSessionHasNoErrors()->assertRedirect(route('billing.index', ['period'=>'2026-11']));
        $this->post(route('billing.post', $bill))->assertSessionHasNoErrors();
        $this->get(route('reports.show', ['type'=>'monthly-billing','format'=>'print']))->assertOk()
            ->assertSee('2026-11-09')->assertSee('2026-11-15');
        $this->get(route('reports.show', ['type'=>'rental-assessments','format'=>'print']))->assertOk()
            ->assertSee('Records only')->assertSee('2026-11-15');
    }

    public function test_multiple_stalls_save_atomically_for_an_existing_business()
    {
        config(['billing.fixed_day_enabled'=>true]);
        $inner = $this->stall('INNER');
        $original = $this->assignment('EXISTING', '2026-11-02');
        $outer = $this->stall('OUTER');
        $outer->update(['location_type'=>'outer','area'=>'15.00']);
        $payload = ['business_id'=>$original->business_id, 'start_date'=>'2026-11-02'];

        $this->post(route('assignments.store'), $payload + ['stall_ids'=>[$inner->id, $original->stall_id]])
            ->assertSessionHasErrors('assignment');
        $this->assertSame('vacant', $inner->fresh()->status);
        $this->post(route('assignments.store'), $payload + ['stall_ids'=>[$inner->id, $inner->id]])
            ->assertSessionHasErrors('stall_ids.0');
        $this->post(route('assignments.store'), $payload + ['stall_ids'=>[$outer->id, $inner->id]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $assignments = $original->tenant->assignments()->with('agreement.assessment')->get()->keyBy('stall_id');
        $this->assertCount(3, $assignments);
        $this->assertSame('23.75', $assignments[$inner->id]->agreement->assessment->daily_rental);
        $this->assertSame('75.00', $assignments[$outer->id]->agreement->assessment->daily_rental);
        $this->assertSame(1, Tenant::count());
        $this->assertSame(1, Business::count());
        $overview = \App\Services\Ledger::dashboard($this->market->id, '2026-11-01', '2026-11-30');
        $this->assertSame(1, $overview['activeTenants']);
        $this->assertSame(1, $overview['multipleStallTenants']);
        $this->assertSame(0, $overview['availableStalls']);
        $this->assertSame(3, (int) $overview['sections']->first()->occupied);
        $first = $assignments[$inner->id];
        $second = $assignments[$outer->id];
        $bills = ['billing_mode'=>'fixed_days','period_start'=>'2026-11-02','due_date'=>'2026-11-30',
            'assignment_ids'=>[$first->id,$second->id]];
        $this->post(route('billing.generate'), $bills)->assertSessionHasNoErrors();
        $this->post(route('billing.generate'), $bills)->assertSessionHasNoErrors();
        $this->assertSame(2, RentalBill::count());
        $firstBill = $first->bills()->firstOrFail();
        $secondBill = $second->bills()->firstOrFail();
        $this->assertSame('166.25', $firstBill->amount);
        $this->assertSame('525.00', $secondBill->amount);
        $this->post(route('billing.post', $firstBill))->assertSessionHasNoErrors();
        $this->post(route('billing.post', $secondBill))->assertSessionHasNoErrors();
        $this->get(route('payments.create', ['tenant_id'=>$original->tenant_id,'assignment_id'=>$first->id]))
            ->assertOk()->assertSee($firstBill->reference)->assertDontSee($secondBill->reference);
        $paymentInput = ['tenant_id'=>$original->tenant_id,'assignment_id'=>$first->id,'payment_date'=>today()->toDateString(),
            'amount'=>'50.00','method'=>'cash','receipt_reference'=>'MULTI-FICTIONAL','idempotency_key'=>(string) Str::uuid()];
        $this->post(route('payments.store'), $paymentInput + ['allocations'=>[$secondBill->id=>'50.00']])
            ->assertSessionHasErrors();
        $this->post(route('payments.store'), $paymentInput + ['allocations'=>[$firstBill->id=>'50.00']])
            ->assertSessionHasNoErrors();
        $payment = \App\Models\Payment::where('receipt_reference','MULTI-FICTIONAL')->firstOrFail();
        $this->post(route('payments.post', $payment))->assertSessionHasNoErrors();
        $this->assertSame('116.25', $firstBill->fresh()->balance());
        $this->assertSame('525.00', $secondBill->fresh()->balance());
        $this->get(route('records.show',['tenants',$original->tenant_id,'tab'=>'assignments']))
            ->assertOk()->assertSee('641.25')->assertSee('Assigned Stalls');
        $this->get(route('records.show',['stalls',$inner->id]))
            ->assertOk()->assertSee('Other Stalls Occupied by This Tenant')->assertSee('116.25')->assertSee('50.00');
        $this->get(route('records.show',['tenants',$original->tenant_id,'tab'=>'rental','assignment_id'=>$first->id]))
            ->assertOk()->assertSee('116.25')->assertDontSee('641.25');
        $this->get(route('receivables',['assignment_id'=>$first->id]))
            ->assertOk()->assertSee($firstBill->reference)->assertDontSee($secondBill->reference);
        $this->get(route('payments.index',['assignment_id'=>$second->id]))
            ->assertOk()->assertDontSee('MULTI-FICTIONAL');
        unset($paymentInput['assignment_id']);
        $splitInput = array_replace($paymentInput, [
            'amount'=>'21.00', 'receipt_reference'=>'SPLIT-FICTIONAL', 'idempotency_key'=>(string) Str::uuid(),
        ]);
        $this->post(route('payments.store'), $splitInput + ['allocations'=>[$firstBill->id=>'10.00',$secondBill->id=>'11.00']])
            ->assertSessionHasNoErrors();
        $split = \App\Models\Payment::where('receipt_reference','SPLIT-FICTIONAL')->firstOrFail();
        $this->post(route('payments.post', $split))->assertSessionHasNoErrors();
        $this->get(route('payments.index',['assignment_id'=>$second->id]))
            ->assertOk()->assertSee('SPLIT-FICTIONAL')->assertSee('11.00')->assertDontSee('21.00');
        $this->get(route('payments.index',['assignment_id'=>$second->id,'stall_id'=>$inner->id]))
            ->assertOk()->assertDontSee('SPLIT-FICTIONAL');
        $this->get(route('payments.show', $split))->assertOk()->assertSee('21.00');
        $collections = \App\Services\Reports::query('collections-by-stall', [])->pluck('collected','stall');
        $this->assertSame('60.00', bcadd((string) $collections['INNER'], '0', 2));
        $this->assertSame('11.00', bcadd((string) $collections['OUTER'], '0', 2));
        $tenantCollection = \App\Services\Reports::query('collections-by-tenant', [])->first();
        $this->assertSame('71.00', bcadd((string) $tenantCollection->collected, '0', 2));
        $this->get(route('reports.show',['type'=>'collections-by-tenant','format'=>'print']))
            ->assertOk()->assertSee($original->tenant->name);
        $this->post(route('assignments.end', $first), ['end_date'=>'2026-11-08','reason'=>'Fictional closure'])
            ->assertSessionHasNoErrors();
        $this->assertSame('active', $second->fresh()->status);
        $this->assertSame('active', $original->tenant->fresh()->status);
        $this->assertSame('106.25', $firstBill->fresh()->balance());
        $this->post(route('assignments.store'), $payload + ['stall_id'=>$inner->id,'start_date'=>'2026-11-09'])
            ->assertSessionHasErrors('assignment');
        $this->post(route('assignments.store'), array_replace($payload, ['stall_id'=>$inner->id,'start_date'=>'2026-11-09']))
            ->assertSessionHasNoErrors();
    }

    private function assignment(string $code, string $start, array $terms = [])
    {
        $stall = $this->stall($code);
        $tenant = Tenant::create(['reference'=>$code,'name'=>'Fictional '.$code,'status'=>'active']);
        $business = Business::create(['tenant_id'=>$tenant->id,'business_category_id'=>$this->category->id,
            'status'=>'active','permitted_goods'=>'Fictional fruit']);
        if (!config('billing.fixed_day_enabled')) {
            RentalPolicy::create($this->approval() + ['market_id'=>$this->market->id,'daily_cusa'=>'1.00',
                'billing_day_rule'=>'calendar','max_concurrent_assignments'=>1,'advance_deposit_authorized'=>false]);
        }
        $this->post(route('assignments.store'), $terms + ['tenant_id'=>$tenant->id,'business_id'=>$business->id,
            'stall_id'=>$stall->id,'start_date'=>$start,'agreement_reference'=>'AGREE-'.$code])
            ->assertSessionHasNoErrors()->assertRedirect();
        return $tenant->assignments()->firstOrFail();
    }

    private function stall(string $code)
    {
        $child = $this->category->stallCategories()->firstOrCreate(['name' => 'Fictional workflow stall']);
        return Stall::create(['market_id'=>$this->market->id,'market_section_id'=>$this->section->id,
            'stall_category_id' => $child->id,
            'code'=>$code,'classification'=>'Fictional','area'=>'5.00','location_type'=>'inner','status'=>'vacant']);
    }

    private function approval(): array
    {
        return ['status'=>'approved','effective_from'=>'2026-01-01','reference_document'=>'FICTIONAL-REF',
            'created_by'=>$this->actor->id,'approved_by'=>$this->actor->id,'approved_at'=>now()];
    }
}
