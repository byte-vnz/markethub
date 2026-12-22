<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePaymentDetails extends Migration
{
    public function up()
    {
        Schema::create('payment_details', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('payment_id')->constrained('payments');
            $table->primary('payment_id');
            $table->foreignId('stall_assignment_id')->constrained();
            $table->foreignId('receipt_root_id')->constrained('payments');
            $table->string('payment_type', 24)->index();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->index(['stall_assignment_id', 'period_from', 'period_to'], 'payment_details_assignment_period');
            $table->index('receipt_root_id');
        });
    }

    public function down()
    {
        throw new LogicException('Payment details are financial records. Use a forward migration.');
    }
}
