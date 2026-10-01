<?php

namespace App\Http\Requests\Visit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d', 'before_or_equal:end_date'],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:255'],
            'visit_status' => ['nullable', 'string', 'max:50'],
            'visit_source' => ['nullable', Rule::in(['Walk-in', 'Appointment'])],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'staff_id' => ['nullable', 'uuid'],
            'assignment' => ['nullable', Rule::in(['all', 'assigned', 'unassigned'])],
            'sort_by' => ['nullable', Rule::in(['created_at', 'visit_status', 'visit_source', 'arrived_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start_date.required_with' => 'Tanggal mulai dan tanggal akhir harus dilengkapi.',
            'end_date.required_with' => 'Tanggal mulai dan tanggal akhir harus dilengkapi.',
            'start_date.before_or_equal' => 'Tanggal mulai tidak boleh setelah tanggal akhir.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
        ];
    }
}
