@extends('layouts.app')
@section('title',$payment->reference)
@section('subtitle','Payment record — not an official LGU receipt.')
@section('content')
@include('payments.warnings')
<section class="panel"><div class="flex flex-wrap justify-between gap-5"><div><h2>{{ $payment->tenant->name }}</h2><p>{{ $payment->payment_date }} @if($payment->method !== 'unspecified') · {{ $payment->method }} @endif</p><p>Receipt reference: {{ $payment->receipt_reference }}</p><p>Recorded receipt total, including drafts: PHP {{ $receiptTotal }}</p>
@if($payment->detail)
    <p>Stall {{ $payment->detail->assignment->stall->code }} · {{ optional($payment->detail->assignment->business)->name ?? 'Business unavailable' }}</p>
@endif
<p>{{ $payment->typeLabel() }} · {{ $payment->coverageLabel() }}</p>
@can('payments.record')
    @if($payment->status !== 'void' && !$payment->reversal)
        <a class="text-blue-800 underline" href="{{ route('payments.create', [
            'tenant_id' => $payment->tenant_id,
            'assignment_id' => optional($payment->detail)->stall_assignment_id,
            'receipt' => $payment->receiptRootId(),
        ]) }}">Add another payment to this receipt</a>
    @endif
@endcan
<p>Recorded by {{ $payment->officer->name }}</p></div><div><strong class="text-3xl">PHP {{ $payment->amount }}</strong><p class="mt-2"><span class="badge">{{ $payment->reversal?'Reversed':ucfirst($payment->status) }}</span> · {{ $payment->reconciliation_status==='confirmed'?'Treasury confirmed':'Pending reconciliation' }}</p></div></div><h3 class="mt-6">Allocations</h3>
@if($payment->allocations->isEmpty())<p>No bill allocations.</p>@endif
@foreach($payment->allocations as $a)<div class="detailrow"><a class="text-blue-800 underline" href="{{ route('billing.show',$a->bill) }}">{{ $a->bill->reference }} · {{ $a->bill->stall->code }} · {{ $a->bill->periodLabel() }}</a><strong>PHP {{ number_format((float)$a->amount,2) }}</strong></div>@endforeach @if($payment->remarks)<p class="mt-5">{{ $payment->remarks }}</p>@endif
@if($payment->status==='draft')@can('payments.post')<form method="post" action="{{ route('payments.post',$payment) }}" class="mt-6" data-confirm="Post this payment and apply allocations?">@csrf<button class="btn">Post reviewed payment</button></form>@endcan @can('payments.record')<form method="post" action="{{ route('payments.cancel',$payment) }}" class="mt-5 max-w-lg" data-confirm="Void this unposted draft?">@csrf<label for="cancel-reason">Reason for cancelling draft</label><input id="cancel-reason" name="reason" minlength="5" required><button class="btn danger mt-3">Void draft</button></form>@endcan @elseif($payment->status==='void')<div class="notice mt-5">This draft was voided without affecting balances. Its audit record is retained.</div>@can('payments.record')<a class="btn" href="{{ route('payments.create',['replacement'=>$payment->id]) }}">Record linked correction</a>@endcan @elseif(!$payment->reversal)<div class="grid md:grid-cols-2 gap-6 mt-6">@can('payments.reconcile')@if($payment->reconciliation_status!=='confirmed')<form method="post" action="{{ route('payments.reconcile',$payment) }}" data-confirm="Confirm Treasury reconciliation?">@csrf<label for="confirmation">Reconciliation reference / reason</label><input id="confirmation" name="reason" minlength="5" required><button class="btn mt-4">Confirm reconciliation</button></form>@endif @endcan @can('payments.reverse')<form method="post" action="{{ route('payments.reverse',$payment) }}" data-confirm="Reverse this posted payment?">@csrf<label for="reversal">Correction reason</label><input id="reversal" name="reason" minlength="5" required><button class="btn danger mt-4">Reverse payment</button></form>@endcan</div>@else<div class="notice mt-5">Reversed: {{ $payment->reversal->reason }} · {{ $payment->reversal->created_at }}. Original payment retained.</div>@can('payments.record')<a class="btn" href="{{ route('payments.create',['replacement'=>$payment->id]) }}">Record linked correction</a>@endcan @endif</section>@endsection
