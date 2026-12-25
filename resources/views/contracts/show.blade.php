@extends('layouts.app')
@section('title','Lease Contract '.$contract->control_number)
@section('subtitle','Preserved original documents and authorized contract transitions.')
@section('content')
@if($snapshotUnavailable)<p class="notice mb-5">The saved contract details are unavailable. The preserved original remains available to authorized users.</p>@endif
<div class="grid xl:grid-cols-2 gap-5"><section class="panel"><h2>Contract summary</h2><dl>@foreach(['Tenant'=>($snapshot['lessee_full_name']??($snapshotUnavailable ? 'Unavailable' : $contract->tenant->name)),'Tenant reference'=>($snapshot['tenant_reference']??($snapshotUnavailable ? 'Unavailable' : $contract->tenant->reference)),'Stall'=>($contract->assessment->stall_code ?? $contract->assignment->stall->code),'Status'=>ucfirst($contract->status),'Lease period'=>$contract->start_date.' – '.$contract->end_date,'Execution date'=>$contract->execution_date,'Template version'=>$contract->template->version,'Permitted goods'=>$contract->permitted_goods,'Approval reference'=>$contract->visual_review_reference,'Closure reason'=>$contract->reason] as $label=>$value)<div class="detailrow"><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach</dl><a class="text-blue-800 underline" href="{{ route('records.show',['type'=>'tenants','id'=>$contract->tenant_id]) }}">Open tenant profile</a></section>
<section class="panel"><h2>Rental breakdown</h2>
@if($contract->assessment)
<p class="mb-3 text-sm">{{ $contract->assessment->period }} reference month · {{ $contract->assessment->business_category_name }} · {{ ucfirst($contract->assessment->location_type) }}</p>
<p class="mb-3 text-sm">Rate reference {{ $contract->assessment->basis['rate_reference'] }} · Policy reference {{ $contract->assessment->basis['policy_reference'] }}</p>
@else
<p class="mb-3 text-sm">Legacy recorded rental basis</p>
@endif
<dl>@foreach(['floor_area'=>'Floor area (sq. m.)','rental_rate_sqm'=>'Daily rate / sq. m.','daily_rental'=>'Daily rental','daily_cusa'=>'Daily CUSA','billing_days'=>'Billing days','monthly_rental'=>'Monthly base rental','monthly_cusa'=>'Monthly CUSA','total_monthly_rental_cusa'=>'Monthly total','advance_rental'=>'Two months advance','security_deposit'=>'Security deposit','total_initial_payment'=>'Initial advance and deposit'] as $key=>$label)<div class="detailrow"><dt>{{ $label }}</dt><dd>{{ $contract->$key }}</dd></div>@endforeach</dl></section></div>
<section class="panel mt-5">
    <h2>Original documents</h2>
    <div class="flex flex-wrap gap-3 mt-4"><x-record-actions>
        @can('contracts.download')
            @if($contract->pdf_path || $cachedPreview)
                <a data-action-icon="file" class="btn secondary" href="{{ route('contracts.preview', $contract) }}" target="_blank" rel="noopener">View PDF <span class="sr-only">(opens in a new tab)</span></a>
            @elseif($contract->docx_path)
                @can('contracts.print')
                    <form method="post" action="{{ route('contracts.preview.prepare', $contract) }}" target="_blank" rel="noopener">
                        @csrf
                        <button data-action-icon="file" type="submit" class="btn secondary">View PDF <span class="sr-only">(opens in a new tab)</span></button>
                    </form>
                @endcan
            @endif
            @if($contract->docx_path)
                <a data-action-icon="download" class="btn secondary" href="{{ route('contracts.download', [$contract, 'docx']) }}">Download DOCX</a>
            @endif
            @if($contract->signed_path)
                <a data-action-icon="download" data-action-label="Download signed copy" class="btn secondary" href="{{ route('contracts.download', [$contract, 'signed']) }}">Signed copy</a>
            @endif
        @endcan
    </x-record-actions></div>
</section>
@if($contract->status==='draft')@can('contracts.generate')@can('contracts.download')
<p class="notice mt-5"><a class="text-blue-800 underline" href="{{ route('contracts.create',['assignment_id'=>$contract->stall_assignment_id,'start_date'=>$contract->start_date,'end_date'=>$contract->end_date,'execution_date'=>$contract->execution_date]) }}">Generate Lease Contract</a> using the saved draft dates. The generated file is unissued.</p>
@endcan @endcan @endif
@if($contract->status==='ready')@can('contracts.approve')<form class="panel mt-5" method="post" action="{{ route('contracts.action',[$contract,'approve']) }}">@csrf<h2>Authorized visual review</h2><label for="visual_review_reference">Review / approval reference</label><input required id="visual_review_reference" name="visual_review_reference"><label><input required type="checkbox" name="visual_review_confirmed" value="1"> I verified every page against the source: nine pages, legal wording, logo, fields, table layout, signatures and notarial blanks.</label><button class="btn mt-3">Approve reviewed document</button></form>@endcan @can('contracts.issue')<form method="post" action="{{ route('contracts.action',[$contract,'issue']) }}" class="panel mt-5" data-confirm="Issue approved lease contract?">@csrf<button class="btn">Issue contract</button></form>@endcan @endif
@if($contract->status==='issued')@can('contracts.upload_signed')<form method="post" enctype="multipart/form-data" action="{{ route('contracts.upload',$contract) }}" class="panel mt-5">@csrf<h2>Executed signed copy</h2><label for="signed_file">PDF, JPG or PNG · up to 15 MB</label><input id="signed_file" type="file" required name="signed_file" accept="application/pdf,image/jpeg,image/png"><button class="btn mt-3">Upload signed contract</button></form>@endcan @endif
@can('contracts.issue')@foreach(['signed'=>'activate','active'=>'expire'] as $status=>$action)@if($contract->status===$status)<form method="post" class="mt-5" action="{{ route('contracts.action',[$contract,$action]) }}" data-confirm="{{ ucfirst($action) }} contract?">@csrf<button class="btn">{{ ucfirst($action) }} contract</button></form>@endif @endforeach @endcan
@if(!in_array($contract->status,['void','expired','terminated']))@can('contracts.void')<form class="panel mt-5" method="post" action="{{ route('contracts.action',[$contract,'void']) }}" data-confirm="Void this contract and retain its history?">@csrf<h2>Close or correct this contract</h2><label for="reason">Reason (at least 10 characters)</label><textarea required minlength="10" maxlength="1000" id="reason" name="reason"></textarea><div class="flex flex-wrap gap-3 mt-3"><button class="btn danger">Void contract</button><button class="btn secondary" data-confirm="Terminate this contract and retain its history?" formaction="{{ route('contracts.action',[$contract,'terminate']) }}">Terminate contract</button></div></form>@endcan @endif
<section class="panel mt-5"><h2 id="contract-activity">Contract activity history</h2><div class="tablewrap" role="region" aria-labelledby="contract-activity" tabindex="0"><table><thead><tr><th>Time</th><th>Action</th><th>Responsible account</th></tr></thead><tbody>@foreach($activities as $activity)<tr><td>{{ $activity->created_at }}</td><td>{{ $activity->action }}</td><td>{{ $activity->actor->name ?? 'System' }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
