@extends('layouts.app')
@section('title','Assign stall')
@section('subtitle','Choose an available stall and the tenant’s business to see the daily rent.')
@push('scripts')
<script type="module" src="{{ asset('assets/stall-assignment.js') }}"></script>
@endpush
@section('content')
@php
    $rateCategories = $businesses->pluck('businessCategory')->unique('id');
    $businessId = old('business_id', $businesses->count() === 1 ? $businesses->first()->id : request('business_id'));
@endphp
<form method="post" action="{{ route('assignments.store') }}" class="panel max-w-3xl"
    data-assignment-preview="{{ route('assignments.preview') }}">
    @csrf
    @if($stalls->isEmpty() || $businesses->isEmpty())
        <p class="notice">An available classified stall and an active business with a category are required.</p>
    @endif
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <label for="stall">Available stall</label>
            <select id="stall" name="stall_id" required @include('components.field-error-attributes', ['field'=>'stall_id','id'=>'stall'])>
                <option value="">Select a stall</option>
                @foreach($stalls as $stall)
                    <option value="{{ $stall->id }}" @if(old('stall_id',request('stall_id')) == $stall->id) selected @endif>
                        {{ $stall->market->name }} · {{ $stall->code }} · {{ ucfirst($stall->location_type) }}
                    </option>
                @endforeach
            </select>
            @include('components.field-error', ['field'=>'stall_id','id'=>'stall'])
        </div>
        <div>
            <label for="business">Tenant / business</label>
            <select id="business" name="business_id" required @include('components.field-error-attributes', ['field'=>'business_id','id'=>'business'])>
                <option value="">Select a tenant’s business</option>
                @foreach($businesses as $business)
                    <option value="{{ $business->id }}" data-category="{{ $business->business_category_id }}" @if($businessId == $business->id) selected @endif>
                        {{ $business->name ?: $business->businessCategory->name }} · {{ $business->tenant->name }} · {{ $business->tenant->reference }}
                    </option>
                @endforeach
            </select>
            @include('components.field-error', ['field'=>'business_id','id'=>'business'])
        </div>
    </div>
    <div class="mt-4">
        @include('assignments.category-rates')
    </div>
    <p class="mt-4 text-sm text-slate-700" data-rent-preview role="status" hidden></p>
    <details class="mt-4" @if($errors->hasAny(['start_date','end_date','billing_interval_days','daily_cusa','agreement_reference','remarks'])) open @endif>
        <summary class="cursor-pointer font-semibold">Optional assignment details</summary>
        <div class="grid md:grid-cols-2 gap-4 mt-3">
            <div>
                <label for="start">Occupancy start</label>
                <input id="start" type="date" name="start_date" value="{{ old('start_date') }}" max="{{ today()->toDateString() }}" aria-describedby="start-hint">
                <p id="start-hint" class="mt-1 text-sm text-slate-600">Defaults to today.</p>
                @include('components.field-error', ['field'=>'start_date','id'=>'start'])
            </div>
            <div>
                <label for="end">Occupancy end</label>
                <input id="end" type="date" name="end_date" value="{{ old('end_date') }}">
                @include('components.field-error', ['field'=>'end_date','id'=>'end'])
            </div>
            @include('assignments.billing-terms')
            <div>
                <label for="reference">Agreement reference</label>
                <input id="reference" name="agreement_reference" value="{{ old('agreement_reference') }}" maxlength="120">
                @include('components.field-error', ['field'=>'agreement_reference','id'=>'reference'])
            </div>
            <div>
                <label for="remarks">Remarks</label>
                <input id="remarks" name="remarks" value="{{ old('remarks') }}" maxlength="2000">
                @include('components.field-error', ['field'=>'remarks','id'=>'remarks'])
            </div>
        </div>
    </details>
    <button type="submit" class="btn mt-6">Assign Stall</button>
</form>
@endsection
