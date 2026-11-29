<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InitialAssignmentCorrectionRequest extends FormRequest
{
    public function authorize()
    {
        return $this->user() && $this->user()->active && $this->user()->can('assignments.manage');
    }

    public function rules()
    {
        return ['fingerprint'=>'required|string|size:64','confirmed'=>'accepted',
            'reason'=>'required|string|min:10|max:1000'];
    }
}
