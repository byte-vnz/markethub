@extends('layouts.app')

@section('title', 'Payment History')
@section('subtitle', 'Recorded drafts, posted collections, Treasury confirmations and reversals.')
@section('actions')
    @can('payments.record')<a class="btn" href="{{ route('payments.create') }}">Record payment</a>@endcan
@endsection

@section('content')
    <section class="panel">
        <form class="toolbar mb-5" aria-label="Filter payment history">
            @foreach(['from' => 'Paid from', 'to' => 'Paid through', 'coverage_from' => 'Coverage overlaps from', 'coverage_to' => 'Coverage overlaps through'] as $field => $label)
                <div><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="date" value="{{ request($field) }}"></div>
            @endforeach
            <div>
                <label for="payment_type">Payment For</label>
                <select id="payment_type" name="payment_type">
                    <option value="">All</option>
                    @foreach($types + ['legacy' => 'Legacy Payment'] as $value => $label)
                        <option value="{{ $value }}" @if(request('payment_type') === $value) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div><label for="receipt_reference">Treasury Receipt / Reference Number</label><input id="receipt_reference" name="receipt_reference" maxlength="120" value="{{ request('receipt_reference') }}"></div>
            <div>
                <label for="status">Posting status</label>
                <select id="status" name="status">
                    <option value="">All</option>
                    @foreach(['draft', 'posted', 'void', 'reversed'] as $status)
                        <option value="{{ $status }}" @if(request('status') === $status) selected @endif>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            @foreach(['market_id' => 'Market', 'section_id' => 'Section', 'stall_id' => 'Stall', 'assignment_id' => 'Assignment', 'tenant_id' => 'Tenant', 'recorded_by' => 'Officer'] as $field => $label)
                <div><label for="{{ $field }}">{{ $label }} ID</label><input type="number" min="1" id="{{ $field }}" name="{{ $field }}" value="{{ request($field) }}"></div>
            @endforeach
            <button class="btn secondary" type="submit">Filter history</button>
        </form>

        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mb-4">
            @foreach($types + ($totals->has('legacy') ? ['legacy' => 'Legacy Payments'] : []) as $value => $label)
                <div><dt>{{ $label }}</dt><dd class="font-semibold">PHP {{ $totals->get($value, '0.00') }}</dd></div>
            @endforeach
            <div><dt>Total Recorded Payments</dt><dd class="font-semibold">PHP {{ $total }}</dd></div>
        </dl>
        <p class="text-sm text-slate-600 mb-3">Totals include matching drafts and unreversed posted payments. Voided and reversed entries remain visible in history.</p>

        <div class="tablewrap" role="region" aria-label="Payment records" tabindex="0">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Payment Date / Receipt</th><th scope="col">Tenant / Stall</th>
                        <th scope="col">Payment For</th><th scope="col">Payment Period</th><th scope="col">Amount (PHP)</th>
                        <th scope="col">Remarks</th><th scope="col">Recorded By</th><th scope="col">Status</th><th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr>
                            <td>{{ $payment->payment_date }}<br>{{ $payment->receipt_reference }}</td>
                            <td>{{ $payment->tenant->name }}<br>{{ $payment->detail
                                ? $payment->detail->assignment->stall->code
                                : $payment->allocations->pluck('bill.stall.code')->unique()->join(', ') }}</td>
                            <td>{{ $payment->typeLabel() }}</td>
                            <td>{{ $payment->coverageLabel() }}</td>
                            <td>{{ bcadd((string) ($payment->scoped_amount ?? $payment->amount), '0', 2) }}</td>
                            <td class="max-w-xs break-words">{{ $payment->remarks }}</td>
                            <td>{{ $payment->officer->name }}</td>
                            <td><span class="badge">{{ $payment->reversal ? 'Reversed' : ucfirst($payment->status) }}</span><br>{{ $payment->reconciliation_status === 'confirmed' ? 'Treasury confirmed' : 'Pending reconciliation' }}</td>
                            <td><x-record-actions><a data-action-icon="eye" data-action-label="View payment" class="text-blue-800 underline" href="{{ route('payments.show', $payment) }}">View {{ $payment->reference }}</a></x-record-actions></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty">No matching payments.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $payments->links() }}</div>
    </section>
@endsection
