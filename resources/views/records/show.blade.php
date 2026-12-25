@extends('layouts.app')
@section('title',$record->name ?: ($record->code ?: $spec['label']))
@section('actions')@can('update',$record)<a class="btn" href="{{ route('records.edit',[$type,$record->id]) }}">Edit record</a>@endcan @endsection
@section('content')<section class="panel max-w-4xl"><dl>@foreach($spec['fields'] as $key=>$meta)<div class="detailrow"><dt>{{ $meta[0] }}</dt><dd>@if($meta[1]==='relation')@php($relatedName = optional($meta[2]::find($record->$key))->name){{ $relatedName !== null && $relatedName !== '' ? $relatedName : '—' }}@else{{ $key==='location_type' ? ($record->location_type ? ucfirst($record->location_type) : 'Unclassified') : ($record->$key ?: '—') }}@endif</dd></div>@endforeach</dl></section>@if($type==='tenants')<section class="panel mt-5"><h2>Businesses and assignment history</h2><div class="flex flex-wrap gap-3 my-4">@foreach($record->businesses as $business)<a class="btn secondary" href="{{ route('records.show',['businesses',$business->id]) }}">{{ $business->name }}</a>@endforeach</div>@foreach($record->assignments()->with('stall','agreement.assessment')->latest('start_date')->get() as $a)<div class="detailrow"><dt>{{ $a->stall->code }} · {{ $a->status }}<br>{{ $a->start_date }} – {{ $a->end_date ?: 'Ongoing' }}</dt><dd>{{ optional($a->agreement)->reference }}<br>PHP {{ number_format((float)optional($a->agreement)->monthly_amount,2) }} / {{ optional(optional($a->agreement)->assessment)->isFixedDays() ? $a->agreement->assessment->billing_days.' days' : 'month' }}</dd></div>@endforeach<div class="flex flex-wrap gap-3 mt-5">@can('billing.view')<a class="btn secondary" href="{{ route('billing.index',['tenant_id'=>$record->id]) }}">Billing history</a><a class="btn secondary" href="{{ route('receivables',['tenant_id'=>$record->id]) }}">Outstanding balances</a>@endcan @can('payments.view')<a class="btn secondary" href="{{ route('payments.index',['tenant_id'=>$record->id]) }}">Payments</a>@endcan @can('reports.personal')<a class="btn secondary" href="{{ route('reports.show',['type'=>'tenant-statement','tenant_id'=>$record->id]) }}">Statement of account</a>@endcan</div></section>@endif
@if($type === 'categories')
    @can('rates.view')
    <section class="panel max-w-4xl mt-5">
        <h2>Inherited rental rates</h2>
        @if($inheritedRate && $inheritedRate->minimum_rate !== null && $inheritedRate->maximum_rate !== null)
            <p>Inner minimum PHP {{ $inheritedRate->minimum_rate }} · Outer maximum PHP {{ $inheritedRate->maximum_rate }} per sq. m/day</p>
        @else
            <p>Choose a parent with one usable inherited rental rate.</p>
        @endif
    </section>
    @endcan
@endif
@if($type==='stalls')
@can('rates.view')
<section class="panel max-w-4xl mt-5">
    <h2>Current stall rent</h2>
    <p>Parent business category {{ optional(optional($record->category)->businessCategory)->name ?? 'Mapping needed' }}</p>
    @isset($stallRate)
        <p>PHP {{ $stallRate['rental_rate_sqm'] }} per sq. m/day × {{ $stallRate['floor_area'] }} sq. m = PHP {{ $stallRate['daily_rental'] }} per day.</p>
    @else
        <p>{{ $stallRateIssue }}</p>
    @endisset
</section>
@endcan
@include('stalls.assignment-summary',['assignment'=>$record->currentAssignment])<a class="btn secondary mt-5" href="{{ route('map',['market_id'=>$record->market_id]) }}">View on market map</a>@can('assignments.view')<a class="btn secondary mt-5" href="{{ route('assignments.index',['stall_id'=>$record->id]) }}">Assignment history</a>@endcan @endif @endsection
