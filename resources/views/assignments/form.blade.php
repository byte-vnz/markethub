@extends('layouts.app')
@section('title','Assign stalls')
@section('subtitle','Choose an existing tenant and business, then review rent for each selected stall.')
@push('scripts')
<script type="module" src="{{ asset('assets/stall-assignment.js') }}"></script>
@endpush
@section('content')
@php
    $rateCategories = $businesses->pluck('businessCategory')->unique('id');
    $businessId = old('business_id', $businesses->count() === 1 ? $businesses->first()->id : request('business_id'));
    $selectedStalls = array_filter((array) old('stall_ids', [old('stall_id', request('stall_id'))]), 'is_scalar');
@endphp
<form method="post" action="{{ route('assignments.store') }}" class="panel max-w-3xl"
    data-assignment-preview="{{ route('assignments.preview') }}">
    @csrf
    @if($stalls->isEmpty() || $businesses->isEmpty())
        <p class="notice">An available classified stall and an active business with a category are required.</p>
    @endif
    <div class="grid md:grid-cols-2 gap-4">
        <div>
            <div data-filter-control hidden>
                <label for="tenant-search">Search tenant or business</label>
                <input id="tenant-search" type="search" data-business-filter>
            </div>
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
    <fieldset class="mt-4" aria-describedby="stall-selection-hint">
        <legend class="font-semibold">Available stalls</legend>
        <p id="stall-selection-hint" class="text-sm text-slate-600">Select one or more stalls for this business, up to 50 per save.</p>
        <div data-filter-control hidden>
            <label for="stall-search">Filter by stall, market or section</label>
            <input id="stall-search" type="search" data-stall-filter>
        </div>
        <div class="max-h-64 overflow-y-auto border border-slate-200 rounded mt-2 p-2">
            @foreach($stalls as $stall)
                <div data-stall-row>
                    <label class="flex items-start gap-2 p-2">
                        <input type="checkbox" name="stall_ids[]" value="{{ $stall->id }}" @if(in_array($stall->id, $selectedStalls)) checked @endif>
                        <span>{{ $stall->market->name }} · {{ $stall->section->name }} · {{ $stall->code }} · {{ ucfirst($stall->location_type) }} · {{ $stall->area }} sq. m. · {{ ucfirst($stall->status) }}</span>
                    </label>
                </div>
            @endforeach
        </div>
        @foreach($errors->get('stall_ids.*') as $messages)
            @foreach($messages as $message)<p class="text-sm text-red-700">{{ $message }}</p>@endforeach
        @endforeach
        @include('components.field-error', ['field'=>'stall_ids','id'=>'stall-search'])
        @include('components.field-error', ['field'=>'assignment','id'=>'stall-search'])
    </fieldset>
    <div class="mt-4">
        @include('assignments.category-rates')
    </div>
    <div class="mt-4 text-sm text-slate-700" data-rent-preview role="status" hidden></div>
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
                <label for="reference">Agreement reference (single stall only)</label>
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
    <button type="submit" class="btn mt-6">Save assignments</button>
</form>
@endsection
