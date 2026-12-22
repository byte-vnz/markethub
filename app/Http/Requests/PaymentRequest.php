<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class PaymentRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user()->can("payments.record");
    }
    protected function prepareForValidation()
    {
        if (is_array($this->allocations)) {
            $this->merge([
                "allocations" => array_filter($this->allocations, function ($v) {
                    return $v !== null && $v !== "" && $v !== "0" && $v !== "0.00";
                }),
            ]);
        }
    }
    public function rules()
    {
        return self::paymentRules(array_key_exists('payment_type', $this->all()));
    }

    public static function paymentRules(bool $typed)
    {
        return [
            'replacement_of_id' => 'nullable|integer|exists:payments,id',
            'tenant_id' => 'required|integer|exists:tenants,id',
            'assignment_id' => ($typed ? 'required' : 'nullable').'|integer',
            'payment_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'amount' => 'required|regex:/^\d{1,12}(\.\d{1,2})?$/',
            'method' => ($typed ? 'nullable' : 'required').'|in:cash,bank_transfer,check',
            'receipt_reference' => 'required|string|max:120',
            'idempotency_key' => 'required|uuid',
            'allocations' => ($typed ? 'nullable' : 'required|min:1').'|array|max:100',
            'allocations.*' => 'required|regex:/^\d{1,12}(\.\d{1,2})?$/',
            'remarks' => 'nullable|string|max:2000',
            'payment_type' => $typed ? 'required|in:'.implode(',', array_keys(\App\Models\PaymentDetail::TYPES)) : 'prohibited',
            'period_from' => 'nullable|required_if:payment_type,regular_rent,advance_rent|required_with:period_to|date_format:Y-m-d',
            'period_to' => 'nullable|required_if:payment_type,regular_rent,advance_rent|required_with:period_from|date_format:Y-m-d|after_or_equal:period_from',
            'receipt_root_id' => ($typed ? 'nullable' : 'prohibited').'|integer|min:1',
            'save_another' => 'nullable|in:1',
        ];
    }
}
