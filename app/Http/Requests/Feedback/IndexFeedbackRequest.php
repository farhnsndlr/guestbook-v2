<?php

namespace App\Http\Requests\Feedback;

use App\Models\Feedback;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IndexFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Feedback::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'staff_id' => ['nullable', 'uuid', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'period' => ['nullable', Rule::in(['today', '7_days', '30_days', 'this_month', 'this_year', 'custom', 'all'])],
            'start_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'sort_by' => ['nullable', Rule::in(['submitted_at', 'rating', 'created_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->filled(['start_date', 'end_date']) && $this->date('start_date')->isAfter($this->date('end_date'))
            ? $validator->errors()->add('start_date', 'Tanggal mulai tidak boleh setelah tanggal akhir.')
            : null];
    }
}
