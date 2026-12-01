<?php
namespace App\Http\Controllers;

use App\Http\Requests\ContractWorkingCopyRequest;
use App\Models\{LeaseContract, StallAssignment, Tenant};
use App\Services\ContractWorkingCopyService;
use Illuminate\Http\Request;

class ContractWorkingCopyController extends Controller
{
    public function form(Request $request, ContractWorkingCopyService $service)
    {
        $this->authorize('contracts.generate');
        $this->authorize('contracts.download');
        $input = $request->only(['tenant_id','assignment_id','start_date','end_date','execution_date']);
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
            'pdfAvailable'=>is_file((string) config('contracts.pdf_executable')),
        ])->header('Cache-Control','private, no-store');
    }

    public function download(ContractWorkingCopyRequest $request, ContractWorkingCopyService $service)
    {
        $data = $request->validated();
        if (($data['intent'] ?? null) === 'review') {
            $review = $service->inspect($request->user(), $data);
            return redirect()->route('contracts.create', $request->only(['assignment_id','start_date','end_date','execution_date'])
                + ['tenant_id'=>$review['tenant']->id], 303);
        }
        try {
            $result = $service->generate($request->user(), $data);
        } catch (\RuntimeException | \InvalidArgumentException $exception) {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $exception;
            }
            abort(503, 'The lease document could not be prepared. Check the configured DOCX or use DOCX if PDF conversion is unavailable.');
        }
        $stream = function () use ($result, $service) {
            try {
                $handle = fopen($result['path'], 'rb');
                if ($handle === false) {
                    throw new \RuntimeException('The private working copy could not be opened.');
                }
                try {
                    fpassthru($handle);
                } finally {
                    fclose($handle);
                }
            } finally {
                $service->cleanup($result['directory']);
            }
        };
        $headers = ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
            'X-Lease-Warnings'=>base64_encode(json_encode($result['warnings'], JSON_THROW_ON_ERROR))];
        if ($result['format'] === 'pdf') {
            return response()->stream($stream, 200, $headers + [
                'Content-Type'=>'application/pdf',
                'Content-Disposition'=>'inline; filename="UNISSUED-WORKING-COPY.pdf"',
            ]);
        }
        return response()->streamDownload($stream, 'UNISSUED-WORKING-COPY.docx', $headers + [
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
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
