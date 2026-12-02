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
        aria-labelledby="lease-document-actions" data-working-copy-generate data-lease-preview="{{ route('contracts.create') }}"
        data-may-preview="{{ auth()->user()->can('contracts.print') ? 'yes' : 'no' }}">
        @csrf
        <h2 id="lease-document-actions">Lease document</h2>
        <x-form-errors />
        <input type="hidden" name="tenant_id" value="{{ $selectedTenant->id }}">
        <input type="hidden" name="generation_key" value="{{ old('generation_key', $generationKey) }}">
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
        <p class="text-sm text-slate-600" id="lease-output-help">The generated file is marked unissued and available for 24 hours. @can('contracts.print')Review and print it in the PDF viewer.@endcan</p>
        <div data-generate-action @if($document)hidden @endif>
            <button type="submit" name="intent" value="generate" class="btn" aria-describedby="lease-output-help">Generate Contract</button>
        </div>
    </form>
    <section class="mt-3" aria-label="Generated lease document">
        <div data-document-actions @unless($document)hidden @endunless>
            <div class="flex flex-wrap gap-3">
                <div data-view-pdf @unless($document['previewUrl'] ?? null)hidden @endunless>
                    <a class="btn secondary" @if($document['previewUrl'] ?? null)href="{{ $document['previewUrl'] }}"@endif target="_blank" rel="noopener">
                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M6 2h8l4 4v16H6zM14 2v5h4M8 12h8m-8 4h6"/></svg>
                        View PDF <span class="sr-only">(opens in a new tab)</span>
                    </a>
                </div>
                <a class="btn secondary" data-download-docx @if($document)href="{{ $document['downloadUrl'] }}"@endif>
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M6 2h8l4 4v16H6zM14 2v5h4M8 12l2 5 2-4 2 4 2-5"/></svg>
                    Download DOCX
                </a>
                @can('contracts.print')
                    <form method="post" data-retry-pdf @if($document && !$document['previewUrl'])action="{{ $document['retryUrl'] }}" @else hidden @endif>
                        @csrf
                        <button type="submit" class="btn secondary">Retry PDF preview</button>
                    </form>
                @endcan
            </div>
        </div>
        <p class="text-sm @if($document['message'] ?? null) notice error mt-3 @endif" role="status" aria-atomic="true" data-working-copy-status>{{ $document['message'] ?? '' }}</p>
    </section>
@endif
@endsection
