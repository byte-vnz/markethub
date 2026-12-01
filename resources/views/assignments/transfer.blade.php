@extends('layouts.app')
@section('title','Transfer or renew assignment')
@section('subtitle','The current assignment ends before the new term begins. The new term uses the selected category rate.')
@push('scripts')
<script type="module" src="{{ asset('assets/stall-assignment.js') }}"></script>
@endpush
@section('content')
<form method="post" action="{{ route('assignments.transfer',$assignment) }}" class="panel max-w-2xl"
    data-assignment-preview="{{ route('assignments.preview') }}">
    @csrf
    <p>{{ $assignment->tenant->name }} · {{ $assignment->stall->code }}</p>
    @if($stalls->isEmpty() || $businesses->isEmpty())
        <p class="notice">Choose a classified stall and verify an active business with a category on the tenant profile before continuing.</p>
    @endif
    <label for="stall">Destination stall (same stall for renewal)</label>
    <select id="stall" name="stall_id" required>
        <option value="">Select a stall</option>
        @foreach($stalls as $s)
            <option value="{{ $s->id }}" @if(old('stall_id',$assignment->stall_id)==$s->id) selected @endif>{{ $s->market->name }} · {{ $s->code }} · {{ ucfirst($s->location_type) }}</option>
        @endforeach
    </select>
    <label for="business">Business for the new agreement</label>
    <select id="business" name="business_id" required>
        <option value="">Select a business</option>
        @foreach($businesses as $b)
            <option value="{{ $b->id }}" data-category="{{ $b->business_category_id }}" @if(old('business_id',$assignment->business_id)==$b->id) selected @endif>
                {{ $b->name ?: $b->businessCategory->name }}@if($b->name) · {{ $b->businessCategory->name }}@endif
            </option>
        @endforeach
    </select>
    @include('assignments.category-rates', ['rateCategories'=>$businesses->pluck('businessCategory')->unique('id')])
    <p class="mt-4 text-sm text-slate-700" data-rent-preview role="status" hidden></p>
    <label for="start">New start date{{ $originalInterval ? '' : ' (first day of a month)' }}</label>
    <input id="start" type="date" name="start_date" value="{{ old('start_date',$originalInterval ? '' : today()->startOfMonth()->toDateString()) }}" max="{{ today()->toDateString() }}" required
        @include('components.field-error-attributes', ['field'=>'start_date','id'=>'start','hint'=>$originalInterval ? 'transfer-start-hint' : null])>
    @if($originalInterval)
        <p class="text-sm text-slate-600 mt-1" id="transfer-start-hint">Use a {{ $originalInterval }}-day interval boundary after the original start on {{ $assignment->start_date }}. If renewing on a monthly basis, the new term must also start on the first day of a month.</p>
    @endif
    @include('components.field-error', ['field'=>'start_date','id'=>'start'])
    <label for="end">New end date (optional)</label>
    <input id="end" type="date" name="end_date" value="{{ old('end_date') }}">
    @include('assignments.billing-terms')
    <label for="reference">New agreement reference (optional)</label>
    <input id="reference" name="agreement_reference" value="{{ old('agreement_reference') }}" maxlength="120" aria-describedby="reference-hint">
    <p id="reference-hint" class="text-sm text-slate-600 mt-1">Leave blank to generate an internal agreement reference.</p>
    <label for="reason">Transfer or renewal reason</label>
    <textarea id="reason" name="reason" minlength="5" maxlength="1000" required>{{ old('reason') }}</textarea>
    <button class="btn mt-6" @if($stalls->isEmpty() || $businesses->isEmpty()) disabled @endif>Save transfer or renewal</button>
</form>
@endsection
