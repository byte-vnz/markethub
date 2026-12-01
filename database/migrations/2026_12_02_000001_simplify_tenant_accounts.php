<?php

use App\Services\TenantReferenceService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Log, Schema};

return new class extends Migration {
    public function up()
    {
        if (DB::table('tenants')->whereNotIn('status', ['active','inactive','draft','archived'])->exists()) {
            throw new \RuntimeException('Resolve unrecognized tenant account statuses before migration.');
        }
        // MySQL can commit DDL before the data transaction. A retry uses any columns already added.
        foreach (['registered_at', 'deleted_at'] as $column) {
            if (!Schema::hasColumn('tenants', $column)) {
                Schema::table('tenants', function (Blueprint $table) use ($column) {
                    $table->timestamp($column)->nullable();
                });
            }
        }

        $result = DB::transaction(function () {
            $total = DB::table('tenants')->count();
            $drafts = DB::table('tenants')->where('status', 'draft')->count();
            $converted = DB::table('tenants')->where('status', 'draft')->whereNull('deleted_at')->update([
                'status'=>'active', 'registered_at'=>DB::raw('COALESCE(registered_at, created_at)'),
            ]);
            $normalized = DB::table('tenants')->whereIn('status', ['archived', 'inactive'])->whereNull('deleted_at')
                ->update(['status'=>'inactive', 'deleted_at'=>now()]);
            $normalized += DB::table('tenants')->whereNotNull('deleted_at')->where('status', '<>', 'inactive')
                ->update(['status'=>'inactive']);

            $assignedReferences = 0;
            DB::table('tenants')->select('id')->where(function ($query) {
                $query->whereNull('reference')->orWhereRaw("TRIM(reference) = ''");
            })->lockForUpdate()->chunkById(200, function ($rows) use (&$assignedReferences) {
                foreach ($rows as $row) {
                    DB::table('tenants')->where('id', $row->id)->update([
                        'reference'=>app(TenantReferenceService::class)->allocate(),
                    ]);
                    $assignedReferences++;
                }
            });

            return [
                'total_before'=>$total, 'drafts_found'=>$drafts, 'drafts_activated'=>$converted,
                'drafts_skipped'=>$drafts - $converted, 'accounts_not_activated'=>$total - $converted,
                'inactive_states_normalized'=>$normalized, 'missing_references_generated'=>$assignedReferences,
                'total_after'=>DB::table('tenants')->count(),
            ];
        }, 3);
        // The original tenants table already defaults status to active.
        Log::info('Tenant account migration completed.', $result);
    }

    public function down()
    {
        throw new \RuntimeException('Tenant account states and registration history require a forward migration.');
    }
};
