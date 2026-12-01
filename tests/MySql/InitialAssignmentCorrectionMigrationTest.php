<?php

namespace Tests\MySql;

use App\Models\{BusinessCategory, BusinessCategoryRentalRate, Market, MarketSection, Stall, Tenant, User};
use App\Services\{AssignmentService, InitialAssignmentCorrectionService};
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\Fixtures\ApprovedRentalConfiguration;
use Tests\TestCase;

class InitialAssignmentCorrectionMigrationTest extends TestCase
{
    use ApprovedRentalConfiguration;

    public function test_assessment_indexes_survive_upgrade_rollback_and_partial_retry(): void
    {
        $database = getenv('MARKETHUB_MIGRATION_TEST_DATABASE') ?: '';
        if (!preg_match('/\Amarkethub_migration_test_[a-f0-9]{12}\z/', $database)) {
            $this->markTestSkipped('Set MARKETHUB_MIGRATION_TEST_DATABASE to a newly created disposable schema.');
        }
        $this->assertSame('testing', app()->environment());
        config(['database.connections.correction_test' => array_replace(config('database.connections.mysql'), [
            'url' => null, 'database' => $database,
        ])]);
        DB::setDefaultConnection('correction_test');
        $this->assertSame($database, DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $this->assertSame([], DB::select('SHOW TABLES'), 'Use a newly created empty schema.');

        $migration = 'database/migrations/2026_11_26_000002_add_initial_assignment_corrections.php';
        $legacy = 'rental_assessment_assignment_period_purpose';
        $revised = 'assessment_assignment_period_purpose_revision';
        $paths = array_map(static function ($path) {
            return 'database/migrations/'.basename($path);
        }, glob(database_path('migrations/*.php')));
        $this->artisan('migrate', ['--path' => $paths, '--force' => true])->assertExitCode(0);
        $this->assertSame(['stall_assignment_id', 'period', 'purpose', 'revision'], $this->indexColumns($revised));
        $this->assertSame([], $this->indexColumns($legacy));
        $this->assertTrue(Schema::hasTable('assignment_basis_corrections'));
        $assessmentKeys = $this->foreignKeys('rental_assessments');
        $correctionKeys = $this->foreignKeys('assignment_basis_corrections');
        $this->assertCount(4, $correctionKeys);
        $this->assertContains('rental_assessments_stall_assignment_id_foreign', array_column($assessmentKeys, 'CONSTRAINT_NAME'));

        [$actor, $assignment] = $this->createFictionalAssignment();
        $initial = $assignment->agreement->assessment;
        $this->assertSame('6300.00', $initial->total_monthly_rental_cusa);
        $this->artisan('migrate:rollback', ['--path' => [$migration], '--step' => 1, '--force' => true])->assertExitCode(0);
        $this->assertSame(['stall_assignment_id', 'period', 'purpose'], $this->indexColumns($legacy));
        $this->assertSame([], $this->indexColumns($revised));
        $this->assertEquals($assessmentKeys, $this->foreignKeys('rental_assessments'));
        $this->assertFalse(Schema::hasColumn('rental_assessments', 'revision'));
        $this->assertFalse(Schema::hasTable('assignment_basis_corrections'));
        $this->assertSame($initial->id, $assignment->agreement->fresh()->rental_assessment_id);

        // MySQL persisted this column before failing to drop the old supporting index.
        Schema::table('rental_assessments', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
        });
        $this->artisan('migrate', ['--path' => [$migration], '--force' => true])->assertExitCode(0);
        $this->assertSame(['stall_assignment_id', 'period', 'purpose', 'revision'], $this->indexColumns($revised));
        $this->assertSame([], $this->indexColumns($legacy));
        $this->assertEquals($assessmentKeys, $this->foreignKeys('rental_assessments'));
        $this->assertEquals($correctionKeys, $this->foreignKeys('assignment_basis_corrections'));

        // Resume the later partial state where the table exists and some FKs committed.
        Schema::table('assignment_basis_corrections', function (Blueprint $table) {
            $table->dropForeign(['actor_id']);
        });
        (new \AddInitialAssignmentCorrections())->up();
        $this->assertEquals($correctionKeys, $this->foreignKeys('assignment_basis_corrections'));
        $this->assertEquals($assessmentKeys, $this->foreignKeys('rental_assessments'));
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);

