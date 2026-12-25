<?php
namespace Tests\Feature;
use Tests\TestCase;
use Tests\Fixtures\ApprovedRentalConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Storage, Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\{
    User,
    Market,
    MarketSection,
    Stall,
    Tenant,
    StallAssignment,
    RentalRate,
    RentalAgreement,
    ContractTemplate,
    LeaseContract,
};
use App\Services\{AssignmentService, LeaseContractService, ContractTemplateService, TenantDataService};
use Database\Seeders\RoleSeeder;
class LeaseContractWorkflowTest extends TestCase
{
    use RefreshDatabase, ApprovedRentalConfiguration;

    public function test_terminate_button_names_the_action_it_submits(): void
    {
        $contract = app(LeaseContractService::class)->create($this->admin, $this->input());
        $html = $this->actingAs($this->admin)->get(route('contracts.show', $contract))->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<button[^>]*data-confirm="Terminate this contract and retain its history\?"[^>]*formaction="[^\"]+\/terminate"[^>]*>Terminate contract<\/button>/',
            $html,
        );
    }
    private $admin;
    private $assignment;
    private $template;
    private $folder;
    private $workingRoot;
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::create([
            "name" => "Synthetic reviewer",
            "email" => "lease@example.test",
            "password" => Hash::make(Str::random(40)),
            "active" => true,
        ]);
        $this->admin->assignRole("Super Administrator");
        $m = Market::create(["code" => "TEST", "name" => "Synthetic market", "status" => "active"]);
        $s = MarketSection::create([
            "market_id" => $m->id,
            "code" => "A",
            "name" => "Section",
            "status" => "active",
        ]);
        $stall = Stall::create([
            "market_id" => $m->id,
            "market_section_id" => $s->id,
            "code" => "A-001",
            "classification" => "test",
            "area" => "10.00",
            "location_type" => "inner",
            "status" => "vacant",
        ]);
        $t = Tenant::create([
            "reference" => "T-SYNTHETIC",
            "name" => "SYNTHETIC, PERSON, A.",
            "last_name" => "Synthetic",
            "first_name" => "Person",
            "middle_initial" => "A.",
            "civil_status" => "Single",
            "gender" => "Female",
            "citizenship" => "Filipino",
            "address" => "Fictional test address",
            "phone" => "09000000000",
            "government_id_type" => "Synthetic ID",
            "government_id_number" => "TEST-PRIVATE-ID",
            "government_id_date_issued" => "2025-01-01",
            "government_id_place_issued" => "Synthetic City",
            "status" => "active",
        ]);
        $business = $this->businessWithApprovedRental($this->admin, $t, $m->id);
        $this->assignment = app(AssignmentService::class)->assign($this->admin, [
            "tenant_id" => $t->id,
            "stall_id" => $stall->id,
            "business_id" => $business->id,
            "start_date" => "2020-01-01",
            "agreement_reference" => "SYNTHETIC-LEASE-AGREEMENT",
        ]);
        $this->folder = "private/contract-testing/" . Str::uuid();
        $this->workingRoot = $this->folder.'/working';
        Storage::makeDirectory($this->folder);
        $path = $this->folder . "/template.docx";
        $source = storage_path(
            "app/private/references/v04_San_Pedro_Public_Market_Lease_Template.docx",
        );
        app(ContractTemplateService::class)->prepare($source, storage_path("app/" . $path));
        $this->template = ContractTemplate::create([
            "name" => "Synthetic template review",
            "version" => (string) Str::uuid(),
            "path" => $path,
            "source_checksum" => hash_file("sha256", $source),
            "checksum" => hash_file("sha256", storage_path("app/" . $path)),
            "approved" => true,
            "effective_date" => "2020-01-01",
            "created_by" => $this->admin->id,
            "approved_by" => $this->admin->id,
        ]);
        config([
            "lease.numbering_approval" => "SYNTHETIC-NUMBER-POLICY",
            "lease.rental_policy_approval" => "SYNTHETIC-RENTAL-POLICY",
            "contracts.pdf_executable" => null,
            "contracts.working_copy_root" => $this->workingRoot,
        ]);
    }
    protected function tearDown(): void
    {
        if ($this->app) {
            foreach (LeaseContract::all() as $c) {
                if ($c->docx_path) {
                    Storage::deleteDirectory(dirname($c->docx_path));
                }
                if ($c->signed_path) {
                    Storage::delete($c->signed_path);
                }
            }
            Storage::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }
    private function input()
    {
        return [
            "stall_assignment_id" => $this->assignment->id,
            "contract_template_id" => $this->template->id,
            "start_date" => today()->startOfMonth()->toDateString(),
            "end_date" => today()->addMonths(3)->toDateString(),
            "execution_date" => today()->toDateString(),
            "submission_key" => (string) Str::uuid(),
        ];
    }

    public function test_pdf_preview_retries_the_exact_generated_docx_and_reuses_the_pair(): void
    {
        $converter = \Mockery::mock(\App\Services\ContractPdfConversionService::class)->makePartial();
        $this->instance(\App\Services\ContractPdfConversionService::class, $converter);
        $hash = null;
        $converter->shouldReceive('convert')->once()->ordered()->andReturnUsing(function ($docx) use (&$hash) {
            $hash = hash_file('sha256', $docx);
            return null;
        });
        $converter->shouldReceive('convert')->once()->ordered()->andReturnUsing(function ($docx, $directory) use (&$hash) {
            $this->assertSame($hash, hash_file('sha256', $docx));
            $pdf = $directory.'/contract-'.str_repeat('a', 32).'.pdf';
            file_put_contents($pdf, '%PDF-1.7 synthetic converter response');
            return $pdf;
        });
        $input = ['assignment_id'=>$this->assignment->id, 'generation_key'=>(string) Str::uuid()];
        $this->actingAs($this->admin);
        $result = $this->postJson(route('contracts.store'), $input)->assertCreated()
            ->assertJsonPath('previewUrl', null)->json();
        $download = $this->get($result['downloadUrl'])->assertOk()
            ->assertDownload('Lease_Contract_T-SYNTHETIC_A-001_'.$this->assignment->id.'.docx');
        $this->assertSame($hash, hash_file('sha256', $download->baseResponse->getFile()->getPathname()));
        $this->assignment->tenant->update(['address'=>'Changed after generation']);
        $retry = $this->postJson($result['retryUrl'])->assertOk()->json();
        $preview = $this->get($retry['previewUrl'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->get($retry['previewUrl'])->assertOk();
        $this->postJson(route('contracts.store'), $input)->assertCreated()
            ->assertJsonPath('previewUrl', $retry['previewUrl']);
        $this->postJson(route('contracts.store'), $input + ['start_date'=>'2026-12-03'])->assertStatus(409);
        $this->assertDatabaseCount('lease_contracts', 0);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'contract.working_copy.generated')->count());

        $other = User::create(['name'=>'Other synthetic operator','email'=>'other-preview@example.test',
            'password'=>'unused','active'=>true]);
        $other->assignRole('Super Administrator');
        $this->flushSession();
        $this->actingAs($other)->get($retry['previewUrl'])->assertNotFound();
        $this->get($result['downloadUrl'])->assertNotFound();
        $this->postJson($result['retryUrl'])->assertNotFound();
    }

    public function test_historical_preview_uses_the_preserved_docx_without_updating_the_contract(): void
    {
        $service = app(LeaseContractService::class);
        $contract = $service->create($this->admin, $this->input());
        $contract = $service->generate($this->admin, $contract, ['lessor_name'=>'HON. ART JOSEPH FRANCIS MERCADO']);
        $before = $contract->fresh()->getRawOriginal();
        $this->assertNull($contract->pdf_path);
        $this->actingAs($this->admin)->post(route('contracts.preview.prepare', $contract))
            ->assertStatus(503)->assertSee('The original DOCX is still available.');

        $converter = \Mockery::mock(\App\Services\ContractPdfConversionService::class)->makePartial();
        $converter->shouldReceive('convert')->once()->andReturnUsing(function ($docx, $directory) use ($contract) {
            $this->assertSame($contract->docx_checksum, hash_file('sha256', $docx));
            $pdf = $directory.'/converted.pdf';
            file_put_contents($pdf, '%PDF-1.7 fictional historical fixture');
            return $pdf;
        });
        $this->instance(\App\Services\ContractPdfConversionService::class, $converter);
        $this->assignment->tenant->update(['address'=>'Current address changed after the contract']);
        $view = route('contracts.preview', $contract);
        $this->post(route('contracts.preview.prepare', $contract))->assertRedirect($view);
        $this->post(route('contracts.preview.prepare', $contract))->assertRedirect($view);
        $this->get($view)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('contracts.show', $contract))->assertOk()->assertSee('View PDF')->assertSee('Download DOCX');
        $this->assertSame($before, $contract->fresh()->getRawOriginal());
        $this->assertDatabaseCount('lease_contracts', 1);
    }

    public function test_parallel_request_for_the_same_lease_version_uses_one_document_lock(): void
    {
        $id = (string) Str::uuid();
        $input = ['assignment_id'=>$this->assignment->id, 'generation_key'=>$id];
        $this->actingAs($this->admin);
        \App\Services\ContractPdfConversionService::synchronized($id, function () use ($input) {
            $this->postJson(route('contracts.store'), $input)->assertStatus(409);
        });
        $this->postJson(route('contracts.store'), $input)->assertCreated();
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'contract.working_copy.generated')->count());
    }

    private function workingDocx(array $input): string
    {
        $document = $this->postJson(route('contracts.store'), $input)->assertCreated()->json();
        $response = $this->get($document['downloadUrl'])->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        return file_get_contents($response->baseResponse->getFile()->getPathname());
    }
    public function test_main_generator_uses_no_template_record_or_assessment_for_an_inactive_assignment(): void
    {
        ContractTemplate::query()->delete();
        RentalAgreement::where('stall_assignment_id',$this->assignment->id)->delete();
        \Illuminate\Support\Facades\DB::table('stall_assignments')->where('id',$this->assignment->id)
            ->update(['status'=>'ended','active_stall_id'=>null]);
        $manager = User::create(['name'=>'Fictional generator','email'=>'generator-only@example.test',
            'password'=>'unused','active'=>true]);
        $manager->assignRole('Market Administrator');
        $this->assertFalse($manager->can('contract_templates.manage'));
        $input = ['assignment_id'=>$this->assignment->id];

        $this->actingAs($manager)->get(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertSee('Lease Contract Details')->assertSee('Generate Lease Contract')
            ->assertDontSee('Approved template version');
        $this->assertStringStartsWith('PK',$this->workingDocx($input));
        $this->assertDatabaseCount('lease_contracts',0);
        $this->assertDatabaseCount('contract_templates',0);
        $this->assertDatabaseHas('stall_assignments',['id'=>$this->assignment->id,'status'=>'ended']);
    }

    public function test_main_generator_accepts_a_processable_replacement_and_uses_saved_rent_without_rechecking_approval(): void
    {
        $source = config('contracts.source_path');
        $replacement = storage_path('app/'.$this->folder.'/replacement.docx');
        copy($source,$replacement);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($replacement));
        $this->assertTrue($zip->setArchiveComment('Fictional compatible replacement'));
        $this->assertTrue($zip->close());
        $this->assertNotSame(hash_file('sha256',$source),hash_file('sha256',$replacement));
        config(['contracts.source_path'=>$replacement]);

        $assessment = $this->assignment->agreement->assessment;
        \Illuminate\Support\Facades\DB::table('rental_policies')->where('id',$assessment->rental_policy_id)
            ->update(['status'=>'draft']);
        $this->actingAs($this->admin)->get(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertSee('PHP 6000.00');
        $this->getJson(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertJsonPath('details.rent.value','PHP 6000.00')->assertDontSee('TEST-PRIVATE-ID');
        $this->assertStringStartsWith('PK',$this->workingDocx(['assignment_id'=>$this->assignment->id]));
        $this->assertDatabaseHas('audit_logs',['action'=>'contract.working_copy.generated']);
        $this->assertDatabaseHas('rental_policies',['id'=>$assessment->rental_policy_id,'status'=>'draft']);
        $this->assertDatabaseCount('lease_contracts',0);
    }

    public function test_main_generator_rejects_a_docx_with_shifted_identity_fields(): void
    {
        $source = config('contracts.source_path');
        $replacement = storage_path('app/'.$this->folder.'/shifted.docx');
        copy($source,$replacement);
        $xml = app(ContractTemplateService::class)->readDocument($source);
        $position = 0;
        $changed = preg_replace_callback('/<w:p\b[^>]*?(?:\/>|>.*?<\/w:p>)/s', static function ($match) use (&$position) {
            $index = $position++;
            return $index === 7 ? '<w:p/>'.$match[0] : ($index === 43 ? '' : $match[0]);
        },$xml);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($replacement));
        $this->assertTrue($zip->addFromString('word/document.xml',$changed));
        $this->assertTrue($zip->close());
        config(['contracts.source_path'=>$replacement]);
        $this->actingAs($this->admin)->postJson(route('contracts.store'),['tenant_id'=>$this->assignment->tenant_id])
            ->assertStatus(503);
        $this->assertDatabaseCount('lease_contracts',0);
    }
    public function test_optional_assignment_goods_do_not_bypass_contract_requirements()
    {
        $this->assignment->business->update(['permitted_goods'=>null]);
        $this->assignment = app(AssignmentService::class)->transfer($this->admin, $this->assignment, [
            'stall_id'=>$this->assignment->stall_id,'business_id'=>$this->assignment->business_id,
            'start_date'=>today()->startOfMonth()->toDateString(),'reason'=>'Fictional renewal with optional goods',
        ]);
        $this->assertNull($this->assignment->agreement->assessment->snapshot['business']['permitted_goods']);
        try {
            app(LeaseContractService::class)->create($this->admin,$this->input());
            $this->fail('An assignment without verified goods cannot create a legal contract.');
        } catch (ValidationException $exception) {
            $this->assertSame('Verified permitted goods or services must contain 1 to 180 characters. Review and Update Assignment Details before the first lease draft; an existing contract requires authorized amendment or renewal.',
                $exception->errors()['contract'][0]);
        }
        $this->assertSame(0,LeaseContract::count());
    }

    public function test_v04_generates_from_a_private_approved_copy_and_retains_v02_history()
    {
        $source = config('contracts.source_path');
        $this->assertSame('v04_San_Pedro_Public_Market_Lease_Template.docx', basename($source));
        $originalHash = hash_file('sha256', $source);
        $path = $this->folder.'/v04-working.docx';
        $meta = app(ContractTemplateService::class)->prepare($source, storage_path('app/'.$path));
        $this->assertSame(ContractTemplateService::V04_SHA256, $meta['source_checksum']);
        $this->assertContains('stall_location', $meta['placeholders']);
        $this->assertContains('monthly_rental', $meta['placeholders']);
        $template = ContractTemplate::create([
            'name'=>'Fictional v04 review', 'version'=>'v04-test', 'path'=>$path,
            'source_checksum'=>$meta['source_checksum'], 'checksum'=>$meta['checksum'],
            'approved'=>true, 'effective_date'=>'2020-01-01', 'created_by'=>$this->admin->id,
            'approved_by'=>$this->admin->id, 'approved_at'=>now(),
            'approval_reference'=>'SYNTHETIC ONLY',
        ]);
        $this->actingAs($this->admin)->get(route('contracts.create'))->assertOk()
            ->assertDontSee('v04-test');
        $contract = app(LeaseContractService::class)->create($this->admin,
            array_replace($this->input(), ['contract_template_id'=>$template->id]));
        $ready = app(LeaseContractService::class)->generate($this->admin,$contract,
            ['lessor_name'=>'HON. ART JOSEPH FRANCIS MERCADO']);
        $xml = app(ContractTemplateService::class)->readDocument(storage_path('app/'.$ready->docx_path));
        $this->assertStringContainsString($ready->control_number,$xml);
        $this->assertSame(2, substr_count($xml,$ready->control_number));
        $this->assertStringContainsString(' (INNER/CORNER)',$xml);
        $this->assertStringContainsString(': Inner</w:t>',$xml);
        $this->assertStringContainsString('SECTION 24. DISPUTE RESOLUTION AND VENUE',$xml);
        $this->assertStringNotContainsString('${',$xml);
        $this->assertSame($originalHash,hash_file('sha256',$source));
        $this->assertSame(ContractTemplateService::V04_SHA256,$this->template->source_checksum);
        $legacySource = storage_path('app/private/references/v02_San_Pedro_Public_Market_Lease_Template.docx');
        $legacyPrepared = storage_path('app/'.$this->folder.'/v02-working.docx');
        $legacyMeta = app(ContractTemplateService::class)->prepare($legacySource,$legacyPrepared);
        $this->assertSame(ContractTemplateService::SOURCE_SHA256,$legacyMeta['source_checksum']);
        $legacyRendered = storage_path('app/'.$this->folder.'/v02-historical.docx');
        app(\App\Services\ContractGenerationService::class)->render($legacyPrepared,$ready->snapshot,$legacyRendered);
        $this->assertStringContainsString($ready->control_number,
            app(ContractTemplateService::class)->readDocument($legacyRendered));
        $legacyTemplate = ContractTemplate::create([
            'name'=>'Historical v02', 'version'=>'v02-history-test',
            'path'=>$this->folder.'/v02-working.docx', 'source_checksum'=>$legacyMeta['source_checksum'],
            'checksum'=>$legacyMeta['checksum'], 'created_by'=>$this->admin->id,
        ]);
        $this->actingAs($this->admin)->get(route('contracts.create'))->assertOk()
            ->assertDontSee('v02-history-test');
        try {
            app(LeaseContractService::class)->create($this->admin,
                array_replace($this->input(), ['contract_template_id'=>$legacyTemplate->id]));
            $this->fail('A new draft selected the historical v02 template.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('contract', $exception->errors());
        }
        $sample = base_path('.qa/v04/sample-contract-synthetic.docx');
        if (!is_dir(dirname($sample))) {
            mkdir(dirname($sample),0775,true);
        }
        $this->assertTrue(copy(storage_path('app/'.$ready->docx_path),$sample));
    }

    private function ready()
    {
        $c = app(LeaseContractService::class)->create($this->admin, $this->input());
        return app(LeaseContractService::class)->generate($this->admin, $c, [
            "lessor_name" => "HON. ART JOSEPH FRANCIS MERCADO",
        ]);
    }

    private function rentalRequest($daily, $start, $end = null)
    {
        $actor = User::firstOrCreate(['email' => 'financial-request@example.test'], ['name' => 'Synthetic requester',
            'password' => 'unused', 'active' => true]);
        $actor->assignRole('Market Staff');
        $service = app(\App\Services\RentalOverrideService::class);
        $r = $service->saveDraft($actor, $this->assignment, ['submission_key' => (string) Str::uuid(),
            'override_type' => 'daily_amount', 'override_daily_amount' => $daily, 'effective_from' => $start,
            'effective_until' => $end, 'reason' => 'Synthetic contract rental terms']);
        return $service->submit($actor, $r);
    }

    private function approveRental($r)
    {
        return app(\App\Services\RentalOverrideService::class)->approve($this->admin, $r, \App\Services\RentalOverrideService::fingerprint($r));
    }

    public function test_contract_term_cannot_straddle_approved_rental_boundaries()
    {
        $start = today()->startOfMonth()->addMonth();
        $this->approveRental($this->rentalRequest('210.00', $start->toDateString(), $start->copy()->endOfMonth()->toDateString()));
        $this->expectException(ValidationException::class);
        app(LeaseContractService::class)->create($this->admin, $this->input());
    }

    public function test_inconsistent_direct_daily_blocks_generation_and_issuance()
    {
        $start = today()->startOfMonth()->addMonth();
        $this->approveRental($this->rentalRequest('210.01', $start->toDateString()));
        $s = app(LeaseContractService::class);
        $c = $s->create($this->admin, array_replace($this->input(), ['start_date' => $start->toDateString()]));
        $this->assertFalse($c->assessment->contract_rate_consistent);
        $this->assertSame('210.01', $c->daily_rental);
        try {
            $s->generate($this->admin, $c, ['lessor_name' => 'HON. ART JOSEPH FRANCIS MERCADO']);
            $this->fail('Generated a contradictory two-decimal rate.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('two-decimal', $e->errors()['contract'][0]);
        }
        $this->assertNull($c->fresh()->docx_path);
        // A ready record simulates an imported draft awaiting issuance; the issue endpoint must recheck.
        $c->update(['status' => 'ready', 'approved_at' => now(), 'approved_by' => $this->admin->id]);
        try {
            $s->transition($this->admin, $c, 'issue');
            $this->fail('Issued inconsistent financial terms.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('two-decimal', $e->errors()['contract'][0]);
        }
        $this->assertSame('ready', $c->fresh()->status);
    }

    public function test_issued_contract_blocks_approval_inside_term_and_retains_original_file()
    {
        $s = app(LeaseContractService::class);
        $c = $this->ready();
        $s->transition($this->admin, $c, 'approve', ['visual_review_confirmed' => '1', 'visual_review_reference' => 'SYNTHETIC']);
        $issued = $s->transition($this->admin, $c, 'issue');
        $hash = hash_file('sha256', $s->privatePath($issued->docx_path));
        $snapshot = $issued->getRawOriginal('snapshot');
        $request = $this->rentalRequest('210.00', today()->startOfMonth()->addMonth()->toDateString());
        try {
            $this->approveRental($request);
            $this->fail('Repriced part of an issued contract.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('contract', $e->errors());
        }
        $this->assertSame($snapshot, $issued->fresh()->getRawOriginal('snapshot'));
        $this->assertSame($hash, hash_file('sha256', $s->privatePath($issued->docx_path)));
        $this->assertSame('issued', $issued->fresh()->status);
    }

    public function test_retirement_respects_frozen_contract_term_after_assignment_closes()
    {
        $start = today()->startOfMonth()->addMonth();
        $end = $start->copy()->addMonths(3)->endOfMonth();
        $this->approveRental($this->rentalRequest('210.00', $start->toDateString()));
        $contract = app(LeaseContractService::class)->create($this->admin, array_replace($this->input(),
            ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()]));
        app(AssignmentService::class)->end($this->admin, $this->assignment, today()->toDateString(), 'Synthetic closure');
        $policy = \App\Models\RentalPolicy::firstOrFail();
        $revision = app(\App\Services\BusinessCategoryService::class);
        try {
            $revision->retire($this->admin, $policy, ['effective_until' => $start->copy()->endOfMonth()->toDateString(), 'reason' => 'Synthetic closure']);
            $this->fail('A frozen lease term still extends past this date.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('effective_until', $e->errors());
        }
        $revision->retire($this->admin, $policy, ['effective_until' => $end->toDateString(), 'reason' => 'Synthetic closure']);
        $this->assertSame('210.00', $contract->fresh()->daily_rental);
    }

    public function test_profile_lease_preparation_retains_tenant_scope_and_rejects_another_assignment()
    {
        $otherTenant = Tenant::create(['reference'=>'OTHER-SCOPE','name'=>'Other synthetic tenant','status'=>'active']);
        $otherBusiness = $this->assignment->business->replicate()->fill(['tenant_id'=>$otherTenant->id]);
        $otherBusiness->save();
        $otherStall = $this->assignment->stall->replicate()->fill(['code'=>'OTHER-SCOPE-STALL','status'=>'vacant']);
        $otherStall->save();
        $otherAssignment = app(AssignmentService::class)->assign($this->admin,[
            'tenant_id'=>$otherTenant->id,'business_id'=>$otherBusiness->id,'stall_id'=>$otherStall->id,
            'start_date'=>today()->startOfMonth()->toDateString(),'agreement_reference'=>'OTHER-SCOPE-AG',
        ]);
        $this->actingAs($this->admin)->get('/contracts/create?tenant_id='.$this->assignment->tenant_id)
            ->assertOk()->assertSee($this->assignment->stall->code)->assertDontSee('OTHER-SCOPE-STALL');
        $this->post('/contracts',[
            'tenant_id'=>$this->assignment->tenant_id,'assignment_id'=>$otherAssignment->id,
        ])->assertSessionHasErrors('assignment_id');
        $this->assertDatabaseCount('lease_contracts',0);
    }

    public function test_lease_registry_status_filters_apply_to_the_page_and_export()
    {
        $service = app(LeaseContractService::class);
        $void = $service->create($this->admin,$this->input());
        $service->transition($this->admin,$void,'void',['reason'=>'Synthetic cancellation']);
        $draft = $service->create($this->admin,$this->input());
        $this->actingAs($this->admin)->get('/reports/lease-contract-registry?status=void')->assertOk()
            ->assertSee($void->control_number)->assertDontSee($draft->control_number);
        $csv = $this->get('/reports/lease-contract-registry?status=void&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString($void->control_number,$csv);
        $this->assertStringNotContainsString($draft->control_number,$csv);
        $this->get('/reports/lease-contract-registry?status=ready')->assertOk();
    }
    public function test_legacy_assignment_uses_the_saved_monthly_rent()
    {
        $stall = $this->assignment->stall->replicate()->fill(["code" => "LEGACY"]);
        $stall->save();
        $assignment = StallAssignment::create([
            "tenant_id" => $this->assignment->tenant_id, "stall_id" => $stall->id,
            "active_stall_id" => $stall->id, "start_date" => "2020-01-01",
            "status" => "active", "authorized_by" => $this->admin->id,
        ]);
        $rate = RentalRate::create([
            "market_id" => $stall->market_id, "classification" => $stall->classification,
            "amount" => "2500.00", "effective_from" => "2020-01-01", "approval_reference" => "TEST",
        ]);
        RentalAgreement::create([
            "stall_assignment_id" => $assignment->id, "rental_rate_id" => $rate->id,
            "monthly_amount" => "2500.00", "reference" => "LEGACY", "start_date" => "2020-01-01",
        ]);
        $this->actingAs($this->admin)->get(route('contracts.create',['assignment_id'=>$assignment->id]))
            ->assertOk()->assertSee('PHP 2500.00');
        $this->assertStringStartsWith('PK',$this->workingDocx(['assignment_id'=>$assignment->id]));
        $this->assertDatabaseCount("lease_contracts", 0);
    }

    public function test_changed_trade_details_and_submitted_rent_do_not_gate_the_generator()
    {
        $this->assignment->business->update(["permitted_goods" => "Changed goods"]);
        $input = ['assignment_id'=>$this->assignment->id, 'rental_rate_sqm'=>'1.00'];
        $this->actingAs($this->admin)->get(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertSee('Business details differ from the saved rental assessment');
        $this->assertStringStartsWith('PK',$this->workingDocx($input));
        $this->assertSame('6000.00',$this->assignment->agreement->assessment->monthly_rental);
        $this->assertDatabaseCount("lease_contracts", 0);
    }

    public function test_first_lease_can_follow_a_reviewed_assignment_correction_without_rewriting_initial_assessment()
    {
        $initial = $this->assignment->agreement->assessment;
        $this->assignment->business->update(['permitted_goods'=>'Corrected fictional goods']);
        $review = app(\App\Services\InitialAssignmentCorrectionService::class)
            ->preview($this->admin, $this->assignment);
        $this->assertSame('Synthetic permitted goods', $review['changes']['permitted_goods']['original']);
        $this->assertSame('Corrected fictional goods', $review['changes']['permitted_goods']['current']);
        $corrected = app(\App\Services\InitialAssignmentCorrectionService::class)
            ->apply($this->admin, $this->assignment, [
                'fingerprint'=>$review['fingerprint'], 'confirmed'=>1,
                'reason'=>'Corrected fictional trade details before first lease',
            ]);
        $this->assertNotSame($initial->id, $corrected->id);
        $this->assertSame('Synthetic permitted goods', $initial->fresh()->snapshot['business']['permitted_goods']);
        $this->assertSame($corrected->id, $this->assignment->agreement->fresh()->rental_assessment_id);
        $contract = app(LeaseContractService::class)->create($this->admin, $this->input());
        $this->assertSame('Corrected fictional goods', $contract->permitted_goods);
        $this->assertSame(1, \App\Models\AssignmentBasisCorrection::count());
        try {
            app(\App\Services\InitialAssignmentCorrectionService::class)->apply($this->admin,$this->assignment,[
                'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Duplicate fictional confirmation',
            ]);
            $this->fail('A repeated correction created another assessment.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors()['assignment']);
        }
        $this->assertDatabaseCount('assignment_basis_corrections',1);
    }

    public function test_blank_and_null_business_values_do_not_trigger_a_false_change()
    {
        $this->assignment->business->update(['permit_reference'=>'', 'registration_reference'=>'  ']);
        $contract = app(LeaseContractService::class)->create($this->admin, $this->input());
        $this->assertSame(0,$contract->assessment->revision);
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_administrative_reference_update_does_not_force_first_lease_reassessment()
    {
        $this->assignment->business->update([
            'permit_reference'=>'FICTIONAL-PERMIT-2',
            'registration_reference'=>'FICTIONAL-REGISTRATION-2',
        ]);
        $contract = app(LeaseContractService::class)->create($this->admin,$this->input());
        $this->assertSame('Synthetic permitted goods',$contract->permitted_goods);
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_administrative_reference_only_edit_cannot_create_a_new_assessment_revision()
    {
        $initialId = $this->assignment->agreement->assessment->id;
        $this->assignment->business->update(['permit_reference'=>'FICTIONAL-PERMIT-2']);
        $this->actingAs($this->admin)->get(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertDontSee('Review and Update Assignment Details');
        try {
            app(\App\Services\InitialAssignmentCorrectionService::class)
                ->preview($this->admin,$this->assignment);
            $this->fail('An administrative-only edit offered a financial reassessment.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('administrative',$exception->errors()['assignment'][0]);
        }
        $this->assertSame($initialId,$this->assignment->agreement->fresh()->rental_assessment_id);
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_stall_area_change_invalidates_a_reviewed_rental_comparison()
    {
        $initialId = $this->assignment->agreement->assessment->id;
        $this->assignment->business->update(['permitted_goods'=>'Revised fictional goods']);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin,$this->assignment);
        $this->assignment->stall->update(['area'=>'11.00']);
        try {
            $service->apply($this->admin,$this->assignment,[
                'fingerprint'=>$review['fingerprint'],'confirmed'=>1,
                'reason'=>'Fictional trade correction after stall measurement',
            ]);
            $this->fail('A stale rental comparison was accepted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Reload',$exception->errors()['assignment'][0]);
        }
        $this->assertEquals($initialId,$this->assignment->agreement->fresh()->rental_assessment_id);
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_sparse_tenant_can_generate_an_unissued_working_copy_without_dates_or_rent()
    {
        $tenant = $this->assignment->tenant;
        $tenant->update([
            'address'=>null, 'phone'=>null, 'government_id_type'=>null,
            'government_id_number'=>null, 'civil_status'=>null,
        ]);
        $service = app(\App\Services\ContractWorkingCopyService::class);
        $input = ['tenant_id'=>$tenant->id];
        $review = $service->inspect($this->admin,$input);
        $this->assertContains('Tenant residential address',$review['warnings']);
        $this->assertContains('Stall assignment',$review['warnings']);
        $this->assertContains('Monthly rental amount',$review['warnings']);
        $this->assertContains('Contract commencement date',$review['warnings']);
        $this->assertNull($review['snapshot']['monthly_rental']);
        $result = $service->generate($this->admin,$input);
        try {
            $this->assertFileExists($result['path']);
            $xml = app(ContractTemplateService::class)->readDocument($result['path']);
            $this->assertStringContainsString('UNISSUED WORKING COPY',$xml);
            $this->assertStringNotContainsString('${',$xml);
            $this->assertStringNotContainsString('NULL',$xml);
            $this->assertDatabaseCount('lease_contracts',0);
            $this->assertDatabaseHas('audit_logs',['action'=>'contract.working_copy.generated',
                'entity_type'=>'Tenant','entity_id'=>$tenant->id]);
        } finally {
            Storage::disk('local')->deleteDirectory($result['directory']);
        }
    }

    public function test_working_copy_uses_selected_assignment_and_regeneration_reads_current_tenant_data()
    {
        $service = app(\App\Services\ContractWorkingCopyService::class);
        $input = ['tenant_id'=>$this->assignment->tenant_id,
            'assignment_id'=>$this->assignment->id,
            'start_date'=>'2026-11-01','end_date'=>'2027-11-30','execution_date'=>'2026-11-01'];
        $first = $service->generate($this->admin,$input);
        try {
            $old = app(ContractTemplateService::class)->readDocument($first['path']);
            $this->assertStringContainsString('Fictional test address',$old);
            $this->assertStringContainsString('A-001',$old);
            $this->assertStringContainsString('6000.00',$old);
            $this->assignment->tenant->update(['address'=>'Updated fictional address']);
            $second = $service->generate($this->admin,$input);
            try {
                $new = app(ContractTemplateService::class)->readDocument($second['path']);
                $this->assertStringContainsString('Updated fictional address',$new);
                $this->assertStringContainsString('Fictional test address',$old);
                $this->assertStringNotContainsString('Updated fictional address',$old);
                $this->assertSame([],$second['warnings']);
                $this->assertDatabaseCount('lease_contracts',0);
            } finally {
                Storage::disk('local')->deleteDirectory($second['directory']);
            }
        } finally {
            Storage::disk('local')->deleteDirectory($first['directory']);
        }
    }

    public function test_working_copy_rejects_cross_tenant_assignment_and_missing_source()
    {
        $other = Tenant::create(['reference'=>'T-OTHER-FICTIONAL','name'=>'Other fictional tenant','status'=>'active']);
        $service = app(\App\Services\ContractWorkingCopyService::class);
        try {
            $service->inspect($this->admin,['tenant_id'=>$other->id,'assignment_id'=>$this->assignment->id]);
            $this->fail('A stall assignment was used for another tenant.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignment_id',$exception->errors());
        }
        config(['contracts.source_path'=>storage_path('app/private/references/missing-v04.docx')]);
        $this->expectException(\RuntimeException::class);
        $service->generate($this->admin,['tenant_id'=>$this->assignment->tenant_id]);
    }

    public function test_working_copy_rejects_changed_source_and_unavailable_pdf_without_creating_a_contract()
    {
        $service = app(\App\Services\ContractWorkingCopyService::class);
        $changedSource = storage_path('app/'.$this->folder.'/changed-source.docx');
        file_put_contents($changedSource, 'Changed fictional source');
        config(['contracts.source_path'=>$changedSource]);
        try {
            $service->generate($this->admin,['tenant_id'=>$this->assignment->tenant_id]);
            $this->fail('A changed source template was accepted.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('DOCX',$exception->getMessage());
        }
        $this->actingAs($this->admin)->postJson(route('contracts.store'),['tenant_id'=>$this->assignment->tenant_id])
            ->assertStatus(503)->assertJson(['message'=>'The lease document could not be prepared. Ask your administrator to check the configured lease template and private storage.']);
        config(['contracts.source_path'=>storage_path('app/private/references/v04_San_Pedro_Public_Market_Lease_Template.docx'),
            'contracts.pdf_executable'=>null]);
        $result = $this->postJson(route('contracts.store'), ['tenant_id'=>$this->assignment->tenant_id])
            ->assertCreated()->assertJsonPath('previewUrl', null)->json();
        $this->get($result['downloadUrl'])->assertOk();
        $this->postJson($result['retryUrl'])->assertOk()->assertJsonPath('previewUrl', null);
        $this->assertDatabaseCount('lease_contracts',0);
    }

    public function test_working_copy_never_chooses_one_of_multiple_stalls_implicitly()
    {
        \Illuminate\Support\Facades\DB::table('rental_policies')
            ->where('market_id',$this->assignment->stall->market_id)
            ->update(['max_concurrent_assignments'=>2]);
        $secondStall = $this->assignment->stall->replicate()->fill(['code'=>'A-002','status'=>'vacant']);
        $secondStall->save();
        $second = app(AssignmentService::class)->assign($this->admin,[
            'stall_id'=>$secondStall->id,'tenant_id'=>$this->assignment->tenant_id,
            'business_id'=>$this->assignment->business_id,'start_date'=>'2020-01-01',
            'concurrent_authorization_reason'=>'Fictional second stall authorization',
        ]);
        $service = app(\App\Services\ContractWorkingCopyService::class);
        $tenantOnly = $service->inspect($this->admin,['tenant_id'=>$this->assignment->tenant_id]);
        $this->assertNull($tenantOnly['snapshot']['stall_code']);
        $this->assertContains('Stall assignment',$tenantOnly['warnings']);
        $selected = $service->inspect($this->admin,[
            'tenant_id'=>$this->assignment->tenant_id,'assignment_id'=>$second->id,
        ]);
        $this->assertSame('A-002',$selected['snapshot']['stall_code']);
        $this->assertNotSame($this->assignment->agreement->assessment->id,
            $selected['assignment']->agreement->assessment->id);
    }

    public function test_fixed_day_assessment_is_not_presented_as_monthly_contract_rent()
    {
        $initial = $this->assignment->agreement->assessment;
        $basis = $initial->basis;
        $basis['billing_cycle'] = 'fixed_days';
        $basis['fixed_billing_days'] = 7;
        \Illuminate\Support\Facades\DB::table('rental_assessments')->where('id',$initial->id)
            ->update(['basis'=>json_encode($basis), 'billing_days'=>7, 'monthly_rental'=>'1400.00']);
        $review = app(\App\Services\ContractWorkingCopyService::class)->inspect($this->admin,[
            'tenant_id'=>$this->assignment->tenant_id,'assignment_id'=>$this->assignment->id,
        ]);
        $this->assertNull($review['snapshot']['monthly_rental']);
        $this->assertSame('1400.00',$review['snapshot']['recorded_period_rental']);
        $this->assertSame('200.00',$review['snapshot']['daily_rental']);
        $output = app(\App\Services\ContractWorkingCopyService::class)->generate($this->admin,[
            'assignment_id'=>$this->assignment->id,
        ]);
        try {
            $xml = app(ContractTemplateService::class)->readDocument($output['path']);
            $this->assertStringContainsString('RECORDED 7-DAY BASE RENT',$xml);
            $this->assertStringContainsString('1400.00',$xml);
            $this->assertStringNotContainsString('TOTAL MONTHLY RENTAL',$xml);
        } finally {
            app(\App\Services\ContractWorkingCopyService::class)->cleanup($output['directory']);
        }
    }

    public function test_working_copy_does_not_print_obsolete_rent_when_approved_override_may_apply()
    {
        $initial = $this->assignment->agreement->assessment;
        \App\Models\RentalOverride::create([
            'stall_assignment_id'=>$this->assignment->id,'initial_assessment_id'=>$initial->id,
            'revision'=>1,'submission_key'=>(string) Str::uuid(),'request_hash'=>str_repeat('a',64),
            'override_type'=>'daily_amount','automatic_rate_per_sqm'=>$initial->rental_rate_sqm,
            'automatic_daily_rental'=>$initial->daily_rental,'proposed_daily_rental'=>'100.00',
            'override_daily_amount'=>'100.00','rental_difference'=>'-100.00',
            'reason'=>'Fictional approved manual rent','effective_from'=>'2026-11-01',
            'status'=>'approved','requested_by'=>$this->admin->id,'updated_by'=>$this->admin->id,
            'approved_by'=>$this->admin->id,'approved_at'=>now(),
        ]);
        $service = app(\App\Services\ContractWorkingCopyService::class);
        $current = $service->inspect($this->admin,['tenant_id'=>$this->assignment->tenant_id,
            'assignment_id'=>$this->assignment->id,'start_date'=>'2026-11-01','end_date'=>'2027-10-31']);
        $this->assertNull($current['snapshot']['monthly_rental']);
        $this->assertContains('Monthly rent for the recorded manual rate is unavailable',$current['warnings']);
        $this->assertSame('100.00',$current['snapshot']['daily_rental']);
        $undated = $service->inspect($this->admin,['tenant_id'=>$this->assignment->tenant_id,
            'assignment_id'=>$this->assignment->id]);
        $this->assertNull($undated['snapshot']['monthly_rental']);
        $this->assertNull($undated['snapshot']['daily_rental']);
        $prior = $service->inspect($this->admin,['tenant_id'=>$this->assignment->tenant_id,
            'assignment_id'=>$this->assignment->id,'start_date'=>'2026-09-01','end_date'=>'2026-10-31']);
        $this->assertSame('6000.00',$prior['snapshot']['monthly_rental']);
    }

    public function test_abandoned_private_working_copies_are_pruned_after_one_day()
    {
        $base = $this->workingRoot.'/';
        $old = $base.Str::uuid();
        $recent = $base.Str::uuid();
        Storage::disk('local')->put($old.'/working-copy.docx','fictional old copy');
        Storage::disk('local')->put($recent.'/working-copy.docx','fictional recent copy');
        $oldPath = storage_path('app/'.$old);
        $this->assertTrue(touch($oldPath,time()-90000));
        try {
            $this->artisan('contracts:prune-working-copies')->assertExitCode(0);
            $this->assertDirectoryDoesNotExist($oldPath);
            $this->assertDirectoryExists(storage_path('app/'.$recent));
        } finally {
            app(\App\Services\ContractWorkingCopyService::class)->cleanup($recent);
        }
    }

    public function test_working_copy_remains_available_before_override_history_schema_is_installed()
    {
        \Illuminate\Support\Facades\Schema::drop('rental_overrides');
        $review = app(\App\Services\ContractWorkingCopyService::class)->inspect($this->admin,[
            'tenant_id'=>$this->assignment->tenant_id,'assignment_id'=>$this->assignment->id,
        ]);
        $this->assertNull($review['snapshot']['monthly_rental']);
        $this->assertContains('Rental override history is unavailable for this assignment',$review['warnings']);
    }

    public function test_working_copy_page_retains_private_output_until_expiry()
    {
        $tenantId = $this->assignment->tenant_id;
        $this->actingAs($this->admin)->get(route('contracts.working-copy',['tenant_id'=>$tenantId]))
            ->assertOk()->assertSee('Incomplete Contract Information')
            ->assertSee('Contract commencement date')
            ->assertSee('Generate Contract')->assertDontSee('Print Contract');
        $response = $this->post(route('contracts.working-copy.download'),[
            'tenant_id'=>$tenantId,
        ])->assertStatus(303);
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Retry PDF preview')->assertSee('Download DOCX');
        $query = parse_url($response->headers->get('Location'), PHP_URL_QUERY);
        parse_str($query, $parameters);
        $record = $this->workingRoot.'/'.$parameters['copy'].'/record.enc';
        $this->assertFileExists(storage_path('app/'.$record));
        touch(storage_path('app/'.$record), time()-86401);
        clearstatcache();
        $this->get(route('contracts.working-copies.download', $parameters['copy']))->assertStatus(410);
        $this->assertDatabaseCount('lease_contracts',0);
    }

    public function test_unreadable_tenant_id_allows_working_copy_but_blocks_formal_generation(): void
    {
        $tenantId = $this->assignment->tenant_id;
        $historical = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
        $ciphertext = $historical->encryptString('Fictional unavailable ID');
        \Illuminate\Support\Facades\DB::table('tenants')->where('id',$tenantId)->update(['government_id_number'=>$ciphertext]);
        $service = app(LeaseContractService::class);
        $contract = $service->create($this->admin,$this->input());

        $this->actingAs($this->admin)->get(route('contracts.working-copy',['tenant_id'=>$tenantId]))
            ->assertOk()->assertSee('Saved government ID number is unavailable')->assertDontSee($ciphertext);
        $this->assertStringStartsWith('PK',$this->workingDocx(['tenant_id'=>$tenantId]));
        try {
            $service->generate($this->admin,$contract,['lessor_name'=>'HON. ART JOSEPH FRANCIS MERCADO']);
            $this->fail('Formal generation accepted an unreadable ID.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('saved government ID number is unavailable',$exception->errors()['contract'][0]);
        }
        $this->assertSame('draft',$contract->fresh()->status);
        $this->assertSame($ciphertext,$this->assignment->tenant->fresh()->getRawOriginal('government_id_number'));
    }

    public function test_unreadable_assessment_is_advisory_for_working_copy_and_blocks_formal_lease(): void
    {
        $service = app(LeaseContractService::class);
        $contract = $service->create($this->admin, $this->input());
        $initial = $this->assignment->agreement->rental_assessment_id;
        $historical = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
        $saved = $historical->encryptString('{"business":{}}');
        \Illuminate\Support\Facades\DB::table('rental_assessments')->whereIn('id', [$initial, $contract->rental_assessment_id])
            ->update(['snapshot'=>$saved]);
        $this->actingAs($this->admin)->get(route('contracts.working-copy',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertSee('Saved assessment business details are unavailable');
        foreach ([
            function () use ($service) { $service->create($this->admin, $this->input()); },
            function () use ($service, $contract) { $service->generate($this->admin, $contract, ['lessor_name'=>'HON. ART JOSEPH FRANCIS MERCADO']); },
        ] as $prepare) {
            try {
                $prepare();
                $this->fail('Formal lease preparation accepted an unreadable assessment.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('saved rental assessment details are unavailable',$exception->errors()['contract'][0]);
            }
        }
        $this->assertSame('draft',$contract->fresh()->status);
    }

    public function test_working_copy_routes_require_generation_and_download_permissions()
    {
        $staff = User::create(['name'=>'Fictional staff','email'=>'working-copy-staff@example.test',
            'password'=>'unused','active'=>true]);
        $staff->assignRole('Market Staff');
        $this->actingAs($staff)->get(route('contracts.working-copy'))->assertForbidden();
        $this->post(route('contracts.working-copy.download'),[
            'tenant_id'=>$this->assignment->tenant_id,'format'=>'docx',
        ])->assertForbidden();
        $this->assertDatabaseCount('lease_contracts',0);
    }

    public function test_literal_zero_goods_is_reported_as_a_value_in_the_change_message()
    {
        $this->assignment->business->update(['permitted_goods'=>'0']);
        try {
            app(LeaseContractService::class)->create($this->admin,$this->input());
            $this->fail('A material goods change was missed.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('“0”',$exception->errors()['contract'][0]);
            $this->assertStringNotContainsString('→ “(blank)”',$exception->errors()['contract'][0]);
        }
    }

    public function test_missing_business_snapshot_can_be_reviewed_and_replaced_without_erasing_original()
    {
        $initial = $this->assignment->agreement->assessment;
        \Illuminate\Support\Facades\DB::table('rental_assessments')->where('id',$initial->id)
            ->update(['snapshot'=>\Illuminate\Support\Facades\Crypt::encryptString('{"tenant":{}}')]);
        $review = app(\App\Services\InitialAssignmentCorrectionService::class)->preview($this->admin,$this->assignment);
        $this->assertArrayHasKey('name',$review['changes']);
        $replacement = app(\App\Services\InitialAssignmentCorrectionService::class)->apply($this->admin,$this->assignment,[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Restore verified fictional business snapshot',
        ]);
        $this->assertSame('Synthetic business',$replacement->snapshot['business']['name']);
        $this->assertSame(1,$replacement->revision);
        $this->assertSame('Synthetic permitted goods',app(LeaseContractService::class)->create($this->admin,$this->input())->permitted_goods);
    }

    public function test_legacy_category_correction_uses_approved_rate_and_retains_old_amount()
    {
        $old = $this->assignment->agreement->assessment;
        $legacyBasis = $old->basis;
        unset($legacyBasis['stall_category_id']);
        \Illuminate\Support\Facades\DB::table('rental_assessments')->where('id', $old->id)->update(['basis' => json_encode($legacyBasis)]);
        $category = \App\Models\BusinessCategory::create(['code'=>'CORRECTED-TEST','name'=>'Corrected fictional category']);
        \App\Models\BusinessCategoryRentalRate::create([
            'business_category_id'=>$category->id,'minimum_rate'=>'30.00','maximum_rate'=>'35.00',
            'status'=>'approved','effective_from'=>'2020-01-01','reference_document'=>'FICTIONAL-NEW-RATE',
            'created_by'=>$this->admin->id,'approved_by'=>$this->admin->id,'approved_at'=>now(),
        ]);
        $this->assignment->business->update(['business_category_id'=>$category->id]);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin,$this->assignment);
        $this->assertSame('30.00',$review['resolved']['rental_rate_sqm']);
        $replacement = $service->apply($this->admin,$this->assignment,[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Verified category correction before first lease',
        ]);
        $this->assertSame('9300.00',(string)$replacement->total_monthly_rental_cusa);
        $this->assertSame('6300.00',(string)$old->fresh()->total_monthly_rental_cusa);
        $this->assertSame('9300.00',(string)$this->assignment->agreement->fresh()->monthly_amount);
        $this->assertSame(1,app(LeaseContractService::class)->create($this->admin,$this->input())->assessment->revision);
        $this->assertSame($replacement->id,$this->assignment->agreement->fresh()->rental_assessment_id);
    }

    public function test_correcting_business_category_preserves_new_stall_based_agreement_amount()
    {
        $oldId = $this->assignment->agreement->assessment->id;
        $category = \App\Models\BusinessCategory::create(['code'=>'DRAFT-CORRECTION','name'=>'Unapproved category']);
        $this->assignment->business->update(['business_category_id'=>$category->id]);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin, $this->assignment);
        $this->assertSame('20.00', $review['resolved']['rental_rate_sqm']);
        $replacement = $service->apply($this->admin, $this->assignment, [
            'fingerprint' => $review['fingerprint'], 'confirmed' => 1, 'reason' => 'Verified training business category',
        ]);
        $this->assertNotSame($oldId, $replacement->id);
        $this->assertSame('6300.00', $replacement->total_monthly_rental_cusa);
        $this->assertEquals($category->id, $replacement->snapshot['business']['business_category_id']);
    }

    public function test_existing_draft_must_be_voided_before_a_new_review_and_old_contract_stays_frozen()
    {
        $draft = app(LeaseContractService::class)->create($this->admin,$this->input());
        $oldAssessment = $draft->assessment;
        $this->assignment->business->update(['permitted_goods'=>'Updated fictional goods']);
        try {
            app(\App\Services\InitialAssignmentCorrectionService::class)->preview($this->admin,$this->assignment);
            $this->fail('An active draft allowed reassessment.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('draft',$exception->errors()['assignment'][0]);
        }
        app(LeaseContractService::class)->transition($this->admin,$draft,'void',['reason'=>'Fictional draft replaced before issuance']);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin,$this->assignment);
        $service->apply($this->admin,$this->assignment,[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Corrected fictional goods after voiding draft',
        ]);
        $replacement = app(LeaseContractService::class)->create($this->admin,$this->input());
        $this->assertSame(1,$replacement->assessment->revision);
        $this->assertSame('void',$draft->fresh()->status);
        $this->assertSame($oldAssessment->id,$draft->fresh()->rental_assessment_id);
        $this->assertSame(0,$oldAssessment->fresh()->revision);
    }

    public function test_approved_contract_history_blocks_correction_even_after_void()
    {
        $draft = app(LeaseContractService::class)->create($this->admin,$this->input());
        \Illuminate\Support\Facades\DB::table('lease_contracts')->where('id',$draft->id)
            ->update(['approved_at'=>now(),'status'=>'void']);
        $this->assignment->business->update(['permitted_goods'=>'Changed after approval']);
        try {
            app(LeaseContractService::class)->create($this->admin,$this->input());
            $this->fail('An approved contract history permitted a new material draft.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('separate legal approval',$exception->errors()['contract'][0]);
            $this->assertStringContainsString('Changed after approval',$exception->errors()['contract'][0]);
        }
        $this->expectException(ValidationException::class);
        app(\App\Services\InitialAssignmentCorrectionService::class)->preview($this->admin,$this->assignment);
    }

    public function test_saved_bill_blocks_initial_basis_correction()
    {
        $bill = app(\App\Services\BillingService::class)->generate($this->admin,$this->assignment,
            today()->format('Y-m'),today()->toDateString());
        $this->assignment->business->update(['permitted_goods'=>'Changed after billing']);
        try {
            app(\App\Services\InitialAssignmentCorrectionService::class)->preview($this->admin,$this->assignment);
            $this->fail('A bill allowed reassessment.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Billing',$exception->errors()['assignment'][0]);
        }
        $this->assertSame('6300.00',(string)$bill->fresh()->amount);
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_stale_confirmation_and_missing_role_cannot_change_assessment()
    {
        $this->assignment->business->update(['permitted_goods'=>'First correction']);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin,$this->assignment);
        $this->assignment->business->update(['permitted_goods'=>'Second correction']);
        try {
            $service->apply($this->admin,$this->assignment,[
                'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Stale fictional comparison',
            ]);
            $this->fail('A stale review was accepted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Reload',$exception->errors()['assignment'][0]);
        }
        $staff = User::create(['name'=>'Fictional staff','email'=>'staff-correction@example.test',
            'password'=>'unused','active'=>true]);
        $staff->assignRole('Market Staff');
        $this->actingAs($staff)->get(route('assignments.correct-initial',$this->assignment))->assertForbidden();
        $this->post(route('assignments.correct-initial.apply',$this->assignment),[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Unauthorized fictional edit',
        ])->assertForbidden();
        $this->assertDatabaseCount('assignment_basis_corrections',0);
    }

    public function test_review_page_displays_comparison_and_confirmation_saves_audited_revision()
    {
        $this->assignment->business->update(['permitted_goods'=>'Reviewed fictional goods']);
        $review = app(\App\Services\InitialAssignmentCorrectionService::class)
            ->preview($this->admin,$this->assignment);
        $this->actingAs($this->admin)->get(route('contracts.create',['assignment_id'=>$this->assignment->id]))
            ->assertOk()->assertSee('Review and Update Assignment Details');
        $this->get(route('assignments.correct-initial',$this->assignment))->assertOk()
            ->assertSee('Synthetic permitted goods')->assertSee('Reviewed fictional goods')
            ->assertSee('PHP 6300.00');
        $this->post(route('assignments.correct-initial.apply',$this->assignment),[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,
            'reason'=>'Verified fictional trade correction at first lease review',
        ])->assertRedirect(route('contracts.create',['assignment_id'=>$this->assignment->id]));
        $this->assertDatabaseHas('audit_logs',['action'=>'assignment.initial_basis_corrected',
            'entity_type'=>'StallAssignment','entity_id'=>$this->assignment->id]);
        $this->assertDatabaseCount('assignment_basis_corrections',1);
    }

    public function test_correction_is_scoped_to_one_of_two_stalls_for_the_same_tenant()
    {
        \Illuminate\Support\Facades\DB::table('rental_policies')->where('market_id',$this->assignment->stall->market_id)
            ->update(['max_concurrent_assignments'=>2]);
        $secondStall = $this->assignment->stall->replicate()->fill(['code'=>'A-002','status'=>'vacant']);
        $secondStall->save();
        $other = app(AssignmentService::class)->assign($this->admin,[
            'stall_id'=>$secondStall->id,'tenant_id'=>$this->assignment->tenant_id,
            'business_id'=>$this->assignment->business_id,'start_date'=>'2020-01-01',
            'concurrent_authorization_reason'=>'Fictional approved concurrent occupancy',
        ]);
        $otherOriginal = $other->agreement->assessment->id;
        $this->assignment->business->update(['permitted_goods'=>'Shared fictional change']);
        $service = app(\App\Services\InitialAssignmentCorrectionService::class);
        $review = $service->preview($this->admin,$this->assignment);
        $service->apply($this->admin,$this->assignment,[
            'fingerprint'=>$review['fingerprint'],'confirmed'=>1,'reason'=>'Correct only the selected fictional stall',
        ]);
        $this->assertSame($otherOriginal,$other->agreement->fresh()->rental_assessment_id);
        $this->assertNotSame($otherOriginal,$this->assignment->agreement->fresh()->rental_assessment_id);
    }

    public function test_first_generation_uses_verified_identity_and_helpers_completed_after_assignment()
    {
        $tenant = $this->assignment->tenant;
        $tenant->update(["government_id_number" => null]);
        $this->assignment = app(AssignmentService::class)->transfer($this->admin, $this->assignment, [
            "stall_id" => $this->assignment->stall_id, "business_id" => $this->assignment->business_id,
            "start_date" => today()->startOfMonth()->toDateString(), "agreement_reference" => "SYNTHETIC-RENEWED",
            "reason" => "Synthetic renewal review",
        ]);
        $initial = $this->assignment->agreement->assessment;
        $this->assertNull($initial->snapshot["tenant"]["government_id_number"]);

        $tenant->update(["government_id_number" => "NEW-SYNTHETIC-ID"]);
        app(TenantDataService::class)->saveHelpers($this->admin, $this->assignment,
            [["full_name" => "New synthetic helper", "status" => "authorized"]]);
        $contract = $this->ready();
        $this->assertSame("NEW-SYNTHETIC-ID", $contract->snapshot["government_id_number"]);
        $this->assertSame("New synthetic helper", $contract->snapshot["helper_1"]);
        $this->assertNull($initial->fresh()->snapshot["tenant"]["government_id_number"]);
        $this->assertSame("", $contract->assessment->snapshot["tenant"]["helper_1"]);
    }

    public function test_contract_generation_and_issued_snapshot_preserve_history_and_original_download()
    {
        $service = app(LeaseContractService::class);
        $c = $this->ready();
        $this->assertSame("ready", $c->status);
        $this->assertSame("6300.00", (string) $c->total_monthly_rental_cusa);
        $this->assertSame("Synthetic permitted goods", $c->permitted_goods);
        $this->assertSame("contract", $c->assessment->purpose);
        $this->assertSame(substr($c->start_date, 0, 7), $c->assessment->period);
        $this->assertSame("Fictional shop category", $c->snapshot["business_category_name"]);
        $this->assertStringContainsString($c->assessment->period, $c->snapshot["billing_basis"]);
        $this->assertNull($c->pdf_path);
        $this->assertStringNotContainsString("TEST-PRIVATE-ID", $c->getRawOriginal("snapshot"));
        $service->transition($this->admin, $c, "approve", [
            "visual_review_reference" => "Synthetic page review",
            "visual_review_confirmed" => "1",
        ]);
        $service->transition($this->admin, $c, "issue");
        $before = hash_file("sha256", storage_path("app/" . $c->docx_path));
        $this->assignment->tenant->update([
            "name" => "Changed later",
            "address" => "Changed later",
        ]);
        $this->assertSame("SYNTHETIC, PERSON, A.", $c->fresh()->snapshot["lessee_full_name"]);
        $this->assertSame($before, hash_file("sha256", storage_path("app/" . $c->docx_path)));
        $this->actingAs($this->admin)
            ->get("/contracts/" . $c->id)
            ->assertOk();
        $this->get("/contracts/" . $c->id . "/download/docx")
            ->assertOk()
            ->assertDownload();
        $historical = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
        \Illuminate\Support\Facades\DB::table('lease_contracts')->where('id',$c->id)
            ->update(['snapshot'=>$historical->encryptString('{"lessee_full_name":"Fictional previous tenant"}')]);
        $this->get("/contracts/" . $c->id)->assertOk()
            ->assertSee('The saved contract details are unavailable')->assertSee('Download DOCX')->assertDontSee('Changed later');
        $this->get("/contracts/" . $c->id . "/download/docx?print=1")->assertOk()->assertDownload();
        $this->assertSame($before, hash_file('sha256',storage_path('app/'.$c->docx_path)));
        $service->transition($this->admin, $c, "void", [
            "reason" => "Synthetic correction request",
        ]);
        $this->assertSame("void", $c->fresh()->status);
        $this->assertSame("occupied", $this->assignment->stall->fresh()->status);
    }
    public function test_invalid_dates_duplicate_requests_and_overlap_are_handled_safely()
    {
        $service = app(LeaseContractService::class);
        $d = $this->input();
        $c = $service->create($this->admin, $d);
        $this->assertSame($c->id, $service->create($this->admin, $d)->id);
        $this->assertSame(1, LeaseContract::count());
        $this->expectException(ValidationException::class);
        $service->create($this->admin, $this->input());
    }
    public function test_invalid_lease_period_is_rejected()
    {
        $d = $this->input();
        $d["end_date"] = $d["start_date"];
        $this->expectException(ValidationException::class);
        app(LeaseContractService::class)->create($this->admin, $d);
    }
    public function test_staff_cannot_generate_approve_or_download_private_contracts()
    {
        $c = $this->ready();
        $staff = User::create([
            "name" => "Synthetic staff",
            "email" => "staff-lease@example.test",
            "password" => Hash::make(Str::random(40)),
            "active" => true,
        ]);
        $staff->assignRole("Market Staff");
        $this->actingAs($staff);
        $this->get("/contracts")->assertOk();
        $this->get("/contracts/" . $c->id . "/download/docx")->assertForbidden();
        $this->post("/contracts/" . $c->id . "/action/approve", [
            "visual_review_reference" => "invalid",
            "visual_review_confirmed" => 1,
        ])->assertForbidden();
        $this->get("/contract-templates")->assertNotFound();
    }
    public function test_issuance_requires_authorized_visual_review_and_policy()
    {
        $c = $this->ready();
        $this->expectException(ValidationException::class);
        app(LeaseContractService::class)->transition($this->admin, $c, "issue");
    }
    public function test_unapproved_policy_stops_reviewed_issuance()
    {
        $c = $this->ready();
        $s = app(LeaseContractService::class);
        $s->transition($this->admin, $c, "approve", [
            "visual_review_reference" => "Synthetic review",
            "visual_review_confirmed" => 1,
        ]);
        config(["lease.rental_policy_approval" => null]);
        $this->expectException(ValidationException::class);
        $s->transition($this->admin, $c, "issue");
    }
    public function test_generated_financial_snapshot_is_immutable()
    {
        $c = $this->ready();
        $this->expectException(\LogicException::class);
        $c->update(["monthly_rental" => "1.00"]);
    }
    public function test_contract_screens_and_templates_render()
    {
        $contract = app(LeaseContractService::class)->create($this->admin, $this->input());
        $reference = $contract->tenant->reference;
        $this->actingAs($this->admin);
        foreach (["/contracts", "/contracts/create"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/contract-templates')->assertNotFound();
        $this->post('/contract-templates')->assertNotFound();
        $this->get('/contracts?q='.rawurlencode($reference))->assertOk()
            ->assertSee($contract->control_number)->assertSee($reference);
        $this->get(route('contracts.show', $contract))->assertOk()->assertSee($reference);
    }
    public function test_signed_upload_and_activation_preserve_existing_occupancy()
    {
        $s = app(LeaseContractService::class);
        $c = $this->ready();
        $s->transition($this->admin, $c, "approve", [
            "visual_review_reference" => "Synthetic visual review",
            "visual_review_confirmed" => 1,
        ]);
        $s->transition($this->admin, $c, "issue");
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            "signed.pdf",
            "%PDF-1.4\nSynthetic executed fixture\n%%EOF",
        );
        $s->uploadSigned($this->admin, $c, $file);
        $this->assertSame("signed", $c->fresh()->status);
        $s->transition($this->admin, $c, "activate");
        $this->assertSame("active", $c->fresh()->status);
        $this->assertSame("occupied", $this->assignment->stall->fresh()->status);
    }
    public function test_generated_download_integrity_and_traversal_are_rejected()
    {
        $c = $this->ready();
        $this->actingAs($this->admin);
        file_put_contents(storage_path("app/" . $c->docx_path), "modified");
        $this->get("/contracts/" . $c->id . "/download/docx")->assertStatus(409);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(LeaseContractService::class)->privatePath("../.env");
    }
    public function test_closed_assignment_cannot_receive_contract()
    {
        $this->assignment->update([
            "status" => "ended",
            "active_stall_id" => null,
            "end_date" => "2020-01-02",
        ]);
        $this->expectException(ValidationException::class);
        app(LeaseContractService::class)->create($this->admin, $this->input());
    }
    public function test_numbering_format_is_configurable_and_numbers_unique()
    {
        config([
            "lease.control_prefix" => "TEST",
            "lease.number_format" => "{prefix}-{sequence}-{period}",
        ]);
        $service = app(\App\Services\ContractNumberService::class);
        $numbers = \Illuminate\Support\Facades\DB::transaction(function () use ($service) {
            return [$service->next(), $service->next()];
        });
        $this->assertNotSame($numbers[0], $numbers[1]);
        $this->assertStringStartsWith("TEST-000001-", $numbers[0]);
    }
}
