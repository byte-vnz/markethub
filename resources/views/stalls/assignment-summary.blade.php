@if($assignment)
<section class="panel mt-5 max-w-4xl"><h2>Current assignment</h2><dl>
<div class="detailrow"><dt>Assignment start</dt><dd>{{ $assignment->start_date }}</dd></div>
@can('tenants.view')
    <div class="detailrow"><dt>Tenant reference</dt><dd>{{ $assignment->tenant->reference }}</dd></div>
@endcan
@can('tenants.view')<div class="detailrow"><dt>Current tenant / business</dt><dd><a class="text-blue-800 underline" href="{{ route('records.show',['tenants',$assignment->tenant_id]) }}">{{ $assignment->tenant->name }}</a><br>{{ optional($assignment->business)->name ?: 'Individual stallholder' }}</dd></div><div class="detailrow"><dt>Current business category</dt><dd>{{ $assignment->business ? optional($assignment->business->businessCategory)->name : 'Business not linked' }}</dd></div>@endcan
@can('billing.view')
<div class="detailrow"><dt>Latest posted bill status</dt><dd>{{ optional($latestBill ?? null)->billingStatus() ?? 'No posted bill' }}</dd></div>
<div class="detailrow"><dt>Outstanding balance</dt><dd>PHP {{ $stallBalance }}</dd></div>
@if(($currentRent['computation_mode'] ?? null) === 'manual_override')
    <div class="detailrow"><dt>Approved override for {{ today()->format('Y-m') }}</dt><dd>PHP {{ $currentRent['daily_rental'] }} daily base rent</dd></div>
@endif
@php($assessment=$assignment->agreement ? $assignment->agreement->assessment : null)
@if($assessment)
<div class="detailrow"><dt>{{ $assessment->isFixedDays() ? 'Assessed fixed-day period' : 'Assessment reference month' }}</dt><dd>{{ $assessment->periodLabel() }}</dd></div>
@foreach(['business_category_name'=>'Assessed business category','location_type'=>'Assessed location','floor_area'=>'Assessed area (sq. m.)','rental_rate_sqm'=>'Initial assessed daily rate per sq. m. (PHP)','daily_rental'=>'Initial assessed daily base rent (PHP)'] as $key=>$label)<div class="detailrow"><dt>{{ $label }}</dt><dd>{{ $assessment->$key }}</dd></div>@endforeach
@if($assessment->isFixedDays())
<div class="detailrow"><dt>Period rent payable (PHP)</dt><dd>{{ $assessment->total_monthly_rental_cusa }}</dd></div>
<div class="detailrow"><dt>CUSA for records only (PHP)</dt><dd>{{ $assessment->monthly_cusa }}</dd></div>
@else
@foreach(['monthly_rental'=>'Reference monthly base rent (PHP)','monthly_cusa'=>'Reference monthly CUSA (PHP)','total_monthly_rental_cusa'=>'Reference monthly total (PHP)'] as $key=>$label)<div class="detailrow"><dt>{{ $label }}</dt><dd>{{ $assessment->$key }}</dd></div>@endforeach
@endif
<p class="text-xs text-slate-600 mt-3">These values come from the initial assessment.</p>
@can('view',$assignment->tenant)
<a class="text-blue-800 underline" href="{{ route('records.show',['tenants',$assignment->tenant_id,'tab'=>'rental','assignment_id'=>$assignment->id]) }}">View Rental Information</a>
@endcan
@elseif($assignment->agreement)<div class="detailrow"><dt>Legacy monthly agreement</dt><dd>PHP {{ $assignment->agreement->monthly_amount }}</dd></div>@endif
@endcan
@can('payments.view')
    <div class="detailrow"><dt>Last posted payment allocation</dt><dd>
        @if(isset($lastStallPayment))
            {{ $lastStallPayment->payment->payment_date }} · PHP {{ bcadd((string)$lastStallPayment->amount, '0', 2) }}
        @else
            No allocation recorded
        @endif
    </dd></div>
@endcan
</dl></section>
@isset($otherStalls)
    <section class="panel mt-5 max-w-4xl">
        <h2>Other Stalls Occupied by This Tenant</h2>
        <ul class="mt-3 space-y-2">
            @forelse($otherStalls as $other)
                <li><a class="text-blue-800 underline" href="{{ route('records.show',['stalls',$other->stall_id]) }}">{{ $other->stall->market->name }} · {{ $other->stall->code }}</a></li>
            @empty
                <li>No other occupied stalls for this business.</li>
            @endforelse
        </ul>
    </section>
@endisset
@endif
