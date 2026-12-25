<?php

namespace App\Console\Commands;

use App\Models\{BusinessCategory, Stall, StallCategory, User};
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class MapStallCategories extends Command
{
    protected $signature = 'stalls:map-categories {--mapping= : Reviewed JSON mapping file}
        {--apply : Save the reviewed mapping} {--actor= : Active user ID with stalls.manage}
        {--reason= : Audit reason for this mapping}';

    protected $description = 'Preview explicit stall category mappings and apply only when requested';

    public function handle(): int
    {
        try {
            $mapping = $this->mapping();
            $apply = $this->option('apply');
            $actor = $apply ? User::find($this->option('actor')) : null;
            $reason = trim((string) $this->option('reason'));
            if ($apply && (!$this->option('mapping') || !$actor || !$actor->active || !$actor->can('stalls.manage')
                || mb_strlen($reason) < 5 || mb_strlen($reason) > 1000)) {
                throw new \LogicException('Apply requires a reviewed mapping file, an active stalls.manage actor and an audit reason of 5–1000 characters.');
            }

            [$changes, $remaining] = DB::transaction(function () use ($mapping, $apply, $actor, $reason) {
                $parentRows = collect($mapping['parents'] ?? [])->sortBy('stall_category_id');
                $stallRows = collect($mapping['stalls'] ?? [])->sortBy('stall_id');
                $stalls = Stall::whereIn('id', $stallRows->pluck('stall_id'))->orderBy('id')
                    ->when($apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
                $childIds = $parentRows->pluck('stall_category_id')->merge($stallRows->pluck('stall_category_id'))->unique();
                $categories = StallCategory::whereIn('id', $childIds)->orderBy('id')
                    ->when($apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');

                $changes = [];
                $proposedParents = [];
                foreach ($parentRows as $row) {
                    $category = $categories->get($row['stall_category_id']);
                    $new = (int) $row['business_category_id'];
                    if (!$category || !BusinessCategory::whereKey($new)->exists()) {
                        throw new \LogicException('A category or parent does not exist for stall category '.$row['stall_category_id'].'.');
                    }
                    $proposedParents[$category->id] = $new;
                    $this->planChange($changes, $category, 'business_category_id', $row['expected_business_category_id'], $new);
                }
                foreach ($stallRows as $row) {
                    $stall = $stalls->get($row['stall_id']);
                    $category = $categories->get($row['stall_category_id']);
                    if (!$stall || !$category || $category->status !== 'active' || !($proposedParents[$category->id] ?? $category->business_category_id)) {
                        throw new \LogicException('Stall '.$row['stall_id'].' needs an existing active stall category with a mapped parent.');
                    }
                    $this->planChange($changes, $stall, 'stall_category_id', $row['expected_stall_category_id'], $category->id);
                }

                if ($apply) {
                    foreach ($changes as $change) {
                        [$model, $field, $before, $after] = $change;
                        $model->update([$field => $after, 'updated_by' => $actor->id]);
                        Audit::record($actor, 'stall_categories.mapping_applied', $model, [$field => $before], [$field => $after], $reason);
                    }
                }

                $remaining = [
                    'Stall categories missing a parent' => StallCategory::whereNull('business_category_id')
                        ->whereNotIn('id', array_keys($proposedParents))->orderBy('id')->pluck('id'),
                    'Stalls missing a category or parent' => Stall::whereNotIn('id', $stallRows->pluck('stall_id'))
                        ->whereDoesntHave('category', function ($category) use ($proposedParents) {
                            $category->where(fn ($mapped) => $mapped->whereNotNull('business_category_id')->orWhereIn('id', array_keys($proposedParents)));
                        })->orderBy('id')->pluck('id'),
                    'Parents with multiple rates and no designation' => BusinessCategory::whereNull('stall_rental_rate_id')
                        ->has('rentalRates', '>', 1)->orderBy('id')->pluck('id'),
                ];
                return [$changes, $remaining];
            }, 3);

            $this->table(['Record', 'ID', 'Field', 'Current', 'Target'], array_map(function ($change) {
                [$model, $field, $before, $after] = $change;
                return [class_basename($model), $model->id, $field, $before ?? 'Unmapped', $after];
            }, $changes));
            foreach ($remaining as $label => $ids) {
                $this->line($label.' ('.$ids->count().'): '.$ids->implode(', '));
            }
            $this->info($apply ? count($changes).' mapping(s) saved.' : count($changes).' proposed mapping(s). Preview only.');
            return 0;
        } catch (ValidationException $error) {
            $this->error(collect($error->errors())->flatten()->implode(' '));
        } catch (\JsonException | \LogicException $error) {
            $this->error($error->getMessage());
        }
        return 1;
    }

    private function mapping(): array
    {
        $file = $this->option('mapping');
        if (!$file) {
            return [];
        }
        if (!is_file($file) || !is_readable($file)) {
            throw new \LogicException('The mapping file could not be read.');
        }
        $contents = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($contents) || array_diff(array_keys($contents), ['parents', 'stalls'])) {
            throw new \LogicException('The mapping must be a JSON object containing parents or stalls.');
        }
        return Validator::make($contents, [
            'parents' => 'array', 'stalls' => 'array',
            'parents.*.stall_category_id' => 'required|integer|min:1|distinct',
            'parents.*.business_category_id' => 'required|integer|min:1',
            'parents.*.expected_business_category_id' => 'present|nullable|integer|min:1',
            'stalls.*.stall_id' => 'required|integer|min:1|distinct',
            'stalls.*.stall_category_id' => 'required|integer|min:1',
            'stalls.*.expected_stall_category_id' => 'present|nullable|integer|min:1',
        ])->validate();
    }

    private function planChange(array &$changes, $record, string $field, $expected, int $target): void
    {
        $before = $record->$field !== null ? (int) $record->$field : null;
        if ($before === $target) {
            return;
        }
        if ($before !== ($expected !== null ? (int) $expected : null)) {
            throw new \LogicException(class_basename($record).' '.$record->id.' changed since review. Update the explicit mapping before retrying.');
        }
        $changes[] = [$record, $field, $before, $target];
    }
}
