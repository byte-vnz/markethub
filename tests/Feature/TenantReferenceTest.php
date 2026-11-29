<?php
namespace Tests\Feature;

use App\Models\{Tenant,User};
use App\Services\{TenantDataService,TenantReferenceService};
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantReferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_creation_rollover_and_existing_number_continuation()
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 15:59:59','UTC'));
        Tenant::create(['reference'=>'SPPM2026-11-26-0045','name'=>'Fictional prior','status'=>'archived']);
        $first = Tenant::create(['name'=>'Fictional first','status'=>'active']);
        $second = Tenant::create(['name'=>'Fictional second','status'=>'draft']);
        $this->assertSame('SPPM2026-11-26-0046',$first->reference);
        $this->assertSame('SPPM2026-11-26-0047',$second->reference);
        Carbon::setTestNow(Carbon::parse('2026-11-26 16:00:00','UTC'));
        $next = Tenant::create(['name'=>'Fictional next day','status'=>'active']);
        $this->assertSame('SPPM2026-11-27-0001',$next->reference);
        $this->assertSame('SPPM2026-11-26-0045',Tenant::firstOrFail()->reference);
        $this->assertSame(47,(int) DB::table('tenant_reference_sequences')->where('sequence_date','2026-11-26')->value('last_number'));
    }

    public function test_registration_ignores_direct_reference_input_and_blocks_http_changes()
    {
        $this->seed(RoleSeeder::class);
        $actor = User::create(['name'=>'Fictional operator','email'=>'tenant-sequence@example.test','password'=>'unused','active'=>true]);
        $actor->assignRole('Super Administrator');
        $this->actingAs($actor);
        Carbon::setTestNow('2026-11-26 10:00:00');
        $this->get('/manage/tenants/create')->assertOk()->assertSee('Automatically generated upon saving');
        $tenant = app(TenantDataService::class)->save($actor,['name'=>'Fictional service tenant','status'=>'active','reference'=>'MANUAL']);
        $this->assertSame('SPPM2026-11-26-0001',$tenant->reference);
        $this->post('/manage/tenants',['profile_form'=>'1','first_name'=>'Fictional','last_name'=>'Second',
            'registration_action'=>'confirm','submission_key'=>(string) \Illuminate\Support\Str::uuid(),
            'reference'=>'MANUAL'])->assertSessionHasErrors('reference');
        $this->put('/manage/tenants/'.$tenant->id,['name'=>'Changed','status'=>'active','reference'=>'CHANGED'])
            ->assertSessionHasErrors('reference');
        $tenant->update(['status'=>'archived']);
        $this->assertSame('SPPM2026-11-26-0001',$tenant->fresh()->reference);
        $this->expectException(\LogicException::class);
        $tenant->update(['reference'=>'CHANGED']);
    }

    public function test_sequence_overflow_and_failed_transaction_do_not_renumber_saved_tenants()
    {
        Carbon::setTestNow('2026-11-26 10:00:00');
        DB::table('tenant_reference_sequences')->insert(['sequence_date'=>'2026-11-26','last_number'=>9999,'created_at'=>now(),'updated_at'=>now()]);
        try {
            Tenant::create(['name'=>'Cannot create','status'=>'active']);
            $this->fail('Overflow was allowed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reference',$exception->errors());
        }
        $this->assertSame(0,Tenant::count());
        DB::table('tenant_reference_sequences')->where('sequence_date','2026-11-26')->update(['last_number'=>0]);
        try {
            DB::transaction(function () {
                Tenant::create(['name'=>'Rolled back','status'=>'active']);
                throw new \RuntimeException('Fictional failure');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fictional failure',$exception->getMessage());
        }
        $this->assertSame(0,Tenant::count());
        $this->assertSame('SPPM2026-11-26-0001',Tenant::create(['name'=>'Committed','status'=>'active'])->reference);
    }

    public function test_migration_backfills_highest_valid_existing_reference_without_changing_records()
    {
        Tenant::create(['reference'=>'SPPM2026-11-26-0045','name'=>'Existing','status'=>'active']);
        Tenant::create(['reference'=>'SPPM2026-11-26-0040','name'=>'Earlier','status'=>'archived']);
        Tenant::create(['reference'=>'LEGACY','name'=>'Legacy','status'=>'active']);
        Schema::drop('tenant_reference_sequences');
        require_once database_path('migrations/2026_11_26_000001_create_tenant_reference_sequences.php');
        (new \CreateTenantReferenceSequences())->up();
        $this->assertSame(45,(int) DB::table('tenant_reference_sequences')->where('sequence_date','2026-11-26')->value('last_number'));
        $this->assertSame('SPPM2026-11-26-0045',Tenant::firstOrFail()->reference);
        $this->assertSame('LEGACY',Tenant::where('name','Legacy')->firstOrFail()->reference);
        Carbon::setTestNow('2026-11-26 10:00:00');
        $this->assertSame('SPPM2026-11-26-0046',Tenant::create(['name'=>'After migration','status'=>'active'])->reference);
    }

    public function test_read_only_audit_reports_malformed_formatted_references()
    {
        Tenant::create(['reference'=>'LEGACY','name'=>'Legacy','status'=>'active']);
        Tenant::create(['reference'=>'SPPM2026-11-26-0000','name'=>'Malformed','status'=>'active']);
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('tenants:reference-audit'));
        $this->assertSame(0,DB::table('tenant_reference_sequences')->count());
    }
}
