@extends('layouts.app')
@section('title','Unissued lease working copy')
@section('subtitle','Use recorded details now; missing information remains blank and is listed for later review.')
@push('scripts')<script defer src="{{ asset('assets/contract-working-copy.js') }}"></script>@endpush
@section('content')
<p class="notice">This is an <strong>unissued working copy</strong> from the official v04 source. It cannot be approved, signed or issued through this page. Formal contracts still use their frozen approved assessment and authorized visual review.</p>

<form method="get" action="{{ route('contracts.working-copy') }}" class="panel space-y-4" aria-labelledby="working-copy-selection">
    <h2 id="working-copy-selection">Select the recorded information</h2>
    <div>
        <label for="tenant_id">Tenant</label>
        <select id="tenant_id" name="tenant_id" required>
            <option value="">Select a tenant</option>
            @foreach($tenants as $tenant)
                <option value="{{ $tenant->id }}" @if((string)old('tenant_id',$selectedTenant->id ?? '')===(string)$tenant->id) selected @endif>{{ $tenant->reference }} · {{ $tenant->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="assignment_id">Stall assignment (optional)</label>
        <p id="assignment-help" class="text-sm text-slate-600 mb-2">Select the intended stall when the tenant has several. Leaving it blank produces blank stall and rent fields.</p>
        <select id="assignment_id" name="assignment_id" aria-describedby="assignment-help">
            <option value="">No assignment selected</option>
            @foreach($assignments as $assignment)
                <option value="{{ $assignment->id }}" @if((string)old('assignment_id',$review['assignment']->id ?? '')===(string)$assignment->id) selected @endif>{{ $assignment->stall->code ?? 'Stall details unavailable' }} · {{ ucfirst($assignment->status) }} · {{ $assignment->start_date }}</option>
            @endforeach
        </select>
    </div>
    <fieldset class="grid gap-4 md:grid-cols-3">
        <legend class="font-semibold mb-2">Lease dates, if known</legend>
        @foreach(['start_date'=>'Commencement date','end_date'=>'Expiration date','execution_date'=>'Execution date'] as $key=>$label)
            <div><label for="{{ $key }}">{{ $label }} (optional)</label><input type="date" id="{{ $key }}" name="{{ $key }}" value="{{ old($key,$input[$key] ?? '') }}"></div>
        @endforeach
    </fieldset>
    <button type="submit" class="btn secondary">Review available information</button>
</form>

@if($review)
    @if($review['warnings'])
        <details class="notice mt-5" open>
            <summary class="font-semibold cursor-pointer">Incomplete Contract Information ({{ count($review['warnings']) }})</summary>
            <p class="mt-2">The working copy can still be generated. These details will remain blank or need review:</p>
            <ul class="list-disc pl-6 mt-2 space-y-1">@foreach($review['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
            <p class="mt-3"><a class="text-blue-800 underline" href="{{ route('records.show',['type'=>'tenants','id'=>$review['tenant']->id]) }}">Update tenant information</a> when available. Collapse this notice to dismiss it.</p>
        </details>
    @else
        <p class="notice success mt-5" role="status">Available contract information is complete for this working copy. It remains unissued.</p>
    @endif
    <form method="post" action="{{ route('contracts.working-copy.download') }}" class="panel mt-5" aria-labelledby="working-copy-actions" data-working-copy-download>
        @csrf
        <h2 id="working-copy-actions">Generate unissued working copy</h2>
        <p class="text-sm text-slate-600 my-3">The DOCX opens in Word for preview and printing. A later generation uses the then-current recorded information.</p>
        <input type="hidden" name="tenant_id" value="{{ $review['tenant']->id }}">
        @if($review['assignment'])<input type="hidden" name="assignment_id" value="{{ $review['assignment']->id }}">@endif
        @foreach(['start_date','end_date','execution_date'] as $key)
            @if(!empty($input[$key]))<input type="hidden" name="{{ $key }}" value="{{ $input[$key] }}">@endif
        @endforeach
        <div class="flex flex-wrap gap-3">
            <button type="submit" name="format" value="docx" class="btn">Generate and download DOCX</button>
            @if($pdfAvailable)@can('contracts.print')<button type="submit" name="format" value="pdf" class="btn secondary">Preview printable PDF</button>@endcan @endif
        </div>
        <p class="text-sm mt-3" role="status" data-working-copy-status hidden></p>
    </form>
@endif
@endsection
