<?php

namespace App\Http\Requests;

use App\Models\PaymentDetail;
use App\Services\DirectBillingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DirectBillingRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user() && DirectBillingService::canCreate($this->user());
    }

    public function rules()
    {
        return self::billingRules() + ['submission_key' => 'required|uuid'];
    }

    public static function billingRules(bool $preview = false): array
    {
        $period = $preview ? 'nullable|required_with:' : 'nullable|required_if:particulars,regular_rent,advance_rent|required_with:';
        return [
            'assignment_id' => 'required|integer|exists:stall_assignments,id',
            'particulars' => ['required', Rule::in(array_keys(PaymentDetail::TYPES))],
            'period_from' => $period.'period_to|date_format:Y-m-d',
            'period_to' => $period.'period_from|date_format:Y-m-d|after_or_equal:period_from',
            'final_amount' => ['nullable', $preview ? 'sometimes' : 'required_if:particulars,security_deposit', 'regex:/\A\d{1,12}(\.\d{1,2})?\z/'],
            'remarks' => 'nullable|string|max:2000',
        ];
    }
}
