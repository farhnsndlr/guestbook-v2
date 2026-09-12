<?php

namespace App\Http\Requests\Visitor;

use App\Models\Visitor;
use Illuminate\Foundation\Http\FormRequest;

class IndexVisitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Visitor::class) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'in:0,1'],
            'sort_by' => ['nullable', 'in:name,identification_number,is_active,created_at'],
            'sort_direction' => ['nullable', 'in:asc,desc'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => 'Tanggal mulai tidak boleh setelah tanggal akhir.',
        ];
    }
}
