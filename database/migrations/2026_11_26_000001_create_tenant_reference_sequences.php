<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

class CreateTenantReferenceSequences extends Migration
{
    public function up()
    {
        Schema::create('tenant_reference_sequences', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->date('sequence_date')->unique();
            $table->unsignedInteger('last_number');
            $table->timestamps();
        });
        $highest = [];
        DB::table('tenants')->select('id','reference')->orderBy('id')->chunkById(500, function ($rows) use (&$highest) {
            foreach ($rows as $tenant) {
                if (!preg_match('/\ASPPM(\d{4})-(\d{2})-(\d{2})-(\d{4})\z/D', (string) $tenant->reference, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    continue;
                }
                $date = $parts[1].'-'.$parts[2].'-'.$parts[3];
                $highest[$date] = max($highest[$date] ?? 0, (int) $parts[4]);
            }
        });
        foreach ($highest as $date => $number) {
            DB::table('tenant_reference_sequences')->insert([
                'sequence_date'=>$date, 'last_number'=>$number,
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }
    }

    public function down()
    {
        if (Schema::hasTable('tenant_reference_sequences') && DB::table('tenant_reference_sequences')->exists()) {
            throw new LogicException('Keep allocated tenant reference sequences for rollback safety; revert application code without dropping this table.');
        }
        Schema::dropIfExists('tenant_reference_sequences');
    }
}
