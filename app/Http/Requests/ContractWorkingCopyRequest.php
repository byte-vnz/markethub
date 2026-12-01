<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContractWorkingCopyRequest extends FormRequest
{
    public function authorize()
    {
        $actor = $this->user();
        return $actor && $actor->active && $actor->can('contracts.generate') &&
            $actor->can($this->input('format') === 'pdf' || in_array($this->input('intent'), ['print','preview'], true)
                ? 'contracts.print' : 'contracts.download');
    }

    public function rules()
    {
        return [
            'tenant_id'=>'required_without:assignment_id|nullable|integer|exists:tenants,id',
            'assignment_id'=>'nullable|integer|exists:stall_assignments,id',
            'start_date'=>'nullable|date_format:Y-m-d',
            'end_date'=>'nullable|date_format:Y-m-d',
            'execution_date'=>'nullable|date_format:Y-m-d',
            'format'=>'nullable|in:docx,pdf',
            'intent'=>'nullable|in:review,generate,print,preview',
        ];
    }
}
