@extends('layouts.app')
@section('title','Rental Billing')
@section('actions')
    @if($canCreate)<a class="btn" href="{{ route('billing.create', array_filter(['tenant_id' => $tenantId, 'assignment_id' => request('assignment_id')])) }}">Create Billing</a>@endif
@endsection
@section('content')
<section class="panel">
    <form class="toolbar mb-5" method="get" action="{{ route('billing.index') }}" aria-label="Filter rental bills">
        @if(request("assignment_id"))<input type="hidden" name="assignment_id" value="{{ request("assignment_id") }}">@endif
        @if(!empty($tenantId))<input type="hidden" name="tenant_id" value="{{ $tenantId }}">@endif
        <div>
            <label for="period">{{ $showFixedFilter ? 'Period start month' : 'Billing month' }}</label>
            <input id="period" type="month" name="period" value="{{ request('period') }}">
        </div>
        @if($showFixedFilter)
            <div>
                <label for="period-start">Period start date</label>
                <input id="period-start" type="date" name="period_start" value="{{ request('period_start') }}" aria-describedby="filter-period-hint">
                <p id="filter-period-hint" class="text-sm text-slate-600 mt-1">Exact date takes precedence over the month.</p>
            </div>
        @endif
        <div>
            <label for="particulars">Particulars</label>
            <select id="particulars" name="particulars">
                <option value="">All particulars</option>
                @foreach(\App\Models\RentalBillDetail::LABELS as $value => $label)
                    <option value="{{ $value }}" @if(request('particulars') === $value) selected @endif>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status">Posting status</label>
            <select id="status" name="status"><option value="">All</option><option @if(request('status')==='draft')selected @endif>draft</option><option @if(request('status')==='posted')selected @endif>posted</option></select>
        </div>
        <button class="btn secondary" type="submit">Filter</button>
    </form>
    @include('billing.table')
    <div class="mt-5">{{ $bills->links() }}</div>
</section>
@endsection
