<?php
namespace App\Http\Controllers;

use App\Http\Requests\ContractWorkingCopyRequest;
use App\Models\{StallAssignment, Tenant};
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
        $assignments = $tenant ? StallAssignment::with('stall')->where('tenant_id',$tenant->id)
            ->orderByDesc('id')->get() : collect();
        return view('contracts.working-copy', [
            'review'=>$review,'input'=>$input,'selectedTenant'=>$tenant,
            'tenants'=>Tenant::orderBy('reference')->get(['id','reference','name']),
            'assignments'=>$assignments,
            'pdfAvailable'=>is_file((string) config('contracts.pdf_executable')),
        ]);
    }

    public function download(ContractWorkingCopyRequest $request, ContractWorkingCopyService $service)
    {
        $result = $service->generate($request->user(), $request->validated());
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
        $headers = ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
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
}
