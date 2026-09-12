<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('visit') ?? $this->route('appointment');

        $isCompleted = ($record?->visit_status ?? $record?->status) === 'Completed';

        return $isCompleted && ($this->user()?->can('recordResult', $record) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'meeting_result' => ['required', 'string', 'max:5000'],
            'follow_up' => ['nullable', 'string', 'max:5000'],
            'follow_up_status' => ['required', Rule::in(['Tidak Ada', 'Perlu Tindak Lanjut', 'Dalam Proses', 'Selesai'])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'meeting_result' => 'hasil pertemuan',
            'follow_up' => 'tindak lanjut',
            'follow_up_status' => 'status tindak lanjut',
        ];
    }
}
