@extends('layouts.app')

@section('title', 'Record Rental Payment')
@section('subtitle', 'Record a Treasury receipt line for a stall assignment, then review the draft before posting.')

@section('content')
    @include('payments.warnings')
    @if($receipt)
        <div class="notice mb-5">
            <p>Continuing receipt <strong>{{ $receipt->receipt_reference }}</strong> ({{ $receipt->payment_date }}).</p>
            <p>Recorded receipt total, including drafts: <strong>PHP {{ $receiptTotal }}</strong></p>
            <a class="underline" href="{{ route('payments.create', ['tenant_id' => optional($tenant)->id, 'assignment_id' => $assignmentId]) }}">Start a separate receipt</a>
        </div>
    @endif

    <section class="panel">
        <form method="get" action="{{ route('payments.create') }}" class="toolbar" aria-label="Select a tenant">
            @if($replacement)<input type="hidden" name="replacement" value="{{ $replacement->id }}">@endif
            @if($receipt)<input type="hidden" name="receipt" value="{{ $receipt->id }}">@endif
            <div class="flex-1">
                <label for="tenant_id">Tenant</label>
                <select id="tenant_id" name="tenant_id" required>
                    <option value="">Choose a tenant</option>
                    @foreach($tenants as $candidate)
                        <option value="{{ $candidate->id }}" @if(optional($tenant)->id === $candidate->id) selected @endif>
                            {{ $candidate->reference }} · {{ $candidate->name }}{{ $candidate->trashed() ? ' · Inactive' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn secondary">Show stall assignments</button>
        </form>
    </section>

    @if($tenant)
        <form method="post" action="{{ route('payments.store') }}" class="panel mt-5" aria-labelledby="payment-entry-heading">
            @csrf
            <h2 id="payment-entry-heading" class="mb-4">Payment for {{ $tenant->name }}</h2>
            <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
            @if($receipt)<input type="hidden" name="receipt_root_id" value="{{ $receipt->id }}">@endif
            @if($replacement)
                <input type="hidden" name="replacement_of_id" value="{{ $replacement->id }}">
                <p class="notice">Correction of {{ $replacement->reference }}. Original history is retained.</p>
            @endif
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="assignment_id">Stall assignment</label>
                    <select id="assignment_id" name="assignment_id" required>
                        <option value="">Choose the tenant’s stall assignment</option>
                        @foreach($assignments as $assignment)
                            <option value="{{ $assignment->id }}" data-assignment-start="{{ $assignment->start_date }}"
                                    data-assignment-end="{{ $assignment->end_date }}" @if(old('assignment_id', $assignmentId) == $assignment->id) selected @endif>
                                {{ $assignment->stall->market->name }} · {{ $assignment->stall->code }}
                                · {{ optional($assignment->business)->name ?? 'Business unavailable' }}
                                · {{ $assignment->start_date }} to {{ $assignment->end_date ?: 'open' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="payment_date">Payment Date</label>
                    <input id="payment_date" name="payment_date" type="date" max="{{ today()->toDateString() }}"
                           value="{{ $receipt ? $receipt->payment_date : old('payment_date', optional($replacement)->payment_date ?? today()->toDateString()) }}"
                           @if($receipt) readonly @endif required>
                </div>
                <div>
                    <label for="receipt_reference">Treasury Receipt / Reference Number</label>
                    <input id="receipt_reference" name="receipt_reference" maxlength="120"
                           value="{{ $receipt ? $receipt->receipt_reference : old('receipt_reference', optional($replacement)->receipt_reference) }}"
                           @if($receipt) readonly @endif required>
                </div>
                <div>
                    <label for="payment_type">Payment For</label>
                    <select id="payment_type" name="payment_type" required>
                        <option value="">Choose a payment type</option>
                        @foreach($types as $type => $label)
                            <option value="{{ $type }}" @if(old('payment_type', optional(optional($replacement)->detail)->payment_type) === $type) selected @endif>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <fieldset class="mt-5" aria-describedby="payment-period-help">
                <legend class="font-semibold">Payment Period</legend>
                <p id="payment-period-help" class="text-sm text-slate-600 mb-2">Enter both dates for rent. For security deposits, the period is optional.</p>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label for="period_from">Period From</label><input id="period_from" name="period_from" type="date" value="{{ old('period_from') }}"></div>
                    <div><label for="period_to">Period To</label><input id="period_to" name="period_to" type="date" value="{{ old('period_to') }}"></div>
                </div>
            </fieldset>
            <div role="status" data-payment-date-advisories>
                <p class="notice warning" data-coverage-advisory="{{ __('payments.coverage_outside_assignment') }}" hidden></p>
                <p class="notice warning" data-payment-date-advisory="{{ __('payments.paid_before_assignment') }}" hidden></p>
            </div>
            <div class="mt-4">
                <label for="amount">Amount (PHP)</label>
                <input id="amount" name="amount" inputmode="decimal" pattern="[0-9]{1,12}([.][0-9]{1,2})?" value="{{ old('amount') }}" required>
            </div>
            <div class="mt-4">
                <label for="remarks">Remarks (Optional)</label>
                <textarea id="remarks" name="remarks" maxlength="2000">{{ old('remarks') }}</textarea>
            </div>

            @if($bills->isNotEmpty())
                <details class="mt-5" @if(old('allocations')) open @endif>
                    <summary class="cursor-pointer font-semibold">Apply regular rent to existing bills (optional)</summary>
                    <p class="text-sm text-slate-600 my-3">Use bills for the selected assignment. If allocating, apply the entire amount. Leave the entries blank to record the payment independently.</p>
                    <div class="tablewrap" role="region" aria-label="Outstanding bills" tabindex="0">
                        <table>
                            <thead><tr><th scope="col">Bill / stall</th><th scope="col">Period</th><th scope="col">Outstanding (PHP)</th><th scope="col">Apply (PHP)</th></tr></thead>
                            <tbody>
                            @foreach($bills as $bill)
                                <tr>
                                    <td>{{ $bill->reference }} · {{ $bill->stall->code }}</td>
                                    <td>{{ $bill->periodLabel() }}</td>
                                    <td>{{ $bill->balance() }}</td>
                                    <td>
                                        <label class="sr-only" for="allocation-{{ $bill->id }}">Allocation to {{ $bill->reference }}</label>
                                        <input id="allocation-{{ $bill->id }}" type="number" min="0.01" step="0.01" max="{{ $bill->balance() }}"
                                               name="allocations[{{ $bill->id }}]" value="{{ old('allocations.'.$bill->id) }}">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
            <div class="flex flex-wrap gap-3 mt-5">
                <button class="btn" type="submit">Save Payment</button>
                <button class="btn secondary" type="submit" name="save_another" value="1">Save &amp; Add Another</button>
            </div>
        </form>
    @endif
@endsection
