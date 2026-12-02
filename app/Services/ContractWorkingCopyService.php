<?php
namespace App\Services;

use App\Models\{RentalOverride, StallAssignment, Tenant, User};
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Crypt, File, Log, Schema, Storage, Validator};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class ContractWorkingCopyService
{
    private const INPUTS = ['tenant_id', 'assignment_id', 'start_date', 'end_date', 'execution_date'];
    private const LIFETIME = 86400;

    public function inspect(User $actor, array $input): array
    {
        $data = Validator::make($input, [
            'tenant_id'=>'required_without:assignment_id|nullable|integer|exists:tenants,id',
            'assignment_id'=>'nullable|integer|exists:stall_assignments,id',
            'start_date'=>'nullable|date_format:Y-m-d',
            'end_date'=>'nullable|date_format:Y-m-d',
            'execution_date'=>'nullable|date_format:Y-m-d',
        ])->validate();
        $this->authorize($actor);
        if (!empty($data['start_date']) && !empty($data['end_date']) &&
            $data['end_date'] <= $data['start_date']) {
            throw ValidationException::withMessages(['end_date'=>'The expiration date must follow the commencement date when both are supplied.']);
        }
        $assignment = isset($data['assignment_id'])
            ? StallAssignment::with(['tenant','stall.section','business','agreement.assessment'])->findOrFail($data['assignment_id'])
            : null;
        $tenant = isset($data['tenant_id']) ? Tenant::withTrashed()->findOrFail($data['tenant_id'])
            : ($assignment ? $assignment->tenant : null);
        if (!$tenant || ($assignment && (int) $assignment->tenant_id !== (int) $tenant->id)) {
            throw ValidationException::withMessages(['assignment_id'=>'Choose an assignment belonging to the selected tenant.']);
        }
        if (!$tenant->isActiveAccount()) {
            throw ValidationException::withMessages(['tenant_id'=>'Reactivate the tenant before generating a lease contract.']);
        }

        $governmentId = $tenant->governmentId();
        $tenantData = app(TenantDataService::class)->contractData($tenant, $assignment, $governmentId);
        $agreement = $assignment ? $assignment->agreement : null;
        $assessment = $agreement ? $agreement->assessment : null;
        $monthlyAssessment = $assessment && $assessment->purpose === 'initial' && !$assessment->isFixedDays()
            ? $assessment : null;
        $fixedDays = $assessment && $assessment->isFixedDays();
        $overrideHistoryAvailable = !$monthlyAssessment || Schema::hasTable('rental_overrides');
        $overrides = $monthlyAssessment && $overrideHistoryAvailable
            ? RentalOverride::where('stall_assignment_id',$assignment->id)
                ->covering($data['start_date'] ?? '1000-01-01',$data['end_date'] ?? null)->limit(2)->get()
            : collect();
        $overrideMayApply = $overrides->isNotEmpty();
        $override = $overrides->first();
        $coversTerm = $overrides->count() === 1 && isset($data['start_date'], $data['end_date'])
            && $override->effective_from <= $data['start_date']
            && ($override->lastCoveredDate() === null || $override->lastCoveredDate() >= $data['end_date']);
        $rentAssessment = !$overrideHistoryAvailable || $overrideMayApply ? null : $assessment;
        $legacyMonthlyRent = !$assessment && $agreement && $agreement->rental_rate_id !== null
            ? $agreement->monthly_amount : null;
        $stall = $assignment ? $assignment->stall : null;
        $business = $assignment ? $assignment->business : null;
        $assessmentSnapshotUnavailable = false;
        try {
            $savedBusiness = $assessment ? ($assessment->snapshot['business'] ?? []) : [];
        } catch (\Illuminate\Contracts\Encryption\DecryptException | \TypeError | \ErrorException $exception) {
            $savedBusiness = [];
            $assessmentSnapshotUnavailable = true;
        }
        $trade = $business ? $business->line_of_business : ($savedBusiness['line_of_business'] ?? null);
        $goods = $business ? $business->permitted_goods : ($savedBusiness['permitted_goods'] ?? null);
        $description = trim(implode(' / ', array_filter([$trade, $goods], function ($value) {
            return $value !== null && trim((string) $value) !== '';
        })));
        $basis = $assessment && is_array($assessment->basis) ? $assessment->basis : [];
        $section = $assessment->market_section_name ?? $basis['stall_section_name'] ?? null;
        if ($section === null || $section === '') {
            $section = $stall->section->name ?? null;
        }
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
            'lessor_id_type'=>null, 'lessor_id_number'=>null,
            'lessor_id_date_place_issued'=>null,
            'stall_code'=>$assessment ? $assessment->stall_code : ($stall ? $stall->code : null),
            'stall_category'=>$stallCategory ?: null,
            'stall_location'=>$location ? ucfirst($location) : null,
            'floor_area'=>$assessment ? $assessment->floor_area : ($stall ? $stall->area : null),
            'permitted_goods'=>$description ?: null,
            'rental_rate_sqm'=>$coversTerm ? $override->override_rate_per_sqm : ($rentAssessment->rental_rate_sqm ?? null),
            'daily_rental'=>$coversTerm ? $override->proposed_daily_rental : ($rentAssessment->daily_rental ?? null),
            'monthly_rental'=>$fixedDays ? null : ($rentAssessment ? $rentAssessment->monthly_rental : $legacyMonthlyRent),
            'recorded_period_rental'=>$fixedDays && $rentAssessment ? $rentAssessment->monthly_rental : null,
            'advance_rental'=>!$fixedDays && $rentAssessment ? $rentAssessment->advance_rental : null,
            'security_deposit'=>!$fixedDays && $rentAssessment ? $rentAssessment->security_deposit : null,
            'lease_period'=>$start || $end ? ($start ?: '__________').' – '.($end ?: '__________') : null,
            'execution_day'=>$execution ? Carbon::parse($execution)->format('j') : null,
            'execution_month'=>$execution ? Carbon::parse($execution)->format('F') : null,
            'execution_year'=>$execution ? Carbon::parse($execution)->format('Y') : null,
        ]);
        foreach (['floor_area','rental_rate_sqm','daily_rental','monthly_rental','recorded_period_rental','advance_rental','security_deposit'] as $key) {
            if ($snapshot[$key] !== null) {
                $snapshot[$key] = (string) $snapshot[$key];
            }
        }
        $warnings = [];
        foreach (['lessee_full_name'=>'Tenant name','residential_address'=>'Tenant residential address',
            'contact_number'=>'Tenant contact number','government_id_type'=>'Government ID type',
            'government_id_number'=>$governmentId['unreadable'] ? 'Saved government ID number is unavailable' : 'Government ID number',
            'id_date_place_issued'=>'Government ID issuance details'] as $key=>$label) {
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
        if ($coversTerm) {
            $warnings[] = 'Monthly rent for the recorded manual rate is unavailable';
        } elseif ($overrideMayApply) {
            $warnings[] = 'Approved manual rent may apply to the selected term';
        }
        if (!$overrideHistoryAvailable) {
            $warnings[] = 'Rental override history is unavailable for this assignment';
        }
        $rentalAmount = $fixedDays ? $snapshot['recorded_period_rental'] : $snapshot['monthly_rental'];
        if ($rentalAmount === null) {
            $warnings[] = $fixedDays ? 'Recorded period rental amount' : 'Monthly rental amount';
        }
        if (trim((string) $snapshot['permitted_goods']) === '') {
            $warnings[] = 'Business or permitted goods';
        }
        if ($assessmentSnapshotUnavailable) {
            $warnings[] = 'Saved assessment business details are unavailable';
        }
        if (!$assessmentSnapshotUnavailable && $assessment && $business && InitialAssignmentCorrectionService::materialChanges(
            InitialAssignmentCorrectionService::changes($assessment,$business))) {
            $warnings[] = 'Business details differ from the saved rental assessment';
        }
        foreach (['start_date'=>'Contract commencement date','end_date'=>'Contract expiration date',
            'execution_date'=>'Contract execution date'] as $key=>$label) {
            if (empty($data[$key])) {
                $warnings[] = $label;
            }
        }
        return [
            'tenant'=>$tenant, 'assignment'=>$assignment, 'snapshot'=>$snapshot, 'warnings'=>$warnings,
            'businessName'=>$business->name ?? $savedBusiness['name'] ?? null,
            'section'=>$section, 'rentalAmount'=>$rentalAmount,
            'fixedBillingDays'=>$fixedDays && $assessment->billing_days > 0 ? $assessment->billing_days : null,
        ];
    }

    public function generate(User $actor, array $input): array
    {
        $this->authorize($actor);
        $id = strtolower($input['generation_key'] ?? (string) Str::uuid());
        $directory = $this->directory($id);
        $absolute = storage_path('app/'.$directory);
        $selection = [];
        foreach (self::INPUTS as $field) {
            if (isset($input[$field]) && $input[$field] !== '') {
                $selection[$field] = (string) $input[$field];
            }
        }
        $fingerprint = hash('sha256', json_encode($selection, JSON_THROW_ON_ERROR));

        return ContractPdfConversionService::synchronized($id, function () use ($actor, $id, $directory, $absolute, $selection, $fingerprint) {
            if (is_file($absolute.'/record.enc')) {
                $record = $this->record($actor, $id);
                abort_unless(hash_equals($record['fingerprint'], $fingerprint), 409,
                    'The lease selection changed. Reload the form to generate a new copy.');
                return $record;
            }
            $review = $this->inspect($actor, $selection);
            File::ensureDirectoryExists($absolute, 0700, true);
            try {
                $prepared = $absolute.'/prepared.docx';
                $docx = $absolute.'/working-copy.docx';
                app(ContractTemplateService::class)->prepareDefault(
                    (string) config('contracts.source_path'), $prepared, $review['fixedBillingDays']
                );
                app(ContractGenerationService::class)->renderWorkingCopy($prepared, $review['snapshot'], $docx);
                File::delete($prepared);
                $filename = 'Lease_Contract_'.$review['tenant']->reference;
                if ($review['assignment']) {
                    $stallCode = $review['snapshot']['stall_code'];
                    $filename .= '_'.($stallCode === null || $stallCode === '' ? 'Assignment' : $stallCode).'_'.$review['assignment']->id;
                }
                $metadata = [
                    'actor_id'=>(int) $actor->id,
                    'selection'=>$selection + ['tenant_id'=>(string) $review['tenant']->id],
                    'fingerprint'=>$fingerprint,
                    'checksum'=>hash_file('sha256', $docx),
                    'filename'=>substr(preg_replace('/[^A-Za-z0-9_-]+/', '_', $filename), 0, 150),
                    'warnings'=>$review['warnings'],
                ];
                $encrypted = Crypt::encryptString(json_encode($metadata, JSON_THROW_ON_ERROR));
                if (!$metadata['checksum'] || file_put_contents($absolute.'/record.tmp', $encrypted) !== strlen($encrypted)) {
                    throw new \RuntimeException('Private document record could not be written.');
                }
                Audit::record($actor, 'contract.working_copy.generated', $review['assignment'] ?: $review['tenant'], [],
                    ['template_version'=>'v04', 'format'=>'docx', 'result'=>'generated'],
                    $review['warnings'] ? 'Missing or incomplete: '.implode('; ', $review['warnings']) : 'Information complete');
                if (!rename($absolute.'/record.tmp', $absolute.'/record.enc')) {
                    throw new \RuntimeException('Private document record could not be retained.');
                }
            } catch (\Throwable $exception) {
                $this->cleanup($directory);
                throw $exception;
            }
            if ($actor->can('contracts.print')) {
                app(ContractPdfConversionService::class)->cached($docx, $absolute);
            }
            return $this->record($actor, $id);
        });
    }

    public function record(User $actor, string $id): array
    {
        $this->authorize($actor);
        $directory = $this->directory($id);
        $manifest = storage_path('app/'.$directory.'/record.enc');
        abort_unless(is_file($manifest), 404);
        try {
            $metadata = json_decode(Crypt::decryptString(File::get($manifest)), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException $exception) {
            abort(409, 'The saved document information could not be verified.');
        }
        abort_unless($metadata['actor_id'] === (int) $actor->id, 404);
        abort_if(filemtime($manifest) < time() - self::LIFETIME, 410, 'This working copy expired. Generate a new copy.');
        $path = app(LeaseContractService::class)->privatePath($directory.'/working-copy.docx', $metadata['checksum']);
        return $metadata + [
            'id'=>$id, 'directory'=>$directory, 'path'=>$path,
            'pdf'=>$actor->can('contracts.print') && is_file(dirname($path).'/preview.sha256'),
        ];
    }

    public function retryPdf(User $actor, string $id): array
    {
        abort_unless($actor->can('contracts.print'), 403);
        return ContractPdfConversionService::synchronized($id, function () use ($actor, $id) {
            $record = $this->record($actor, $id);
            $record['pdf'] = app(ContractPdfConversionService::class)->cached($record['path'], dirname($record['path'])) !== null;
            return $record;
        });
    }

    private function directory(string $id): string
    {
        abort_unless(Str::isUuid($id) && $id === strtolower($id), 404);
        return config('contracts.working_copy_root').'/'.$id;
    }

    public function cleanup(string $directory): void
    {
        if ($directory !== $this->directory(basename($directory))) {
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
        $root = storage_path('app/'.config('contracts.working_copy_root'));
        if (!is_dir($root)) {
            return 0;
        }
        $removed = 0;
        $cutoff = time() - self::LIFETIME;
        foreach (File::directories($root) as $absolute) {
            $name = basename($absolute);
            if (!Str::isUuid($name) || is_link($absolute)) {
                continue;
            }
            if (!$this->stale($absolute, $cutoff)) {
                continue;
            }
            if (ContractPdfConversionService::synchronized($name, function () use ($name, $absolute, $cutoff) {
                if (!$this->stale($absolute, $cutoff)) {
                    return false;
                }
                $this->cleanup($this->directory($name));
                return !is_dir($absolute);
            }, true)) {
                $removed++;
            }
        }
        return $removed;
    }

    private function stale(string $absolute, int $cutoff): bool
    {
        clearstatcache();
        if (!is_dir($absolute) || is_link($absolute)) {
            return false;
        }
        $manifest = $absolute.'/record.enc';
        $modified = filemtime(is_file($manifest) ? $manifest : $absolute);
        return $modified !== false && $modified <= $cutoff;
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->active && $actor->can('contracts.generate') &&
            $actor->can('contracts.download'),403);
    }
}
