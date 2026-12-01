@extends('layouts.app')
@section('title','Generate Lease Contract')
@section('subtitle','Generate an unissued lease document from the recorded information.')
@push('scripts')<script defer src="{{ asset('assets/contract-working-copy.js') }}"></script>@endpush
@section('content')
<form method="get" action="{{ route('contracts.create') }}" class="panel space-y-4" aria-labelledby="lease-tenant-heading">
    <h2 id="lease-tenant-heading">{{ $review ? 'Change tenant' : 'Select a tenant' }}</h2>
    <div>
        <label for="lease-tenant">Tenant</label>
        <select id="lease-tenant" name="tenant_id" required>
            <option value="">Select a tenant</option>
            @foreach($tenants as $tenant)
                <option value="{{ $tenant->id }}" @if((int)($selectedTenant->id ?? 0)===(int)$tenant->id) selected @endif>{{ $tenant->reference }} · {{ $tenant->name }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn secondary">Load tenant</button>
</form>

@if($review)
    <section class="panel mt-5" id="lease-details" aria-labelledby="lease-details-heading">
        <h2 id="lease-details-heading">Lease Contract Details</h2>
        <dl class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($details as $key=>$detail)
                <div class="border-b border-slate-200 pb-2" data-lease-detail="{{ $key }}">
                    <dt class="text-sm text-slate-600">{{ $detail['label'] }}</dt>
                    <dd class="font-medium break-words">{{ $detail['value'] ?? '—' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
        <details class="notice mt-5" data-lease-warnings @if($review['warnings'])open @else hidden @endif>
            <summary class="font-semibold cursor-pointer" data-lease-warning-title>Incomplete Contract Information ({{ count($review['warnings']) }})</summary>
            <p class="mt-2">You can generate the lease now. Missing information will be left blank.</p>
            <ul class="list-disc pl-6 mt-2 space-y-1 sm:columns-2" data-lease-warning-list>@foreach($review['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
            <p class="mt-3" data-lease-correction @unless($correctionUrl)hidden @endunless><a class="text-blue-800 underline" @if($correctionUrl)href="{{ $correctionUrl }}"@endif>{{ $correctionUrl ? 'Review and Update Assignment Details' : '' }}</a></p>
        </details>

    <form method="post" action="{{ route('contracts.store') }}" class="panel mt-5 space-y-4"
        aria-labelledby="lease-document-actions" data-working-copy-download data-lease-preview="{{ route('contracts.create') }}">
        @csrf
        <h2 id="lease-document-actions">Lease document</h2>
        <input type="hidden" name="tenant_id" value="{{ $selectedTenant->id }}">
        <div>
            <label for="assignment_id">Stall assignment (optional)</label>
            <p id="assignment-help" class="text-sm text-slate-600 mb-2">Choose the intended stall. Leaving it blank produces blank stall and rent fields.</p>
            <select id="assignment_id" name="assignment_id" aria-describedby="assignment-help">
                <option value="">No assignment selected</option>
                @foreach($assignments as $assignment)
                    <option value="{{ $assignment->id }}" @if((int)old('assignment_id',$review['assignment']->id ?? 0)===(int)$assignment->id) selected @endif>{{ $assignment->stall->code ?? 'Stall details unavailable' }} · {{ ucfirst($assignment->status) }} · {{ $assignment->start_date }}</option>
                @endforeach
            </select>
        </div>
        <fieldset class="grid gap-4 md:grid-cols-3">
            <legend class="font-semibold mb-2">Lease dates, if known</legend>
            @foreach(['start_date'=>'Commencement date','end_date'=>'Expiration date','execution_date'=>'Execution date'] as $key=>$label)
                <div><label for="{{ $key }}">{{ $label }} (optional)</label><input type="date" id="{{ $key }}" name="{{ $key }}" value="{{ old($key,$input[$key] ?? '') }}"></div>
            @endforeach
        </fieldset>
        <button type="submit" name="intent" value="review" class="btn secondary">Refresh details</button>
        <p class="text-sm text-slate-600" id="lease-output-help">The generated file is marked unissued. @if(!$pdfAvailable)Open the DOCX in Word to preview or print it.@endif</p>
        <div class="flex flex-wrap gap-3">
            <button type="submit" name="intent" value="generate" class="btn" aria-describedby="lease-output-help">Generate Lease Contract</button>
            @can('contracts.print')
                @if($pdfAvailable)<button type="submit" name="intent" value="preview" class="btn secondary">Preview Contract (PDF)</button>@endif
                <button type="submit" name="intent" value="print" class="btn secondary" aria-describedby="lease-output-help">Print Contract</button>
            @endcan
            <a class="btn secondary !hidden" data-working-copy-file hidden>Download Contract</a>
        </div>
        <p class="text-sm" role="status" data-working-copy-status hidden></p>
    </form>
@endif
@endsection
