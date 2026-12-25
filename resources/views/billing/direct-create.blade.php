@extends('layouts.app')
@section('title','Create Billing')
@push('scripts')
    <script type="module" src="{{ asset('assets/direct-billing.js') }}"></script>
@endpush
@section('content')
@if($assignments->isEmpty())
    <p class="panel">There are no stall assignments available to bill.</p>
@else
    @php
        $selected = old('assignment_id', $selectedAssignment ?? ($assignments->count() === 1 ? $assignments->first()->id : null));
        $particular = old('particulars', 'regular_rent');
        $submission = old('submission_key');
        if (!is_string($submission) || !\Illuminate\Support\Str::isUuid($submission) || $errors->has('submission_key')) {
            $submission = (string) \Illuminate\Support\Str::uuid();
        }
    @endphp
    <form class="panel max-w-4xl" method="post" action="{{ route('billing.store') }}" data-direct-billing data-preview-url="{{ route('billing.preview') }}">
        @csrf
        <input type="hidden" name="submission_key" value="{{ $submission }}">
        @include('components.field-error', ['field'=>'submission_key','id'=>'billing-assignment'])
        <label for="billing-assignment">Stall assignment</label>
        <select id="billing-assignment" name="assignment_id" required @include('components.field-error-attributes', ['field'=>'assignment_id','id'=>'billing-assignment'])>
            <option value="">Choose a stall and tenant</option>
            @foreach($assignments as $assignment)
                <option value="{{ $assignment->id }}" @if($selected == $assignment->id) selected @endif>
                    {{ $assignment->stall->market->name }} · {{ $assignment->stall->code }} · {{ $assignment->tenant->name }}@if($assignment->business && $assignment->business->name) · {{ $assignment->business->name }}@endif · {{ $assignment->start_date }}{{ $assignment->end_date ? ' to '.$assignment->end_date : '' }}
                </option>
            @endforeach
        </select>
        @include('components.field-error', ['field'=>'assignment_id','id'=>'billing-assignment'])

        <div data-billing-details hidden><dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 my-4">
            @foreach(['tenant_name'=>'Tenant', 'business_name'=>'Business', 'stall_code'=>'Stall number', 'section_name'=>'Section', 'stall_category_name'=>'Stall category', 'business_category_name'=>'Parent business category', 'floor_area'=>'Floor area (sq. m)', 'location_type'=>'Stall location', 'rental_rate_sqm'=>'Rate (PHP/sq. m/day)', 'daily_rental'=>'Base daily rent (PHP)'] as $field => $label)
                <div><dt class="text-sm text-slate-600">{{ $label }}</dt><dd data-basis="{{ $field }}"></dd></div>
            @endforeach
        </dl></div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="billing-particulars">Particulars</label>
                <select id="billing-particulars" name="particulars" required @include('components.field-error-attributes', ['field'=>'particulars','id'=>'billing-particulars'])>
                    @foreach($particulars as $type => $label)
                        <option value="{{ $type }}" @if($particular === $type) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
                @include('components.field-error', ['field'=>'particulars','id'=>'billing-particulars'])
            </div>
            <div>
                <label for="billing-from">Period From</label>
                <input id="billing-from" name="period_from" type="date" value="{{ is_string(old('period_from')) ? old('period_from') : '' }}" @include('components.field-error-attributes', ['field'=>'period_from','id'=>'billing-from','hint'=>'billing-period-hint'])>
                @include('components.field-error', ['field'=>'period_from','id'=>'billing-from'])
            </div>
            <div>
                <label for="billing-to">Period To</label>
                <input id="billing-to" name="period_to" type="date" value="{{ is_string(old('period_to')) ? old('period_to') : '' }}" @include('components.field-error-attributes', ['field'=>'period_to','id'=>'billing-to','hint'=>'billing-period-hint'])>
                @include('components.field-error', ['field'=>'period_to','id'=>'billing-to'])
            </div>
        </div>
        <p id="billing-period-hint" class="text-sm text-slate-600 mt-2">For rental bills, enter both dates. Both days are included. Dates are optional for a security deposit.</p>
        <div role="status" class="mt-4 space-y-2" data-billing-status>
            <p class="text-sm text-slate-700" data-quote-message></p>
            <ul class="text-sm space-y-1" data-quote-lines></ul>
            <ul class="text-sm space-y-1" data-quote-warnings></ul>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 mt-4">
            <div>
                <label for="billing-final">Final Billing Amount (PHP)</label>
                <input id="billing-final" name="final_amount" inputmode="decimal" pattern="[0-9]{1,12}(\.[0-9]{1,2})?" maxlength="15" value="{{ is_string(old('final_amount')) ? old('final_amount') : '' }}" @include('components.field-error-attributes', ['field'=>'final_amount','id'=>'billing-final','hint'=>'billing-final-hint'])>
                @include('components.field-error', ['field'=>'final_amount','id'=>'billing-final'])
                <p id="billing-final-hint" class="text-sm text-slate-600 mt-2">Leave blank to use the computed rental amount. Enter the amount for a security deposit.</p>
                <div class="flex flex-wrap gap-2 items-center mt-2">
                    <span data-reset-billing-amount hidden><button type="button" class="btn secondary">Reset to Computed Amount</button></span>
                    <span data-custom-billing-amount hidden><span class="badge">Manual amount</span></span>
                </div>
            </div>
            <div>
                <label for="billing-remarks">Remarks (optional)</label>
                <textarea id="billing-remarks" name="remarks" maxlength="2000" rows="3" @include('components.field-error-attributes', ['field'=>'remarks','id'=>'billing-remarks'])>{{ is_string(old('remarks')) ? old('remarks') : '' }}</textarea>
                @include('components.field-error', ['field'=>'remarks','id'=>'billing-remarks'])
            </div>
        </div>
        <div class="flex flex-wrap gap-3 mt-6">
            <button type="submit" class="btn" data-save-billing>Save Billing</button>
            @can('billing.view')<a class="btn secondary" href="{{ route('billing.index') }}">Cancel</a>@endcan
        </div>
    </form>
@endif
@endsection
