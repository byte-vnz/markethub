<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class AddInitialAssignmentCorrections extends Migration
{
    private const ASSESSMENTS = 'rental_assessments';
    private const CORRECTIONS = 'assignment_basis_corrections';
    private const ORIGINAL_KEY = 'rental_assessment_assignment_period_purpose';
    private const REVISION_KEY = 'assessment_assignment_period_purpose_revision';
    private const KEY_COLUMNS = ['stall_assignment_id', 'period', 'purpose'];
    private const CORRECTION_REFERENCES = [
        'stall_assignment_id' => 'stall_assignments',
        'old_assessment_id' => self::ASSESSMENTS,
        'new_assessment_id' => self::ASSESSMENTS,
        'actor_id' => 'users',
    ];

    public function up()
    {
        if (!Schema::hasColumn(self::ASSESSMENTS, 'revision')) {
            Schema::table(self::ASSESSMENTS, function (Blueprint $table) {
                $table->unsignedInteger('revision')->default(0);
            });
        }
        $this->replaceUnique(self::ORIGINAL_KEY, self::REVISION_KEY, array_merge(self::KEY_COLUMNS, ['revision']));

        $sqlite = DB::getDriverName() === 'sqlite';
        if (!Schema::hasTable(self::CORRECTIONS)) {
            Schema::create(self::CORRECTIONS, function (Blueprint $table) use ($sqlite) {
                $table->engine = 'InnoDB';
                $table->bigIncrements('id');
                foreach (self::CORRECTION_REFERENCES as $column => $parent) {
                    $id = $table->foreignId($column);
                    if ($sqlite) {
                        $id->constrained($parent);
                    }
                }
                $table->text('reason');
                $table->longText('old_values');
                $table->longText('new_values');
                $table->timestamps();
            });
        }
        if (!$sqlite) {
            // MySQL can commit the table and each foreign key separately.
            foreach (self::CORRECTION_REFERENCES as $column => $parent) {
                $exists = DB::table('information_schema.KEY_COLUMN_USAGE')->useWritePdo()
                    ->where('TABLE_SCHEMA', DB::getDatabaseName())
                    ->where('TABLE_NAME', self::CORRECTIONS)
                    ->where('COLUMN_NAME', $column)
                    ->where('REFERENCED_TABLE_SCHEMA', DB::getDatabaseName())
                    ->where('REFERENCED_TABLE_NAME', $parent)
                    ->where('REFERENCED_COLUMN_NAME', 'id')
                    ->exists();
                if (!$exists) {
                    Schema::table(self::CORRECTIONS, function (Blueprint $table) use ($column, $parent) {
                        $table->foreign($column)->references('id')->on($parent);
                    });
                }
            }
        }
    }

    public function down()
    {
        $hasRevision = Schema::hasColumn(self::ASSESSMENTS, 'revision');
        if ((Schema::hasTable(self::CORRECTIONS) && DB::table(self::CORRECTIONS)->useWritePdo()->exists())
            || ($hasRevision && DB::table(self::ASSESSMENTS)->useWritePdo()->where('revision', '<>', 0)->exists())) {
            throw new LogicException('Retain assessment corrections and their history; use an approved forward repair.');
        }

        $this->replaceUnique(self::REVISION_KEY, self::ORIGINAL_KEY, self::KEY_COLUMNS);
        if ($hasRevision) {
            if (DB::getDriverName() === 'sqlite') {
                // Use native DROP COLUMN as the preceding fixed-day migration does.
                DB::statement('ALTER TABLE rental_assessments DROP COLUMN revision');
            } else {
                Schema::table(self::ASSESSMENTS, function (Blueprint $table) {
                    $table->dropColumn('revision');
                });
            }
        }
        Schema::dropIfExists(self::CORRECTIONS);
    }

    private function replaceUnique(string $old, string $replacement, array $columns): void
    {
        // Both keys lead with stall_assignment_id, so the replacement can support the same foreign key.
        if (!$this->hasIndex($replacement)) {
            Schema::table(self::ASSESSMENTS, function (Blueprint $table) use ($replacement, $columns) {
                $table->unique($columns, $replacement);
            });
        }
        if ($this->hasIndex($old)) {
            Schema::table(self::ASSESSMENTS, function (Blueprint $table) use ($old) {
                $table->dropUnique($old);
            });
        }
    }

    private function hasIndex(string $name): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return in_array($name, array_column(DB::selectFromWriteConnection('PRAGMA index_list(rental_assessments)'), 'name'), true);
        }
        return DB::table('information_schema.STATISTICS')->useWritePdo()
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', self::ASSESSMENTS)
            ->where('INDEX_NAME', $name)
            ->exists();
    }
}
