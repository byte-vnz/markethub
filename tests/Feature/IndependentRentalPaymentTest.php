<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Market, MarketSection, Payment, PaymentDetail, RentalBill, Stall, StallAssignment, Tenant, User};
use App\Services\{Ledger, Reports};
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IndependentRentalPaymentTest extends TestCase
{
    use RefreshDatabase;

    private $actor;
    private $tenant;
    private $assignment;
    private $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actor = User::create([
            'name' => 'Fictional collector', 'email' => 'collector@example.test',
            'password' => bcrypt('Fictional-password-for-tests'), 'active' => true,
        ]);
        $this->actor->assignRole('Super Administrator');
        $this->tenant = Tenant::create(['reference' => 'TEST-T1', 'name' => 'Fictional tenant', 'status' => 'active']);
        $market = Market::create(['name' => 'Fictional market', 'code' => 'TEST', 'status' => 'active']);
        $this->section = MarketSection::create([
            'market_id' => $market->id, 'name' => 'Fictional section', 'code' => 'P', 'status' => 'active',
        ]);
        $this->assignment = $this->makeAssignment('P-01', [
            'status' => 'ended', 'end_date' => today()->subDay()->toDateString(),
        ]);
        $this->actingAs($this->actor);
    }

    private function makeAssignment(string $code, array $overrides = [])
    {
        $stall = Stall::create([
            'market_id' => $this->section->market_id, 'market_section_id' => $this->section->id,
            'code' => $code, 'classification' => 'standard', 'area' => '6.00', 'status' => 'occupied',
        ]);

        return StallAssignment::create($overrides + [
            'stall_id' => $stall->id, 'tenant_id' => $this->tenant->id, 'status' => 'active',
            'authorized_by' => $this->actor->id, 'start_date' => today()->subMonths(2)->toDateString(),
        ]);
    }

    private function payload(array $overrides = [])
    {
        return $overrides + [
            'tenant_id' => $this->tenant->id,
            'assignment_id' => $this->assignment->id,
            'payment_date' => today()->subDay()->toDateString(),
            'receipt_reference' => '03323',
            'payment_type' => 'regular_rent',
            'period_from' => today()->subDays(8)->toDateString(),
            'period_to' => today()->subDays(2)->toDateString(),
            'amount' => '1500.00',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    private function payment(array $payload)
    {
        return Payment::where('idempotency_key', $payload['idempotency_key'])->firstOrFail();
    }

    public function test_receipt_continuation_preserves_reference_and_keeps_independent_receipts_separate()
    {
        $this->tenant->update(['status' => 'inactive']);
        $this->tenant->delete();
        $other = $this->makeAssignment('P-02');
        $regular = $this->payload(['save_another' => '1']);
        $this->post(route('payments.store'), $regular)->assertSessionHasNoErrors();
        $root = $this->payment($regular);
        $continue = route('payments.create', [
            'tenant_id' => $this->tenant->id, 'assignment_id' => $this->assignment->id, 'receipt' => $root->id,
        ]);
        $this->post(route('payments.store'), $regular)->assertRedirect($continue);
        $this->assertSame(1, Payment::count());
        $this->get($continue)->assertOk()->assertSee('03323')->assertSee('1500.00')->assertSee('P-01');

        $advance = $this->payload([
            'receipt_root_id' => $root->id, 'assignment_id' => $other->id, 'payment_type' => 'advance_rent',
            'period_from' => today()->addMonth()->toDateString(),
            'period_to' => today()->addMonth()->addDays(6)->toDateString(), 'amount' => '1000.00',
        ]);
        $deposit = $this->payload([
            'receipt_root_id' => $root->id, 'payment_type' => 'security_deposit',
            'period_from' => null, 'period_to' => null, 'amount' => '2000.00',
        ]);
        $this->post(route('payments.store'), $advance)->assertSessionHasNoErrors();
        $this->post(route('payments.store'), $deposit)->assertSessionHasNoErrors();
        $this->assertSame('4500.00', $root->fresh()->receiptTotal());
        $this->assertSame('03323', $this->payment($advance)->receipt_reference);
        $this->assertSame('Not Specified', $this->payment($deposit)->coverageLabel());
        $this->assertSame('Fictional tenant', $root->tenant->name);

        $unrelated = $this->payload(['payment_date' => today()->toDateString(), 'amount' => '20.00']);
        $this->post(route('payments.store'), $unrelated)->assertSessionHas('payment_warnings', function ($warnings) {
            return in_array('A separate receipt uses this reference. Verify the Treasury receipt before posting.', $warnings, true)
                && in_array('Rental coverage overlaps an existing record for this assignment. Partial payments may overlap.', $warnings, true);
        });
        $this->assertSame('4500.00', $root->fresh()->receiptTotal());
        $this->assertSame('20.00', $this->payment($unrelated)->receiptTotal());
        $this->get(route('payments.index', [
            'stall_id' => $other->stall_id, 'payment_type' => 'advance_rent', 'receipt_reference' => '03323',
            'coverage_from' => today()->addMonth()->toDateString(),
        ]))->assertOk()->assertSee('Advance Rental Payment')->assertSee($this->payment($advance)->reference)
            ->assertDontSee($root->reference);
        $this->assertSame(1, Reports::query('payment-history', ['stall_id' => $other->stall_id])->count());

        $this->post(route('payments.store'), array_replace($regular, ['amount' => '9.00']))->assertSessionHasErrors('payment');
        $this->post(route('payments.store'), $this->payload([
            'receipt_root_id' => $root->id, 'receipt_reference' => 'Different',
        ]))->assertSessionHasErrors('payment');
    }

    public function test_independent_collections_audit_and_reversal_leave_bill_balance_unchanged()
    {
        $bill = RentalBill::create([
            'reference' => 'B-FIXTURE', 'stall_assignment_id' => $this->assignment->id,
            'stall_id' => $this->assignment->stall_id, 'tenant_id' => $this->tenant->id,
            'period' => today()->startOfMonth()->toDateString(), 'due_date' => today()->toDateString(),
            'amount' => '2500.00', 'status' => 'posted', 'created_by' => $this->actor->id,
        ]);
        $rent = $this->payload();
        $deposit = $this->payload(['payment_type' => 'security_deposit', 'period_from' => null,
            'period_to' => null, 'amount' => '200.00']);
        $this->post(route('payments.store'), $rent)->assertSessionHasNoErrors();
        $this->post(route('payments.store'), array_replace($deposit, ['allocations' => [$bill->id => '200.00']]))
            ->assertSessionHasErrors('payment');
        $this->post(route('payments.store'), $deposit)->assertSessionHasNoErrors();
        $payment = $this->payment($rent);
        $this->post(route('payments.post', $payment))->assertSessionHasNoErrors();
        $this->post(route('payments.post', $this->payment($deposit)))->assertSessionHasNoErrors();
        $this->assertSame('2500.00', bcadd($bill->fresh()->balance(), '0', 2));
        $this->assertSame('1500.00', Ledger::sum(Ledger::effectivePaymentLines(), 'pa.amount'));
        $this->assertSame('1700.00', Ledger::sum(Ledger::effectivePaymentLines(true), 'pa.amount'));
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->post(route('payments.reconcile', $payment), ['reason' => 'Fictional Treasury confirmation'])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $payment->fresh()->reconciliation_status);
        $this->post(route('payments.reverse', $payment), ['reason' => 'Fictional correction'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', Ledger::sum(Ledger::effectivePaymentLines(), 'pa.amount'));
        $this->assertSame('0.00', $payment->fresh()->receiptTotal());

        $correction = $this->payload(['replacement_of_id' => $payment->id, 'amount' => '1400.00']);
        $this->post(route('payments.store'), $correction)->assertSessionHasNoErrors();
        $this->assertSame('1400.00', $payment->fresh()->receiptTotal());
        $this->assertSame('1500.00', $payment->fresh()->amount);
        $audit = AuditLog::where('action', 'payment.recorded')->where('entity_id', $this->payment($correction)->id)->firstOrFail();
        $this->assertSame('1500.00', $audit->old_values['amount']);
        $this->assertSame('1400.00', $audit->new_values['amount']);
        $this->assertSame('regular_rent', $audit->new_values['payment_type']);

        $allocated = $this->payload(['receipt_reference' => ' 00xY ', 'amount' => '100.00',
            'allocations' => [$bill->id => '100.00']]);
        $this->post(route('payments.store'), $allocated)->assertSessionHasNoErrors();
        $line = $this->payment($allocated);
        $this->assertSame(' 00xY ', $line->receipt_reference);
        $this->post(route('payments.post', $line))->assertSessionHasNoErrors();
        $this->assertSame('2400.00', bcadd($bill->fresh()->balance(), '0', 2));
        $this->assertSame('100.00', Ledger::sum(Ledger::effectivePaymentLines(), 'pa.amount'));
    }

    public function test_historical_current_and_advance_payments_save_and_post_outside_registered_dates()
    {
        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(12, 0));

        try {
            $registered = $this->makeAssignment('P-NEW', ['start_date' => '2026-12-21']);
            $ended = $this->makeAssignment('P-ENDED', [
                'start_date' => '2026-12-01', 'end_date' => '2026-12-15', 'status' => 'ended',
            ]);
            $outside = __('payments.coverage_outside_assignment');
            $paidBefore = __('payments.paid_before_assignment');
            $noBill = __('payments.no_matching_bill');
            $overlap = 'Rental coverage overlaps an existing record for this assignment. Partial payments may overlap.';
            $cases = [
                ['2026-12-22', '2026-11-01', '2026-11-30', 'regular_rent', $registered, [$outside, $noBill]],
                ['2026-12-22', '2026-11-01', '2026-11-30', 'regular_rent', $registered, [$outside, $noBill, $overlap]],
                ['2026-12-22', '2026-12-19', '2026-12-21', 'regular_rent', $registered, [$outside, $noBill]],
                ['2026-12-22', '2026-12-10', '2026-12-19', 'regular_rent', $ended, [$outside, $noBill]],
                ['2026-12-20', '2026-12-22', '2026-12-22', 'regular_rent', $registered, [$paidBefore, $noBill]],
                ['2026-12-22', '2026-12-22', '2026-12-22', 'regular_rent', $registered, [$noBill, $overlap]],
                ['2026-12-22', '2027-01-01', '2027-01-31', 'advance_rent', $registered, [$noBill]],
                ['2026-12-22', null, null, 'security_deposit', $registered, []],
            ];

            foreach ($cases as $index => [$paid, $from, $to, $type, $assignment, $warnings]) {
                $payload = $this->payload([
                    'payment_date' => $paid, 'period_from' => $from, 'period_to' => $to,
                    'payment_type' => $type, 'assignment_id' => $assignment->id,
                    'receipt_reference' => 'HIST-00'.$index, 'amount' => '1778.73',
                ]);
                if ($index === 1) {
                    $payload['save_another'] = '1';
                }
                $response = $this->post(route('payments.store'), $payload)
                    ->assertSessionHasNoErrors()->assertSessionHas('payment_warnings', $warnings);
                $payment = $this->payment($payload);
                $response->assertRedirect($index === 1 ? route('payments.create', [
                    'tenant_id' => $this->tenant->id, 'assignment_id' => $assignment->id, 'receipt' => $payment->id,
                ]) : route('payments.show', $payment));
                if ($index === 0) {
                    $this->get(route('payments.show', $payment))->assertOk()->assertSee($outside)->assertSee('1778.73');
                }
                $this->post(route('payments.post', $payment))->assertSessionHasNoErrors();
                $this->assertSame('posted', $payment->fresh()->status);
                $this->assertSame('1778.73', $payment->amount);
                $this->assertSame($paid, $payment->payment_date);
                $this->assertSame($from, $payment->detail->period_from);
                $this->assertSame($to, $payment->detail->period_to);
                $this->assertEquals($assignment->id, $payment->detail->stall_assignment_id);
                $this->assertEquals($this->tenant->id, $payment->tenant_id);
            }

            $this->assertDatabaseCount('rental_bills', 0);
            $this->assertDatabaseCount('payment_allocations', 0);
            $this->assertSame('2026-12-21', $registered->fresh()->start_date);
            $this->assertSame('2026-12-15', $ended->fresh()->end_date);
        } finally {
            $this->travelBack();
        }
    }

    public function test_payment_validation_preserves_financial_and_assignment_controls()
    {
        $otherTenant = Tenant::create(['reference' => 'TEST-T2', 'name' => 'Different tenant', 'status' => 'active']);
        $this->post(route('payments.store'), $this->payload(['tenant_id' => $otherTenant->id]))
            ->assertSessionHasErrors('payment');
        $this->post(route('payments.store'), $this->payload(['period_to' => today()->subDays(9)->toDateString()]))
            ->assertSessionHasErrors('period_to');
        $this->post(route('payments.store'), $this->payload(['amount' => '0.00']))
            ->assertSessionHasErrors('amount');
        $this->post(route('payments.store'), $this->payload(['amount' => '-1.00']))
            ->assertSessionHasErrors('amount');
        $this->post(route('payments.store'), $this->payload(['payment_date' => today()->addDay()->toDateString()]))
            ->assertSessionHasErrors('payment_date');

        $officer = User::create(['name' => 'Fictional collecting officer', 'email' => 'backdate-denied@example.test',
            'password' => bcrypt('Fictional-password-for-tests'), 'active' => true]);
        $officer->givePermissionTo('payments.record');
        $this->app['session']->forget('password_hash_web');
        $this->actingAs($officer)->post(route('payments.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_legacy_history_has_no_invented_type_or_coverage_and_permissions_apply()
    {
        $legacy = Payment::create([
            'reference' => 'OLD-FICTIONAL', 'tenant_id' => $this->tenant->id, 'payment_date' => '2023-01-01',
            'amount' => '75.25', 'method' => 'cash', 'receipt_reference' => '0007',
            'active_receipt_reference' => '0007', 'recorded_by' => $this->actor->id,
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64),
        ]);
        $this->get(route('payments.index', ['payment_type' => 'legacy', 'to' => '2023-02-01']))
            ->assertOk()->assertSee('Legacy Payment')->assertSee('Not Specified')->assertSee('0007')->assertSee('75.25');
        $this->assertNull($legacy->detail);
        $this->post(route('payments.store'), $this->payload(['period_from' => null]))->assertSessionHasErrors('period_from');

        $viewer = User::create(['name' => 'Fictional viewer', 'email' => 'viewer@example.test',
            'password' => bcrypt('Fictional-password-for-tests'), 'active' => true]);
        $viewer->assignRole("LGU Management Viewer");
        $this->app["session"]->forget("password_hash_web");
        $this->actingAs($viewer)->post(route('payments.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(0, PaymentDetail::count());
    }
}
