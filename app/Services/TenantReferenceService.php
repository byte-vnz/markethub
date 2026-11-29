<?php
namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantReferenceService
{
    public function allocate(): string
    {
        return DB::transaction(function () {
            $date = Carbon::now('Asia/Manila')->toDateString();
            $prefix = 'SPPM'.$date.'-';
            $inserted = DB::table('tenant_reference_sequences')->insertOrIgnore([
                'sequence_date'=>$date, 'last_number'=>0,
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
            $sequence = DB::table('tenant_reference_sequences')->where('sequence_date',$date)->lockForUpdate()->first();
            $last = (int) $sequence->last_number;
            if ($inserted) {
                foreach (DB::table('tenants')->where('reference','like',$prefix.'%')->pluck('reference') as $reference) {
                    if (self::valid((string) $reference) && substr($reference,0,15) === $prefix) {
                        $last = max($last,(int) substr($reference,-4));
                    }
                }
            }
            do {
                if ($last >= 9999) {
                    throw ValidationException::withMessages(['reference'=>'The daily tenant reference limit of 9,999 has been reached. Try the next Manila calendar day.']);
                }
                $last++;
                $candidate = $prefix.sprintf('%04d',$last);
            } while (DB::table('tenants')->where('reference',$candidate)->exists());
            DB::table('tenant_reference_sequences')->where('id',$sequence->id)->update([
                'last_number'=>$last, 'updated_at'=>now(),
            ]);
            return $candidate;
        }, 3);
    }

    public static function valid(string $reference): bool
    {
        if (!preg_match('/\ASPPM(\d{4})-(\d{2})-(\d{2})-(\d{4})\z/D', $reference, $parts)) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) && (int) $parts[4] >= 1;
    }
}
