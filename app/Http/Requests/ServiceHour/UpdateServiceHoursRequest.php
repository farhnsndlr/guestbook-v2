<?php

namespace App\Http\Requests\ServiceHour;

use App\Models\ServiceHour;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceHoursRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', ServiceHour::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'schedules' => ['required', 'array', 'size:7'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'schedules.*.is_active' => ['required', 'boolean'],
            'schedules.*.open_time' => ['nullable', 'date_format:H:i', 'required_if:schedules.*.is_active,true'],
            'schedules.*.close_time' => ['nullable', 'date_format:H:i', 'required_if:schedules.*.is_active,true', 'after:schedules.*.open_time'],
            'schedules.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'schedules.*.open_time' => 'jam buka',
            'schedules.*.close_time' => 'jam tutup',
            'schedules.*.is_active' => 'status operasional',
            'schedules.*.notes' => 'catatan',
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'schedules.*.close_time.after' => 'Jam tutup harus lebih akhir daripada jam buka.',
            'schedules.*.open_time.required_if' => 'Jam buka wajib diisi jika hari diaktifkan.',
            'schedules.*.close_time.required_if' => 'Jam tutup wajib diisi jika hari diaktifkan.',
            'schedules.*.open_time.date_format' => 'Format jam buka tidak valid (gunakan format JJ:MM).',
            'schedules.*.close_time.date_format' => 'Format jam tutup tidak valid (gunakan format JJ:MM).',
        ];
    }
}
