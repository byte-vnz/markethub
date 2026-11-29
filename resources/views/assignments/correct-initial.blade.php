@extends('layouts.app')
@section('title','Review and Update Assignment Details')
@section('subtitle','Review the current business, approved rate and saved assignment basis before the first lease draft.')
@section('content')
<section class="panel space-y-4" aria-labelledby="correction-heading">
    <h2 id="correction-heading">{{ $assignment->stall->code }} · {{ $assignment->tenant->name }}</h2>
    <p>Assignment {{ $assignment->id }} has no active contract or billing obligations. The earlier assessment will remain in history.</p>
    <div class="tablewrap" role="region" aria-label="Assignment changes" tabindex="0">
        <table><thead><tr><th scope="col">Field</th><th scope="col">Saved assignment</th><th scope="col">Current business</th></tr></thead>
            <tbody>@foreach($review['changes'] as $change)<tr><th scope="row">{{ $change['label'] }}</th><td>{{ $change['original'] === '' ? '(blank)' : $change['original'] }}</td><td>{{ $change['current'] === '' ? '(blank)' : $change['current'] }}</td></tr>@endforeach</tbody></table>
    </div>
    <h3>Approved rental comparison</h3>
    <div class="tablewrap" role="region" aria-label="Rental comparison" tabindex="0">
        <table><thead><tr><th scope="col">Amount</th><th scope="col">Saved assessment</th><th scope="col">Proposed assessment</th></tr></thead>
            <tbody>@foreach(['rental_rate_sqm'=>'Rate per square meter','daily_rental'=>'Daily base rent','total_monthly_rental_cusa'=>'Reference-month total','advance_rental'=>'Advance rent','security_deposit'=>'Security deposit'] as $field=>$label)
                <tr><th scope="row">{{ $label }}</th><td>PHP {{ $review['assessment']->$field }}</td><td>PHP {{ $review['resolved'][$field] }}</td></tr>
            @endforeach</tbody></table>
    </div>
    <p>Approved rate reference: {{ $review['resolved']['rate_reference'] }}. Rental policy reference: {{ $review['resolved']['policy_reference'] }}. Confirm only after checking the proposed category and amounts.</p>
    <form method="post" action="{{ route('assignments.correct-initial.apply',$assignment) }}" aria-labelledby="correction-heading" class="space-y-4">
        @csrf
        <input type="hidden" name="fingerprint" value="{{ $review['fingerprint'] }}">
        <div><label for="correction-reason">Reason for correction *</label><textarea id="correction-reason" name="reason" required minlength="10" maxlength="1000" aria-describedby="correction-reason-help">{{ old('reason') }}</textarea><p id="correction-reason-help">Describe the verified source of the change. This reason is retained in the audit history.</p></div>
        <div><input type="checkbox" id="correction-confirmed" name="confirmed" value="1" required><label for="correction-confirmed">I reviewed the changed fields and approved rental amounts.</label></div>
        <button type="submit" class="btn">Update assignment details</button>
    </form>
</section>
@endsection
