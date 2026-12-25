<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class AddStallCategoryHierarchy extends Migration
{
    private const TABLE = 'stall_categories';

    public function up()
    {
        foreach (['business_category_id' => 'business_categories', 'created_by' => 'users', 'updated_by' => 'users'] as $column => $parent) {
            $this->addReference(self::TABLE, $column, $parent);
        }
        $this->addReference('business_categories', 'stall_rental_rate_id', 'business_category_rental_rates');

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE INDEX IF NOT EXISTS stall_categories_business_category_id_index ON stall_categories (business_category_id)');
        }
        if (!Schema::hasColumn(self::TABLE, 'description')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->text('description')->nullable();
            });
        }
        if (!Schema::hasColumn(self::TABLE, 'status')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('status', 12)->default('active');
            });
        }
    }

    private function addReference(string $source, string $column, string $parent): void
    {
        if (DB::getDriverName() === 'sqlite') {
            if (!Schema::hasColumn($source, $column)) {
                // A nullable inline foreign key can be added without rebuilding the table.
                DB::statement("ALTER TABLE {$source} ADD COLUMN {$column} INTEGER REFERENCES {$parent}(id)");
            }
            return;
        }

        if (!Schema::hasColumn($source, $column)) {
            Schema::table($source, function (Blueprint $table) use ($column) {
                $table->foreignId($column)->nullable();
            });
        }
        // MySQL can commit the new column before the constraint is installed.
        $database = DB::getDatabaseName();
        $hasForeignKey = DB::table('information_schema.KEY_COLUMN_USAGE')->useWritePdo()
            ->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', $source)->where('COLUMN_NAME', $column)
            ->where('REFERENCED_TABLE_SCHEMA', $database)->where('REFERENCED_TABLE_NAME', $parent)
            ->where('REFERENCED_COLUMN_NAME', 'id')->exists();

        if (!$hasForeignKey) {
            Schema::table($source, function (Blueprint $table) use ($column, $parent) {
                $table->foreign($column)->references('id')->on($parent);
            });
        }
    }

    public function down()
    {
        throw new LogicException('Retain stall category mappings and audit information. Use an approved forward repair.');
    }
}
