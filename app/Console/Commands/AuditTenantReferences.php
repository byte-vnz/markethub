<?php
namespace App\Console\Commands;

use App\Services\TenantReferenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditTenantReferences extends Command
{
    protected $signature = 'tenants:reference-audit';
    protected $description = 'Read-only audit of legacy, malformed and duplicate tenant references';

    public function handle()
    {
        $valid = 0;
        $legacy = 0;
        $malformed = [];
        $highest = [];
        DB::table('tenants')->select('id','reference')->orderBy('id')->chunkById(500, function ($rows) use (&$valid,&$legacy,&$malformed,&$highest) {
            foreach ($rows as $tenant) {
                $reference = (string) $tenant->reference;
                if (TenantReferenceService::valid($reference)) {
                    $valid++;
                    $date = substr($reference,4,10);
                    $highest[$date] = max($highest[$date] ?? 0,(int) substr($reference,-4));
                } elseif (strpos($reference,'SPPM') === 0) {
                    $malformed[] = $tenant->id;
                } else {
                    $legacy++;
                }
            }
        });
        $duplicates = DB::table('tenants')->select('reference')->groupBy('reference')
            ->havingRaw('COUNT(*) > 1')->count();
        $this->line('Valid formatted references: '.$valid);
        $this->line('Preserved legacy references: '.$legacy);
        $this->line('Malformed SPPM references: '.count($malformed).(count($malformed) ? ' (tenant IDs: '.implode(', ',array_slice($malformed,0,20)).')' : ''));
        $this->line('Duplicate references: '.$duplicates);
        ksort($highest);
        foreach ($highest as $date => $number) {
            $this->line($date.' highest: '.sprintf('%04d',$number));
        }
        return count($malformed) || $duplicates ? 1 : 0;
    }
}
