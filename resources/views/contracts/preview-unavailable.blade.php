@extends('layouts.app')
@section('title','Lease PDF unavailable')
@section('content')
<section class="panel space-y-4">
    <p>PDF conversion failed. The original DOCX is still available.</p>
    <div class="flex flex-wrap gap-3">
        <form method="post" action="{{ route('contracts.preview.prepare', $contract) }}">
            @csrf
            <button class="btn" type="submit">Retry PDF preview</button>
        </form>
        <a class="btn secondary" href="{{ route('contracts.download', [$contract, 'docx']) }}">Download DOCX</a>
    </div>
</section>
@endsection
