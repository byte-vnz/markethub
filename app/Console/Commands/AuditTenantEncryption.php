<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\{Crypt, Storage};
use Illuminate\Support\Str;

class AuditTenantEncryption extends Command
{
    protected $signature = 'tenants:audit-encryption {--tenant= : Limit to one tenant ID}
        {--historical-env= : Path to an authorized protected historical dotenv backup}
        {--stage : Write an encrypted recovery file for one tenant in private storage}';

    protected $description = 'Check tenant encrypted fields and optionally stage verified historical-key recovery without updating records';

    public function handle(): int
    {
        $tenant = $this->option('tenant');
        $path = $this->option('historical-env');
        $stage = $this->option('stage');
        if (($tenant !== null && (!ctype_digit($tenant) || (int) $tenant < 1)) || ($stage && (!$tenant || !$path))) {
            $this->error('Supply a positive tenant ID and a protected historical dotenv backup when staging recovery.');
            return 1;
        }
        try {
            $historical = $path ? $this->historicalEncrypter($path) : null;
        } catch (\Throwable $exception) {
            $this->error('Unable to load a supported key from the historical backup.');
            return 1;
        }
        $counts = ['missing'=>0, 'readable'=>0, 'unreadable'=>0, 'recoverable'=>0];
        $recovered = [];
        $rows = Tenant::withTrashed()->select('id', 'registration_draft', 'government_id_number')->useWritePdo()
            ->when($tenant, function ($query) use ($tenant) { $query->whereKey($tenant); })->lazyById();
        foreach ($rows as $row) {
            foreach (['government_id_number', 'registration_draft'] as $field) {
                $raw = $row->getRawOriginal($field);
                if ($raw === null || $raw === '') {
                    $counts['missing']++;
                    continue;
                }
                try {
                    $this->decode(Crypt::getFacadeRoot(), $field, $raw);
                    $counts['readable']++;
                    continue;
                } catch (DecryptException $exception) {
                    $counts['unreadable']++;
                }
                $result = 'unreadable';
                if ($historical) {
                    try {
                        $value = $this->decode($historical, $field, $raw);
                        if ($stage) {
                            $recovered[$field] = $value;
                        }
                        $counts['recoverable']++;
                        $result = 'recoverable';
                    } catch (DecryptException $exception) {
                        // A different key or unexpected plaintext stays unavailable.
                    }
                }
                $this->line("Tenant {$row->id} | {$field} | {$result}");
            }
        }
        $this->line('Fields: '.json_encode($counts, JSON_THROW_ON_ERROR));
        if ($stage && $recovered) {
            $name = 'private/tenant-encryption-recovery/'.Str::uuid().'.enc';
            try {
                $payload = json_encode(['tenant_id'=>(int) $tenant, 'fields'=>$recovered], JSON_THROW_ON_ERROR);
                $sealed = Crypt::encryptString($payload);
                if (!hash_equals($payload, Crypt::decryptString($sealed)) ||
                    !Storage::disk('local')->put($name, $sealed, 'private')) {
                    throw new \RuntimeException('Private staging failed.');
                }
            } catch (\Throwable $exception) {
                $this->error('Could not stage the encrypted recovery file.');
                return 1;
            }
            $this->info('Encrypted recovery file staged in local storage: '.$name);
        } elseif ($stage) {
            $this->warn('The supplied key recovered no supported fields. No recovery file was created.');
            return 1;
        }
        return 0;
    }

    private function historicalEncrypter(string $path): Encrypter
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > 65536) {
            throw new \InvalidArgumentException('Historical backup is unavailable.');
        }
        $values = Dotenv::parse(file_get_contents($path));
        $key = $values['APP_KEY'] ?? '';
        $cipher = $values['APP_CIPHER'] ?? config('app.cipher');
        if (strpos($key, 'base64:') === 0) {
            $key = base64_decode(substr($key, 7), true);
        }
        if (!is_string($key) || !Encrypter::supported($key, $cipher)) {
            throw new \InvalidArgumentException('Unsupported historical key.');
        }
        $this->info(hash_equals(Crypt::getKey(), $key) ? 'Historical key matches active key.' : 'Historical key differs from active key.');
        return new Encrypter($key, $cipher);
    }

    private function decode(Encrypter $encrypter, string $field, string $raw)
    {
        try {
            $value = $encrypter->decryptString($raw);
        } catch (\TypeError | \ErrorException $exception) {
            throw new DecryptException('Invalid encrypted envelope.');
        }
        if ($field === 'registration_draft') {
            $value = json_decode($value, true);
            if (Tenant::isRegistrationDraft($value)) {
                return $value;
            }
        } elseif (Tenant::isGovernmentIdNumber($value)) {
            return $value;
        }
        throw new DecryptException('Unsupported encrypted tenant field format.');
    }
}
