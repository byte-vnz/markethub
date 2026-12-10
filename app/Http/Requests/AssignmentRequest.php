<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class AssignmentRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()->active && $this->user()->can("assignments.manage");
    }
    public function rules()
    {
        $transfer = $this->routeIs("assignments.transfer");
        $batch = $this->routeIs('assignments.store');
        $rules = [
            "stall_id" => "required|integer|exists:stalls,id",
            "business_id" => ($transfer ? 'required' : 'nullable')."|integer|exists:businesses,id",
            "category_rate_id" => "nullable|integer",
            "rental_rate_id" => "prohibited",
            "start_date" => ($transfer ? 'required' : 'nullable')."|date_format:Y-m-d|before_or_equal:today",
            "end_date" => "nullable|date_format:Y-m-d",
            "agreement_reference" => "nullable|string|max:120",
            "remarks" => "nullable|string|max:2000",
            "concurrent_authorization_reference" => "nullable|string|max:120",
            "concurrent_authorization_reason" => "nullable|string|max:1000",
        ];
        if ($batch) {
            $rules['stall_id'] = $this->filled('stall_ids')
                ? 'prohibited'
                : 'required|integer|exists:stalls,id';
            $rules['stall_ids'] = 'nullable|required_without:stall_id|array|min:1|max:50';
            $rules['stall_ids.*'] = 'required|integer|distinct|exists:stalls,id';
        }
        return $rules + self::billingTermsRules() + ($transfer
            ? ["reason" => "required|string|min:5|max:1000"]
            : ["tenant_id" => "nullable|required_without:business_id|integer|exists:tenants,id"]);
    }

    public static function billingTermsRules(string $prefix = ''): array
    {
        $enabled = config('billing.fixed_day_enabled');

        return [
            $prefix.'billing_interval_days' => $enabled ? 'nullable|integer|between:1,366' : 'prohibited',
            $prefix.'daily_cusa' => $enabled ? 'nullable|regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/' : 'prohibited',
        ];
    }
}
