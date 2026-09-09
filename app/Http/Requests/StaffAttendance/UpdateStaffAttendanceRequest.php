<?php

namespace App\Http\Requests\StaffAttendance;

use App\Enums\StaffAttendanceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('attendance')) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StaffAttendanceStatus::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Status kehadiran wajib dipilih.',
            'status.enum' => 'Status kehadiran tidak valid.',
        ];
    }
}
