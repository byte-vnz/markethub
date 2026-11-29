<?php
namespace App\Services;

use App\Models\{RentalOverride, StallAssignment, Tenant, User};
use Carbon\Carbon;
use Illuminate\Support\Facades\{File, Log, Schema, Storage, Validator};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class ContractWorkingCopyService
{
    public function inspect(User $actor, array $input): array
    {
        $this->authorize($actor, $input['format'] ?? 'docx');
        $data = Validator::make($input, [
            'tenant_id'=>'required_without:assignment_id|nullable|integer|exists:tenants,id',
            'assignment_id'=>'nullable|integer|exists:stall_assignments,id',
            'start_date'=>'nullable|date_format:Y-m-d',
            'end_date'=>'nullable|date_format:Y-m-d',
            'execution_date'=>'nullable|date_format:Y-m-d',
            'format'=>'nullable|in:docx,pdf',
        ])->validate();
        if (!empty($data['start_date']) && !empty($data['end_date']) &&
            $data['end_date'] <= $data['start_date']) {
            throw ValidationException::withMessages(['end_date'=>'The expiration date must follow the commencement date when both are supplied.']);
        }
        $assignment = isset($data['assignment_id'])
            ? StallAssignment::with(['tenant','stall.section','business','agreement.assessment'])->findOrFail($data['assignment_id'])
            : null;
        $tenant = isset($data['tenant_id']) ? Tenant::findOrFail($data['tenant_id'])
            : ($assignment ? $assignment->tenant : null);
        if (!$tenant || ($assignment && (int) $assignment->tenant_id !== (int) $tenant->id)) {
            throw ValidationException::withMessages(['assignment_id'=>'Choose an assignment belonging to the selected tenant.']);
        }

        $tenantData = app(TenantDataService::class)->contractData($tenant, $assignment);
        $assessment = $assignment && $assignment->agreement ? $assignment->agreement->assessment : null;
        $monthlyAssessment = $assessment && $assessment->purpose === 'initial' && !$assessment->isFixedDays()
            ? $assessment : null;
        $overrideHistoryAvailable = !$monthlyAssessment || Schema::hasTable('rental_overrides');
        $overrideMayApply = $monthlyAssessment && $overrideHistoryAvailable && RentalOverride::where('stall_assignment_id',$assignment->id)
            ->covering($data['start_date'] ?? '1000-01-01',$data['end_date'] ?? null)->exists();
        $rentAssessment = !$overrideHistoryAvailable || $overrideMayApply ? null : $monthlyAssessment;
        $stall = $assignment ? $assignment->stall : null;
        $business = $assignment ? $assignment->business : null;
        $savedBusiness = $assessment && is_array($assessment->snapshot)
            ? ($assessment->snapshot['business'] ?? []) : [];
        $trade = $business ? $business->line_of_business : ($savedBusiness['line_of_business'] ?? null);
        $goods = $business ? $business->permitted_goods : ($savedBusiness['permitted_goods'] ?? null);
        $description = trim(implode(' / ', array_filter([$trade, $goods], function ($value) {
            return $value !== null && trim((string) $value) !== '';
        })));
        $basis = $assessment && is_array($assessment->basis) ? $assessment->basis : [];
        $section = $assessment ? ($assessment->market_section_name ?: ($basis['stall_section_name'] ?? null))
            : ($stall && $stall->section ? $stall->section->name : null);
        $category = $assessment ? $assessment->business_category_name
            : ($business && $business->businessCategory ? $business->businessCategory->name : null);
        $location = $assessment ? $assessment->location_type : ($stall ? $stall->location_type : null);
        $stallCategory = trim(implode(' / ', array_filter([$section, $category,
            $location ? ucfirst($location) : null], function ($value) {
                return $value !== null && trim((string) $value) !== '';
            })));
        $start = $data['start_date'] ?? null;
        $end = $data['end_date'] ?? null;
        $execution = $data['execution_date'] ?? null;
        $snapshot = array_merge($tenantData, [
            'contract_control_no'=>'UNISSUED WORKING COPY',
            'lessor_name'=>'HON. ART JOSEPH FRANCIS MERCADO',
            'lessor_id_type'=>null, 'lessor_id_number'=>null,
            'lessor_id_date_place_issued'=>null,
            'stall_code'=>$assessment ? $assessment->stall_code : ($stall ? $stall->code : null),
            'stall_category'=>$stallCategory ?: null,
            'stall_location'=>$location ? ucfirst($location) : null,
            'floor_area'=>$assessment ? $assessment->floor_area : ($stall ? $stall->area : null),
            'permitted_goods'=>$description ?: null,
            'rental_rate_sqm'=>$rentAssessment ? $rentAssessment->rental_rate_sqm : null,
            'daily_rental'=>$rentAssessment ? $rentAssessment->daily_rental : null,
            'monthly_rental'=>$rentAssessment ? $rentAssessment->monthly_rental : null,
            'advance_rental'=>$rentAssessment ? $rentAssessment->advance_rental : null,
            'security_deposit'=>$rentAssessment ? $rentAssessment->security_deposit : null,
            'lease_period'=>$start || $end ? ($start ?: '__________').' – '.($end ?: '__________') : null,
            'execution_day'=>$execution ? Carbon::parse($execution)->format('j') : null,
            'execution_month'=>$execution ? Carbon::parse($execution)->format('F') : null,
            'execution_year'=>$execution ? Carbon::parse($execution)->format('Y') : null,
        ]);
        foreach (['floor_area','rental_rate_sqm','daily_rental','monthly_rental','advance_rental','security_deposit'] as $key) {
            if ($snapshot[$key] !== null) {
                $snapshot[$key] = (string) $snapshot[$key];
            }
        }
        $warnings = [];
        foreach (['lessee_full_name'=>'Tenant name','residential_address'=>'Tenant residential address',
            'contact_number'=>'Tenant contact number','government_id_type'=>'Government ID type',
            'government_id_number'=>'Government ID number','id_date_place_issued'=>'Government ID issuance details'] as $key=>$label) {
            if (trim((string) ($snapshot[$key] ?? '')) === '') {
                $warnings[] = $label;
            }
        }
        if (!in_array($snapshot['civil_status'] ?? null, ['Single','Married'], true)) {
            $warnings[] = 'Civil status supported by the source template';
        }
        if (!$assignment) {
            $warnings[] = 'Stall assignment';
        }
        if (trim((string) $snapshot['stall_code']) === '') {
            $warnings[] = 'Stall code';
        }
        if (trim((string) $snapshot['stall_category']) === '') {
            $warnings[] = 'Stall classification';
        }
        if (trim((string) $snapshot['floor_area']) === '') {
            $warnings[] = 'Stall area';
        }
        if (trim((string) $category) === '') {
            $warnings[] = 'Business category';
        }
        if (!$assessment) {
            $warnings[] = 'Approved rental assessment';
        } elseif (!$monthlyAssessment) {
            $warnings[] = 'Monthly rental basis for this assignment';
        }
        if ($overrideMayApply) {
            $warnings[] = 'Approved manual rent may apply to the selected term';
        }
        if (!$overrideHistoryAvailable) {
            $warnings[] = 'Rental override history is unavailable for this assignment';
        }
        if (trim((string) $snapshot['monthly_rental']) === '') {
            $warnings[] = 'Monthly rental amount';
        }
        if (trim((string) $snapshot['permitted_goods']) === '') {
            $warnings[] = 'Business or permitted goods';
        }
        if ($assessment && $business && InitialAssignmentCorrectionService::materialChanges(
            InitialAssignmentCorrectionService::changes($assessment,$business))) {
            $warnings[] = 'Business details differ from the saved rental assessment';
        }
        foreach (['start_date'=>'Contract commencement date','end_date'=>'Contract expiration date',
            'execution_date'=>'Contract execution date'] as $key=>$label) {
            if (empty($data[$key])) {
                $warnings[] = $label;
            }
        }
        return ['tenant'=>$tenant,'assignment'=>$assignment,'snapshot'=>$snapshot,
            'warnings'=>$warnings,'format'=>$data['format'] ?? 'docx'];
    }

    public function generate(User $actor, array $input): array
    {
        $review = $this->inspect($actor, $input);
        $this->pruneStale();
        $source = config('contracts.source_path');
        if (!is_file($source) || hash_file('sha256', $source) !== ContractTemplateService::V04_SHA256) {
            throw new \RuntimeException('The reviewed v04 source template is missing or changed.');
        }
        $directory = 'private/contract-working-copies/'.Str::uuid();
        Storage::disk('local')->makeDirectory($directory);
        $absolute = storage_path('app/'.$directory);
        try {
            $prepared = $absolute.'/prepared.docx';
            $docx = $absolute.'/working-copy.docx';
            app(ContractTemplateService::class)->prepare($source,$prepared);
            app(ContractGenerationService::class)->renderWorkingCopy($prepared,$review['snapshot'],$docx);
            $path = $docx;
            if ($review['format'] === 'pdf') {
                $path = app(ContractPdfConversionService::class)->convert($docx,$absolute);
                if (!$path) {
                    throw new \RuntimeException('PDF preview is unavailable. Download the DOCX and use Word to preview or print it.');
                }
            }
            Audit::record($actor,'contract.working_copy.generated',
                $review['assignment'] ?: $review['tenant'],[],
                ['template_version'=>'v04','format'=>$review['format'],'result'=>'generated'],
                $review['warnings'] ? 'Missing or incomplete: '.implode('; ',$review['warnings']) : 'Information complete');
            return ['path'=>$path,'directory'=>$directory,'warnings'=>$review['warnings'],
                'format'=>$review['format']];
        } catch (\Throwable $exception) {
            $this->cleanup($directory);
            Log::warning('Contract working copy generation failed.', ['failure_type'=>get_class($exception)]);
            throw $exception;
        }
    }

    public function cleanup(string $directory): void
    {
        if (!preg_match('#\Aprivate/contract-working-copies/[0-9a-f-]{36}\z#D', $directory)) {
            throw new \InvalidArgumentException('Invalid private working-copy directory.');
        }
        $absolute = storage_path('app/'.$directory);
        for ($attempt = 0; $attempt < 3 && is_dir($absolute); $attempt++) {
            Storage::disk('local')->deleteDirectory($directory);
            if (is_dir($absolute)) {
                File::deleteDirectory($absolute);
            }
            if (is_dir($absolute)) {
                usleep(100000);
            }
        }
        if (is_dir($absolute)) {
            Log::warning('Private contract working copy cleanup failed.');
        }
    }

    public function pruneStale(): int
    {
        $root = storage_path('app/private/contract-working-copies');
        if (!is_dir($root)) {
            return 0;
        }
        $removed = 0;
        $cutoff = time() - 86400;
        foreach (File::directories($root) as $absolute) {
            $name = basename($absolute);
            if (!preg_match('/\A[0-9a-f-]{36}\z/D', $name)) {
                continue;
            }
            $modified = filemtime($absolute);
            if ($modified === false || $modified > $cutoff) {
                continue;
            }
            $this->cleanup('private/contract-working-copies/'.$name);
            if (!is_dir($absolute)) {
                $removed++;
            }
        }
        return $removed;
    }

    private function authorize(User $actor, string $format): void
    {
        abort_unless($actor->active && $actor->can('contracts.generate') &&
            $actor->can($format === 'pdf' ? 'contracts.print' : 'contracts.download'),403);
    }
}
