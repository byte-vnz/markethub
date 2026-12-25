@extends('layouts.app')
@section('title',$bill->reference)
@section('subtitle','Saved billing details and payment allocations.')
@section('content')<section class="panel"><div class="grid md:grid-cols-3 gap-5"><div><h2>{{ $bill->detail->basis['tenant_name'] ?? $bill->tenant->name }}</h2><p>{{ $bill->detail->basis['stall_code'] ?? $bill->assessment->stall_code ?? $bill->stall->code }} · {{ $bill->periodLabel() }}</p>
@if($bill->detail)
@include('billing.direct-summary')
@elseif($bill->assessment)
<p>{{ $bill->assessment->business_category_name }} · {{ ucfirst($bill->assessment->location_type) }} · {{ $bill->assessment->billing_days }} billing days</p>
@if($bill->assessment->isFixedDays())
<p>CUSA for records only · PHP {{ $bill->assessment->monthly_cusa }} for the period.</p>
@endif
@else
<p>Legacy monthly rent</p>
@endif
<p>Due {{ $bill->due_date }}</p></div><div><p>Total billed</p><strong class="text-2xl">PHP {{ number_format((float)$bill->total(),2) }}</strong></div><div><span class="badge">{{ $bill->billingStatus() }}</span><p class="mt-2">Outstanding: PHP {{ number_format((float)$bill->balance(),2) }}</p></div></div><h3 class="mt-6">Bill items</h3>@foreach($bill->items as $item)<div class="detailrow"><span>{{ $item->description }}</span><span>PHP {{ number_format((float)$item->amount,2) }}</span></div>@endforeach<h3 class="mt-6">Applied payments</h3>@forelse($bill->allocations as $a)<div class="detailrow"><a class="text-blue-800 underline" href="{{ route('payments.show',$a->payment) }}">{{ $a->payment->reference }}</a><span>{{ $a->payment->reversal?'Reversed':$a->payment->status }} · PHP {{ number_format((float)$a->amount,2) }}</span></div>@empty<p class="text-sm mt-2">No allocations.</p>@endforelse<h3 class="mt-6">Adjustments</h3>@forelse($bill->adjustments as $a)<div class="detailrow"><span>{{ $a->reason }} · {{ $a->approval_reference }}</span><span>PHP {{ number_format((float)$a->amount,2) }}</span></div>@empty<p class="text-sm mt-2">No adjustments.</p>@endforelse
@if($bill->status==='draft')@can('billing.post')<form class="mt-6" method="post" action="{{ route('billing.post',$bill) }}" data-confirm="Post this bill?">@csrf<button class="btn">Post reviewed bill</button></form>@endcan @else @can('payments.record')<a class="btn mt-6" href="{{ route('payments.create',['tenant_id'=>$bill->tenant_id]) }}">Record payment</a>@endcan @can('billing.adjust')<details class="mt-6"><summary class="cursor-pointer font-semibold">Apply approved adjustment</summary><form method="post" action="{{ route('billing.adjust',$bill) }}" class="max-w-lg" data-confirm="Append this approved adjustment?">@csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',(string)\Illuminate\Support\Str::uuid()) }}"><label for="amount">Signed amount (negative reduces bill)</label><input id="amount" name="amount" type="number" step="0.01" required><label for="approval">Approval reference</label><input id="approval" name="approval_reference" required><label for="reason">Reason</label><textarea id="reason" name="reason" minlength="5" required></textarea><button class="btn mt-4">Append adjustment</button></form></details>@endcan @endif</section>@endsection
