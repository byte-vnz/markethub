<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class CreateRentalBillDetails extends Migration
{
    public function up()
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if (!Schema::hasTable('rental_bill_details')) {
            Schema::create('rental_bill_details', function (Blueprint $table) use ($sqlite) {
                $table->engine = 'InnoDB';
                $bill = $table->foreignId('rental_bill_id');
                $table->primary('rental_bill_id');
                if ($sqlite) {
                    $bill->constrained('rental_bills');
                }
                $table->string('particulars', 24);
                $table->uuid('submission_key');
                $table->string('request_hash', 64);
                $table->decimal('computed_amount', 14, 2)->nullable();
                $table->unsignedInteger('billing_days')->nullable();
                $table->boolean('amount_overridden')->default(false);
                $table->text('remarks')->nullable();
                $table->json('basis');
            });
        }

        if ($sqlite) {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS rental_bill_details_submission_key_unique ON rental_bill_details (submission_key)');
            return;
        }

        $database = DB::getDatabaseName();
        $indexes = DB::table('information_schema.STATISTICS')->useWritePdo()
            ->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', 'rental_bill_details');
        if (!$indexes->where('INDEX_NAME', 'rental_bill_details_submission_key_unique')->exists()) {
            Schema::table('rental_bill_details', function (Blueprint $table) {
                $table->unique('submission_key');
            });
        }
        $foreignKey = DB::table('information_schema.KEY_COLUMN_USAGE')->useWritePdo()
            ->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', 'rental_bill_details')
            ->where('COLUMN_NAME', 'rental_bill_id')->where('REFERENCED_TABLE_SCHEMA', $database)
            ->where('REFERENCED_TABLE_NAME', 'rental_bills')->where('REFERENCED_COLUMN_NAME', 'id');
        if (!$foreignKey->exists()) {
            Schema::table('rental_bill_details', function (Blueprint $table) {
                $table->foreign('rental_bill_id')->references('id')->on('rental_bills');
            });
        }
    }

    public function down()
    {
        throw new LogicException('Retain direct billing details. Use an approved forward repair.');
    }
}
