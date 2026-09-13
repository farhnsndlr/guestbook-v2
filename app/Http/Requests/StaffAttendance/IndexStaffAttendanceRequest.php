<?php

namespace App\Http\Requests\StaffAttendance;

use App\Enums\StaffAttendanceStatus;
use App\Models\StaffAttendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IndexStaffAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', StaffAttendance::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::in(['daily', 'range'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'required_if:mode,range', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_if:mode,range', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'status' => ['nullable', Rule::in([
                StaffAttendanceStatus::Present->value,
                StaffAttendanceStatus::Absent->value,
                'unrecorded',
            ])],
            'completion' => ['nullable', Rule::in(['incomplete', 'complete'])],
            'return_to' => ['nullable', 'string', 'max:2048'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled(['start_date', 'end_date']) && $this->date('start_date')->isAfter($this->date('end_date'))) {
                    $validator->errors()->add('start_date', 'Tanggal mulai tidak boleh setelah tanggal akhir.');
                }
            },
        ];
    }
}
