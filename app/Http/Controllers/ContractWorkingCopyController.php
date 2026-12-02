<?php
namespace App\Http\Controllers;

use App\Http\Requests\ContractWorkingCopyRequest;
use App\Models\{LeaseContract, StallAssignment, Tenant};
use App\Services\{ContractPdfConversionService, ContractWorkingCopyService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ContractWorkingCopyController extends Controller
{
    public function form(Request $request, ContractWorkingCopyService $service)
    {
        $this->authorize('contracts.generate');
        $this->authorize('contracts.download');
        $record = $request->filled('copy') && is_string($request->input('copy'))
            ? $service->record($request->user(), $request->input('copy')) : null;
        $input = $record['selection'] ?? $request->only(['tenant_id','assignment_id','start_date','end_date','execution_date']);
        $review = !empty($input['tenant_id']) || !empty($input['assignment_id'])
            ? $service->inspect($request->user(), $input) : null;
        $tenant = $review['tenant'] ?? null;
        $details = $review ? $this->details($review, $input) : [];
        $correctionUrl = $review && $review['assignment'] && $review['assignment']->status === 'active' &&
            $request->user()->can('assignments.manage') && in_array('Business details differ from the saved rental assessment',$review['warnings'],true)
            ? route('assignments.correct-initial',$review['assignment']) : null;
        if ($request->expectsJson()) {
            return response()->json(['details'=>$details,'warnings'=>$review['warnings'] ?? [],'correctionUrl'=>$correctionUrl])
                ->header('Cache-Control','private, no-store');
        }
        $assignments = $tenant ? StallAssignment::with('stall')->where('tenant_id',$tenant->id)
            ->orderByDesc('id')->get() : collect();
        return response()->view('contracts.working-copy', [
            'review'=>$review,'input'=>$input,'selectedTenant'=>$tenant,
            'details'=>$details,'correctionUrl'=>$correctionUrl,
            'tenants'=>Tenant::active()->orderBy('reference')->get(['id','reference','name']),
            'assignments'=>$assignments,
            'document'=>$record ? $this->documentLinks($record, $request) : null,
            'generationKey'=>(string) Str::uuid(),
        ])->header('Cache-Control','private, no-store');
    }

    public function store(ContractWorkingCopyRequest $request, ContractWorkingCopyService $service)
    {
        $data = $request->validated();
        if (($data['intent'] ?? null) === 'review') {
            $review = $service->inspect($request->user(), $data);
            return redirect()->route('contracts.create', $request->only(['assignment_id','start_date','end_date','execution_date'])
                + ['tenant_id'=>$review['tenant']->id], 303);
        }
        try {
            $result = $service->generate($request->user(), $data);
        } catch (\Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface || $exception instanceof ValidationException) {
                throw $exception;
            }
            Log::warning('Lease document generation failed.', ['failure_type'=>get_class($exception)]);
            $message = 'The lease document could not be prepared. Ask your administrator to check the configured lease template and private storage.';
            return $request->expectsJson()
                ? response()->json(['message'=>$message], 503)->header('Cache-Control', 'private, no-store')
                : back()->withInput()->withErrors(['document'=>$message]);
        }
        return $this->documentResponse($request, $result, 201);
    }

    public function retryPdf(Request $request, string $copy, ContractWorkingCopyService $service)
    {
        return $this->documentResponse($request, $service->retryPdf($request->user(), $copy), 200);
    }

    public function preview(Request $request, string $copy, ContractWorkingCopyService $service)
    {
        $this->authorize('contracts.print');
        $document = $service->record($request->user(), $copy);
        $path = ContractPdfConversionService::verifiedPreview(dirname($document['path']));
        abort_unless($path, 404, 'The PDF is unavailable. Retry PDF preview from the lease page.');
        return response()->file($path, [
            'Content-Type'=>'application/pdf', 'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ])->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $document['filename'].'.pdf');
    }

    public function download(Request $request, string $copy, ContractWorkingCopyService $service)
    {
        $document = $service->record($request->user(), $copy);
        return response()->download($document['path'], $document['filename'].'.docx', [
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    private function documentResponse(Request $request, array $document, int $status)
    {
        $links = $this->documentLinks($document, $request);
        return $request->expectsJson()
            ? response()->json($links, $status)->header('Cache-Control', 'private, no-store')
            : redirect()->to($links['resultUrl'], 303);
    }

    private function documentLinks(array $document, Request $request): array
    {
        $id = $document['id'];
        $mayPreview = $request->user()->can('contracts.print');
        return [
            'resultUrl'=>route('contracts.create', ['copy'=>$id]),
            'nextGenerationKey'=>(string) Str::uuid(),
            'previewUrl'=>$document['pdf'] ? route('contracts.working-copies.preview', $id) : null,
            'retryUrl'=>$mayPreview ? route('contracts.working-copies.retry', $id) : null,
            'downloadUrl'=>route('contracts.working-copies.download', $id),
            'warnings'=>$document['warnings'],
            'message'=>$mayPreview && !$document['pdf']
                ? 'The DOCX is ready. PDF conversion failed. Retry PDF preview or download the DOCX.' : null,
        ];
    }

    public function historicalDraft(LeaseContract $contract)
    {
        $this->authorize('contracts.generate');
        $this->authorize('contracts.download');
        return redirect()->route('contracts.create', [
            'tenant_id'=>$contract->tenant_id, 'assignment_id'=>$contract->stall_assignment_id,
            'start_date'=>$contract->start_date, 'end_date'=>$contract->end_date,
            'execution_date'=>$contract->execution_date,
        ], 303);
    }

    private function details(array $review, array $input): array
    {
        $snapshot = $review['snapshot'];
        return [
            'tenant'=>['label'=>'Tenant','value'=>$review['tenant']->name],
            'reference'=>['label'=>'Tenant reference','value'=>$review['tenant']->reference],
            'business'=>['label'=>'Business','value'=>$review['businessName']],
            'stall'=>['label'=>'Stall','value'=>$snapshot['stall_code']],
            'section'=>['label'=>'Section','value'=>$review['section']],
            'area'=>['label'=>'Floor area','value'=>$snapshot['floor_area'] === null ? null : $snapshot['floor_area'].' sq. m.'],
            'rent'=>[
                'label'=>$review['fixedBillingDays'] ? 'Recorded '.$review['fixedBillingDays'].'-day base rent' : 'Recorded monthly base rent',
                'value'=>$review['rentalAmount'] === null ? null : 'PHP '.$review['rentalAmount'],
            ],
            'start'=>['label'=>'Commencement date','value'=>$input['start_date'] ?? null],
            'end'=>['label'=>'Expiration date','value'=>$input['end_date'] ?? null],
        ];
    }
}
