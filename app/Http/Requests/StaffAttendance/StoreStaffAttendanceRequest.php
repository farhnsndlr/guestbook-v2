<?php

namespace App\Http\Requests\StaffAttendance;

use App\Enums\StaffAttendanceStatus;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStaffAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StaffAttendance::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'uuid', Rule::exists('staff', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', Rule::enum(StaffAttendanceStatus::class)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled(['staff_id', 'attendance_date'])
                    && StaffAttendance::query()
                        ->where('staff_id', $this->input('staff_id'))
                        ->whereDate('attendance_date', $this->date('attendance_date'))
                        ->exists()) {
                    $validator->errors()->add('attendance_date', 'Kehadiran pegawai pada tanggal tersebut sudah dicatat.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'staff_id.required' => 'Pegawai wajib dipilih.',
            'staff_id.exists' => 'Pegawai tidak valid atau tidak aktif.',
            'attendance_date.required' => 'Tanggal kehadiran wajib diisi.',
            'attendance_date.date' => 'Tanggal kehadiran tidak valid.',
            'attendance_date.unique' => 'Kehadiran pegawai pada tanggal tersebut sudah dicatat.',
            'status.required' => 'Status kehadiran wajib dipilih.',
            'status.enum' => 'Status kehadiran tidak valid.',
        ];
    }

    public function staff(): Staff
    {
        return Staff::query()->active()->findOrFail($this->validated('staff_id'));
    }
}
