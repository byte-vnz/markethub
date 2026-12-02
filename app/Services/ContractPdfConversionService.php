<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class ContractPdfConversionService
{
    public static function synchronized(string $key, callable $operation, bool $skipBusy = false)
    {
        // Bounded, persistent lock files outside the directories that are pruned.
        $directory = storage_path('app/'.config('contracts.working_copy_root').'/.locks');
        File::ensureDirectoryExists($directory, 0700, true);
        $lock = fopen($directory.'/'.substr(hash('sha256', $key), 0, 2).'.lock', 'c+b');
        if (!$lock) {
            throw new \RuntimeException('Private document lock could not be opened.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                if ($skipBusy) {
                    return false;
                }
                abort(409, 'This document is being prepared. Wait briefly and try again.');
            }
            return $operation();
        } finally {
            fclose($lock);
        }
    }

    public function cached(string $docx, string $directory): ?string
    {
        $pdf = $directory.'/preview.pdf';
        $checksum = $directory.'/preview.sha256';
        if (is_file($checksum)) {
            return self::verifiedPreview($directory);
        }
        $converted = null;
        try {
            // An interrupted commit can leave a PDF without its checksum marker.
            File::delete($pdf);
            $converted = $this->convert($docx, $directory);
            if (!$converted) {
                return null;
            }
            $digest = hash_file('sha256', $converted);
            if (!$digest || !rename($converted, $pdf) ||
                file_put_contents($checksum.'.tmp', $digest) !== 64 || !rename($checksum.'.tmp', $checksum)) {
                throw new \RuntimeException('Private PDF could not be saved.');
            }
            return $pdf;
        } catch (\Throwable $exception) {
            File::delete(array_filter([$converted, $pdf, $checksum.'.tmp']));
            Log::warning('Contract PDF could not be retained.', ['failure_type'=>get_class($exception)]);
            return null;
        }
    }

    public static function verifiedPreview(string $directory): ?string
    {
        $checksum = $directory.'/preview.sha256';
        if (!is_file($checksum)) {
            return null;
        }
        $pdf = $directory.'/preview.pdf';
        abort_unless(is_file($pdf) && hash_equals(File::get($checksum), (string) hash_file('sha256', $pdf)),
            409, 'Stored document integrity check failed.');
        return $pdf;
    }

    public function convert(string $docxPath, string $outputDir): ?string
    {
        $executable = config('contracts.pdf_executable');
        if (!$executable || !is_file($executable)) {
            return null;
        }
        $temporary = str_replace('\\', '/', storage_path('app/private/contract-conversion/'.bin2hex(random_bytes(16))));
        $process = null;
        $stage = 'prepare';
        try {
            if (!is_file($docxPath) || !is_dir($outputDir)) {
                throw new \RuntimeException('Missing private conversion input or destination.');
            }
            File::makeDirectory($temporary.'/profile', 0700, true);
            File::makeDirectory($temporary.'/output', 0700, true);
            if (!copy($docxPath, $temporary.'/contract.docx')) {
                throw new \RuntimeException('Unable to stage the DOCX.');
            }
            $profile = 'file:///'.str_replace('%3A', ':', implode('/', array_map('rawurlencode', explode('/', ltrim($temporary.'/profile', '/')))));
            $process = new Process([
                $executable, '-env:UserInstallation='.$profile, '--headless', '--nologo',
                '--nodefault', '--nolockcheck', '--norestore', '--convert-to', 'pdf:writer_pdf_Export',
                '--outdir', 'output', 'contract.docx',
            ], $temporary, $this->converterEnvironment());
            $process->setTimeout(max(1, min(300, (int) config('contracts.pdf_timeout', 60))));
            $stage = 'convert';
            $process->run();
            $pdf = $temporary.'/output/contract.pdf';
            if (!$process->isSuccessful() || !is_file($pdf) || file_get_contents($pdf, false, null, 0, 5) !== '%PDF-') {
                throw new \RuntimeException('The converter did not produce a PDF.');
            }
            $stage = 'retain';
            $target = rtrim($outputDir, '/\\').'/contract-'.bin2hex(random_bytes(16)).'.pdf';
            if (!rename($pdf, $target)) {
                throw new \RuntimeException('Unable to preserve the PDF.');
            }
            return $target;
        } catch (\Throwable $exception) {
            // Process output/exception messages can contain names or document content.
            Log::warning('Contract PDF conversion failed; DOCX remains available.', [
                'stage'=>$stage, 'failure_type'=>get_class($exception), 'exit_code'=>$process ? $process->getExitCode() : null,
            ]);
            return null;
        } finally {
            if ($process && $process->isRunning()) {
                $process->stop(1);
            }
            if (is_dir($temporary)) {
                File::deleteDirectory($temporary);
            }
        }
    }

    private function converterEnvironment(): array
    {
        // Retain the real service account's runtime settings when PHP is inside a web SAPI.
        // Keep request variables and Laravel secrets out of LibreOffice's environment.
        $environment = array_fill_keys(array_keys((getenv() ?: []) + $_ENV + $_SERVER), false);
        foreach (['PATH', 'SystemRoot', 'SystemDrive', 'WINDIR', 'COMSPEC', 'PATHEXT', 'TEMP', 'TMP',
            'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'PROGRAMDATA', 'ALLUSERSPROFILE', 'PUBLIC',
            'HOMEDRIVE', 'HOMEPATH', 'ProgramFiles', 'ProgramFiles(x86)', 'ProgramW6432',
            'HOME', 'LANG', 'LC_ALL', 'LC_CTYPE', 'XDG_RUNTIME_DIR'] as $name) {
            $value = getenv($name, true);
            if ($value !== false) {
                $environment[$name] = $value;
            }
        }
        return $environment;
    }
}
