<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Business, BusinessCategory, BusinessCategoryRentalRate, ContractTemplate, LeaseContract, Market, MarketSection, Stall, Tenant, User};
use App\Services\{AssignmentService, BillingService, PaymentService};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantAccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_save_one_active_registration_and_retry_without_creating_another_tenant(): void
    {
        $staff = $this->operator('Market Staff');
        $this->actingAs($staff)->get('/manage/tenants/create')->assertOk()
            ->assertSee('Save Registration')->assertDontSee('Save draft')->assertDontSee('Confirm registration');
        $input = ['profile_form'=>1, 'first_name'=>'Fictional', 'last_name'=>'Stallholder',
            'submission_key'=>(string) Str::uuid()];
        $first = $this->post('/manage/tenants', $input)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Tenant registered successfully. Account is now active.');
        $this->post('/manage/tenants', $input)->assertRedirect($first->headers->get('Location'));
        $this->assertDatabaseCount('tenants', 1);
        $tenant = Tenant::sole();
        $this->assertSame('active', $tenant->status);
        $this->assertNotNull($tenant->registered_at);
        $this->assertNull($tenant->deleted_at);
        $this->assertStringStartsWith('SPPM', $tenant->reference);
        $this->get($first->headers->get('Location'))->assertOk()->assertSee($tenant->reference)->assertSee('Active');
    }

    public function test_only_an_administrator_can_deactivate_and_restore_the_same_account(): void
    {
        $staff = $this->operator('Market Staff');
        $admin = $this->operator('Market Administrator');
        $tenant = Tenant::create(['name'=>'Fictional account', 'reference'=>'ACCOUNT-TEST']);
        $url = '/manage/tenants/'.$tenant->id;

        $this->actingAs($staff)->putJson($url, ['status'=>'inactive'])->assertUnprocessable();
        $this->postJson($url.'/account-status', ['status'=>'inactive'])->assertForbidden();

        $this->actingAs($admin)->post($url.'/account-status', ['status'=>'inactive', 'reason'=>'Fictional closure'])
            ->assertSessionHas('success', 'Tenant account has been deactivated successfully.');
        $this->assertSoftDeleted($tenant);
        $this->assertSame('inactive', Tenant::withTrashed()->findOrFail($tenant->id)->status);
        $this->get('/manage/tenants')->assertOk()->assertDontSee('ACCOUNT-TEST');
        $this->get('/manage/tenants?status=inactive')->assertOk()->assertSee('ACCOUNT-TEST');
        $this->get('/manage/tenants?status=all')->assertOk()->assertSee('ACCOUNT-TEST');
        $this->get($url.'?tab=activity')->assertOk()->assertSee('Fictional closure');
        $this->actingAs($staff)->get('/manage/tenants?status=inactive')->assertForbidden();
        $this->get('/manage/tenants?status=all')->assertForbidden();
        $this->get($url)->assertNotFound();
        $this->postJson($url.'/account-status', ['status'=>'active'])->assertForbidden();

        $this->actingAs($admin)->post($url.'/account-status', ['status'=>'active'])
            ->assertSessionHas('success', 'Tenant account has been reactivated successfully.');
        $restored = Tenant::findOrFail($tenant->id);
        $this->assertSame('active', $restored->status);
        $this->assertSame('ACCOUNT-TEST', $restored->reference);
        $events = AuditLog::where('entity_type', 'Tenant')->where('entity_id', $tenant->id)->orderBy('id')->get();
        $this->assertSame(['tenants.deactivated','tenants.reactivated'], $events->pluck('action')->all());
        $this->assertSame('active', $events[0]->old_values['status']);
        $this->assertSame('inactive', $events[0]->new_values['status']);
        $this->assertSame('ACCOUNT-TEST', $events[0]->new_values['reference']);
        $this->assertSame($admin->id, $events[0]->actor_id);
    }

    public function test_migration_activates_legacy_drafts_and_preserves_original_data_and_inactive_accounts(): void
    {
        $draft = DB::table('tenants')->insertGetId(['name'=>'Fictional draft','reference'=>'OLD-DRAFT','status'=>'draft',
            'registration_draft'=>'unchanged-opaque-envelope', 'created_at'=>'2024-01-02 03:04:05']);
        $missing = DB::table('tenants')->insertGetId(['name'=>'Fictional missing reference','reference'=>'','status'=>'draft']);
        $inactive = DB::table('tenants')->insertGetId(['name'=>'Fictional inactive','reference'=>'OLD-INACTIVE','status'=>'inactive']);
        $deleted = DB::table('tenants')->insertGetId(['name'=>'Fictional deleted draft','reference'=>'DELETED-DRAFT',
            'status'=>'draft','deleted_at'=>'2025-01-02 00:00:00']);
        $active = DB::table('tenants')->insertGetId(['name'=>'Fictional active','reference'=>'OLD-ACTIVE','status'=>'active']);
        $activeBefore = DB::table('tenants')->where('id', $active)->first();
        $migration = require database_path('migrations/2026_12_02_000001_simplify_tenant_accounts.php');
        $migration->up();
        $draft = Tenant::findOrFail($draft);
        $this->assertSame('active', $draft->status);
        $this->assertSame('OLD-DRAFT', $draft->reference);
        $this->assertSame('2024-01-02 03:04:05', $draft->registered_at->toDateTimeString());
        $this->assertSame('unchanged-opaque-envelope', $draft->getRawOriginal('registration_draft'));
        $missing = Tenant::findOrFail($missing);
        $this->assertNull($missing->registered_at);
        $this->assertStringStartsWith('SPPM', $missing->reference);
        $this->assertSoftDeleted('tenants', ['id'=>$inactive, 'status'=>'inactive']);
        $this->assertDatabaseHas('tenants', ['id'=>$deleted,'status'=>'inactive','deleted_at'=>'2025-01-02 00:00:00']);
        $this->assertEquals($activeBefore, DB::table('tenants')->where('id', $active)->first());
        $before = DB::table('tenants')->orderBy('id')->get()->all();
        $migration->up();
        $this->assertEquals($before, DB::table('tenants')->orderBy('id')->get()->all());
    }

    public function test_deactivation_preserves_stalls_leases_and_existing_financial_operations(): void
    {
        $admin = $this->operator('Super Administrator');
        config(['billing.fixed_day_enabled'=>true, 'billing.default_interval_days'=>7]);
        $tenant = Tenant::create(['name'=>'Fictional existing tenant','reference'=>'HISTORICAL-ACCOUNT']);
        $market = Market::create(['name'=>'Fictional account market','code'=>'ACCOUNT-M']);
        $section = MarketSection::create(['market_id'=>$market->id,'name'=>'Fictional section','code'=>'A']);
        $stallInfo = ['market_id'=>$market->id,'market_section_id'=>$section->id,'classification'=>'Training',
            'location_type'=>'inner','area'=>'5.00','status'=>'vacant'];
        $stall = Stall::create(['code'=>'EXISTING-A'] + $stallInfo);
        $available = Stall::create(['code'=>'AVAILABLE-B'] + $stallInfo);
        $category = BusinessCategory::create(['name'=>'Fictional trade','code'=>'ACCOUNT-C','is_active'=>true]);
        $child = $category->stallCategories()->create(['name' => 'Fictional account stall']);
        $stall->update(['stall_category_id' => $child->id]);
        $available->update(['stall_category_id' => $child->id]);
        BusinessCategoryRentalRate::create(['business_category_id'=>$category->id,'minimum_rate'=>'10.00',
            'maximum_rate'=>'12.00','status'=>'draft','created_by'=>$admin->id]);
        $business = Business::create(['tenant_id'=>$tenant->id,'business_category_id'=>$category->id,'status'=>'active']);
        $start = today()->subDays(14)->toDateString();
        $assignment = app(AssignmentService::class)->assign($admin, [
            'business_id'=>$business->id,'stall_id'=>$stall->id,'start_date'=>$start,
        ]);
        $billing = app(BillingService::class);
        $bill = $billing->post($admin, $billing->generate($admin, $assignment, $start, today()->toDateString()));
        $initialBill = $bill->getRawOriginal();
        $template = ContractTemplate::create(['name'=>'Fictional historical source','version'=>'tenant-account-test',
            'path'=>'fictional.docx','source_checksum'=>str_repeat('a',64),'checksum'=>str_repeat('b',64),'created_by'=>$admin->id]);
        $lease = LeaseContract::create([
            'tenant_id'=>$tenant->id,'stall_assignment_id'=>$assignment->id,'contract_template_id'=>$template->id,
            'control_number'=>'FICT-LEASE-HISTORY','submission_key'=>(string) Str::uuid(),'request_hash'=>str_repeat('b',64),
            'status'=>'terminated','start_date'=>$start,'end_date'=>today()->toDateString(),'execution_date'=>$start,
            'billing_days'=>7,'permitted_goods'=>'Fictional goods','created_by'=>$admin->id,
        ] + array_fill_keys(['floor_area','rental_rate_sqm','daily_cusa','daily_rental','monthly_rental','monthly_cusa',
            'total_monthly_rental_cusa','advance_rental','security_deposit','total_initial_payment'],'1.00'));
        $savedLease = $lease->fresh()->getRawOriginal();
        $url = '/manage/tenants/'.$tenant->id;
        $this->actingAs($admin)->get($url.'?deactivate=1')->assertOk()
            ->assertSee('Deactivate Tenant Account?')->assertSee('outstanding balance');
        $this->post($url.'/account-status', ['status'=>'inactive'])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertEquals($initialBill, $bill->fresh()->getRawOriginal());
        $this->assertEquals($savedLease, $lease->fresh()->getRawOriginal());
        $this->assertSame('active', $assignment->fresh()->status);
        $this->assertSame('occupied', $stall->fresh()->status);
        $this->post(route('assignments.store'), ['stall_id'=>$available->id,'business_id'=>$business->id])
            ->assertSessionHasErrors('assignment');
        $this->getJson(route('contracts.create', ['assignment_id'=>$assignment->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('FICT-LEASE-HISTORY');
        $this->get(route('payments.create', ['tenant_id'=>$tenant->id]))->assertOk()->assertSee($bill->reference);

        $nextStart = today()->subDays(7)->toDateString();
        $nextBill = $billing->post($admin, $billing->generate($admin, $assignment, $nextStart, today()->toDateString()));
        $this->assertSame('posted', $nextBill->status);
        $payments = app(PaymentService::class);
        $payment = $payments->createDraft($admin, [
            'tenant_id'=>$tenant->id,'payment_date'=>today()->toDateString(),'method'=>'cash','amount'=>'10.00',
            'receipt_reference'=>'FICT-ACCOUNT-RECEIPT','idempotency_key'=>(string) Str::uuid(),
            'allocations'=>[$bill->id=>'10.00'],
        ]);
        $payments->post($admin, $payment);
        $this->get(route('payments.show', $payment))->assertOk()->assertSee($tenant->name);
        $this->assertSame('340.00', $bill->fresh()->balance());
        app(AssignmentService::class)->end($admin, $assignment, today()->toDateString(), 'Fictional occupancy ended');
        $this->assertSame('ended', $assignment->fresh()->status);
    }

    private function operator(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::create(['name'=>'Fictional '.$role, 'email'=>Str::slug($role).'@example.test',
            'password'=>'unused-fictitious', 'active'=>true]);
        $user->assignRole($role);
        return $user;
    }
}