        $category = BusinessCategory::create(['code'=>'CORRECTION-TEST', 'name'=>'Fictional replacement category']);
        BusinessCategoryRentalRate::create([
            'business_category_id'=>$category->id, 'minimum_rate'=>'30.00', 'maximum_rate'=>'35.00',
            'status'=>'approved', 'effective_from'=>'2020-01-01', 'reference_document'=>'FICTIONAL',
            'created_by'=>$actor->id, 'approved_by'=>$actor->id, 'approved_at'=>now(),
        ]);
        $assignment->business->update(['business_category_id'=>$category->id]);
        $service = app(InitialAssignmentCorrectionService::class);
        $review = $service->preview($actor, $assignment);
        $replacement = $service->apply($actor, $assignment, [
            'fingerprint'=>$review['fingerprint'], 'confirmed'=>1, 'reason'=>'Fictional reviewed category correction',
        ]);
        $this->assertSame(1, $replacement->revision);
        $this->assertSame('9300.00', $replacement->total_monthly_rental_cusa);
        $this->assertSame('6300.00', $initial->fresh()->total_monthly_rental_cusa);
        $this->assertSame($replacement->id, $assignment->agreement->fresh()->rental_assessment_id);
        $this->assertDatabaseHas('assignment_basis_corrections', [
            'old_assessment_id'=>$initial->id, 'new_assessment_id'=>$replacement->id,
        ]);
        $this->expectExceptionMessage('Retain assessment corrections and their history');
        (new \AddInitialAssignmentCorrections())->down();
    }

    private function createFictionalAssignment(): array
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'billing.fixed_day_enabled' => false]);
        $this->seed(RoleSeeder::class);
        $actor = User::create(['name'=>'Fictional reviewer', 'email'=>'correction@example.test',
            'password'=>bcrypt(bin2hex(random_bytes(24))), 'active'=>true]);
        $actor->assignRole('Super Administrator');
        $market = Market::create(['code'=>'TEST', 'name'=>'Fictional market', 'status'=>'active']);
        $section = MarketSection::create(['market_id'=>$market->id, 'code'=>'A', 'name'=>'Section', 'status'=>'active']);
        $stall = Stall::create([
            'market_id'=>$market->id, 'market_section_id'=>$section->id, 'code'=>'A-001',
            'classification'=>'standard', 'area'=>'10.00', 'location_type'=>'inner', 'status'=>'vacant',
        ]);
        $tenant = Tenant::create(['reference'=>'TEST', 'name'=>'Fictional tenant', 'status'=>'active']);
        $business = $this->businessWithApprovedRental($actor, $tenant, $market->id);
        $assignment = app(AssignmentService::class)->assign($actor, [
            'tenant_id'=>$tenant->id, 'stall_id'=>$stall->id, 'business_id'=>$business->id,
            'start_date'=>'2020-01-01', 'agreement_reference'=>'FICTIONAL-AGREEMENT',
        ]);
        return [$actor, $assignment];
    }

    private function indexColumns(string $index): array
    {
        return array_column(DB::select(
            "SELECT COLUMN_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rental_assessments'
             AND INDEX_NAME = ? AND NON_UNIQUE = 0 ORDER BY SEQ_IN_INDEX",
            [$index]
        ), 'COLUMN_NAME');
    }

    private function foreignKeys(string $table): array
    {
        return DB::select(
            'SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME, UPDATE_RULE, DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY CONSTRAINT_NAME',
            [$table]
        );
    }
}
