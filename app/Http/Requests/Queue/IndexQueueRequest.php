<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexQueueRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(['walk_in', 'appointment'])],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'staff_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['Belum Check-in', 'Created', 'Verified', 'Checked-in', 'Waiting', 'In Service', 'In Progress', 'Completed', 'Cancelled', 'Rejected', 'No Show'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
