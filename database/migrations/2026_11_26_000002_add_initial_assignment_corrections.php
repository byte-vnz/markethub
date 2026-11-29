<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class AddInitialAssignmentCorrections extends Migration
{
    public function up()
    {
        Schema::table('rental_assessments', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
            $table->dropUnique('rental_assessment_assignment_period_purpose');
            $table->unique(['stall_assignment_id','period','purpose','revision'], 'assessment_assignment_period_purpose_revision');
        });
        Schema::create('assignment_basis_corrections', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->foreignId('stall_assignment_id')->constrained();
            $table->foreignId('old_assessment_id')->constrained('rental_assessments');
            $table->foreignId('new_assessment_id')->constrained('rental_assessments');
            $table->foreignId('actor_id')->constrained('users');
            $table->text('reason');
            $table->longText('old_values');
            $table->longText('new_values');
            $table->timestamps();
        });
    }

    public function down()
    {
        if (DB::table('assignment_basis_corrections')->exists()
            || DB::table('rental_assessments')->where('revision','>',0)->exists()) {
            throw new LogicException('Retain assessment corrections and their history; use an approved forward repair.');
        }
        Schema::dropIfExists('assignment_basis_corrections');
        Schema::table('rental_assessments', function (Blueprint $table) {
            $table->dropUnique('assessment_assignment_period_purpose_revision');
            $table->dropColumn('revision');
            $table->unique(['stall_assignment_id','period','purpose'], 'rental_assessment_assignment_period_purpose');
        });
    }
}
