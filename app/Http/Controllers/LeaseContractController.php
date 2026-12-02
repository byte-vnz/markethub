<?php
namespace App\Http\Controllers;
use App\Models\{LeaseContract, ContractTemplate};
use App\Services\{LeaseContractService, Audit, ContractPdfConversionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
class LeaseContractController extends Controller
{
    public function index(Request $r)
    {
        $this->authorize("contracts.view");
        $q = LeaseContract::with(["tenant", "assignment.stall", "template"]);
        if ($r->filled("tenant_id")) {
            $filter = $r->validate(["tenant_id" => "required|integer|exists:tenants,id"]);
            $q->where("tenant_id", $filter["tenant_id"]);
        }
        if ($r->filled("q")) {
            $search = substr($r->q, 0, 100);
            $q->where(function ($q) use ($search) {
                $q->where("control_number", "like", "%" . $search . "%")->orWhereHas(
                    "tenant",
                    function ($q) use ($search) {
                        $q->where("name", "like", "%" . $search . "%")
                            ->orWhere("reference", "like", "%" . $search . "%");
                    },
                );
            });
        }
        if ($r->filled("status")) {
            $q->where("status", $r->status);
        }
        return view("contracts.index", [
            "contracts" => $q->latest("id")->paginate(20)->withQueryString(),
        ]);
    }
    public function show(Request $request, LeaseContract $contract, LeaseContractService $service)
    {
        $this->authorize("contracts.view");
        $contract->load(["tenant", "assignment.stall", "template", "assessment"]);
        $snapshotUnavailable = false;
        try {
            $snapshot = $contract->snapshot;
        } catch (\Illuminate\Contracts\Encryption\DecryptException | \TypeError | \ErrorException $exception) {
            $snapshot = null;
            $snapshotUnavailable = true;
        }
        $activities = \App\Models\AuditLog::where("entity_type", "LeaseContract")
            ->where("entity_id", $contract->id)
            ->orderBy("id")
            ->get();
        $cachedPreview = false;
        if (!$contract->pdf_path && $contract->docx_path && $request->user()->can('contracts.download') && $request->user()->can('contracts.print')) {
            try {
                $docx = $service->privatePath($contract->docx_path, $contract->docx_checksum);
                $cachedPreview = is_file($this->previewDirectory($contract, $docx).'/preview.sha256');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                // The historical record remains readable when a private file is unavailable.
            }
        }
        return view("contracts.show", compact("contract", "activities", "snapshot", "snapshotUnavailable", "cachedPreview"));
    }
    public function transition(
        Request $r,
        LeaseContract $contract,
        $action,
        LeaseContractService $service
    ) {
        $service->transition($r->user(), $contract, $action, $r->all());
        return back()->with(
            "success",
            "Contract action recorded. Stall occupancy was not changed.",
        );
    }
    public function upload(Request $r, LeaseContract $contract, LeaseContractService $service)
    {
        $service->uploadSigned($r->user(), $contract, $r->file("signed_file"));
        return back()->with(
            "success",
            "Signed copy retained. Activation remains a separate authorized action.",
        );
    }
    public function download(
        Request $r,
        LeaseContract $contract,
        $format,
        LeaseContractService $service
    ) {
        $this->authorize($r->boolean("print") ? "contracts.print" : "contracts.download");
        abort_unless(in_array($format, ["docx", "pdf", "signed"], true), 404);
        $path = $service->privatePath(
            $contract->{$format . "_path"},
            $contract->{$format . "_checksum"},
        );
        Audit::record(
            $r->user(),
            $r->boolean("print") ? "contract.print" : "contract.download",
            $contract,
        );
        $extension = $format === "signed" ? pathinfo($path, PATHINFO_EXTENSION) : $format;
        $filename = $format === 'docx' ? $this->filename($contract).'.docx' : $contract->control_number.'.'.$extension;
        $headers = [
            "Cache-Control" => "private, no-store",
            "X-Content-Type-Options" => "nosniff",
        ];
        if ($format === 'docx') {
            $headers['Content-Type'] = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        }
        return response()->download($path, $filename, $headers);
    }

    public function preview(LeaseContract $contract, LeaseContractService $service)
    {
        $this->authorize('contracts.download');
        if ($contract->pdf_path) {
            $path = $service->privatePath($contract->pdf_path, $contract->pdf_checksum);
        } else {
            $this->authorize('contracts.print');
            $docx = $service->privatePath($contract->docx_path, $contract->docx_checksum);
            $path = ContractPdfConversionService::verifiedPreview($this->previewDirectory($contract, $docx));
            abort_unless($path, 404, 'Open the saved lease and request its PDF preview.');
        }
        return response()->file($path, [
            'Content-Type'=>'application/pdf', 'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ])->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $this->filename($contract).'.pdf');
    }

    public function preparePreview(LeaseContract $contract, LeaseContractService $service, ContractPdfConversionService $converter)
    {
        $this->authorize('contracts.download');
        $this->authorize('contracts.print');
        if (!$contract->pdf_path) {
            $docx = $service->privatePath($contract->docx_path, $contract->docx_checksum);
            $directory = $this->previewDirectory($contract, $docx);
            $pdf = ContractPdfConversionService::synchronized('lease-'.$contract->id, function () use ($converter, $docx, $directory) {
                File::ensureDirectoryExists($directory, 0700, true);
                return $converter->cached($docx, $directory);
            });
            if (!$pdf) {
                return response()->view('contracts.preview-unavailable', ['contract'=>$contract], 503)
                    ->header('Cache-Control', 'private, no-store');
            }
        }
        return redirect()->route('contracts.preview', $contract, 303);
    }

    private function previewDirectory(LeaseContract $contract, string $docx): string
    {
        return dirname($docx).'/preview-'.$contract->id.'-'.hash_file('sha256', $docx);
    }

    private function filename(LeaseContract $contract): string
    {
        $reference = $contract->tenant->reference ?? 'Tenant_'.$contract->tenant_id;
        return substr(preg_replace('/[^A-Za-z0-9_-]+/', '_', 'Lease_Contract_'.$reference.'_'.$contract->control_number), 0, 150);
    }
    public function downloadTemplate(ContractTemplate $template, LeaseContractService $service)
    {
        $this->authorize("contract_templates.manage");
        return response()->download(
            $service->privatePath($template->path, $template->checksum),
            "template-" . $template->id . ".docx",
            ["Cache-Control" => "private, no-store"],
        );
    }
}
