<?php
namespace App\Http\Controllers;
use App\Models\{LeaseContract, ContractTemplate};
use App\Services\{LeaseContractService, Audit};
use Illuminate\Http\Request;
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
    public function show(LeaseContract $contract)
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
        return view("contracts.show", compact("contract", "activities", "snapshot", "snapshotUnavailable"));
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
        return response()->download($path, $contract->control_number . "." . $extension, [
            "Cache-Control" => "private, no-store",
            "X-Content-Type-Options" => "nosniff",
        ]);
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
