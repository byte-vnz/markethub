<?php
namespace App\Console\Commands;

use App\Services\ContractWorkingCopyService;
use Illuminate\Console\Command;

class PruneContractWorkingCopies extends Command
{
    protected $signature = 'contracts:prune-working-copies';
    protected $description = 'Remove abandoned private lease working copies older than one day';

    public function handle(ContractWorkingCopyService $copies): int
    {
        $this->info('Removed '.$copies->pruneStale().' abandoned working-copy directories.');
        return 0;
    }
}
