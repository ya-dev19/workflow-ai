<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWorkReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string'],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'task_id' => ['sometimes', 'nullable', 'integer', 'exists:tasks,id'],
        ];
    }
}
