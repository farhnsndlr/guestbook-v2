<?php

namespace App\Http\Requests\Team;

use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTeamRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);

        $leaderId = $this->input('leader_staff_id');
        if (filled($leaderId)) {
            $staffIds = $this->input('staff_ids', []);
            if (is_array($staffIds) && ! in_array($leaderId, $staffIds, true)) {
                $staffIds[] = $leaderId;
                $this->merge(['staff_ids' => $staffIds]);
            }
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Team::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:255', Rule::unique(Team::class, 'code')],
            'name' => ['required', 'string', 'max:255', Rule::unique(Team::class, 'name')],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'staff_ids' => ['present', 'array'],
            'staff_ids.*' => ['uuid', 'distinct', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
            'leader_staff_id' => ['nullable', 'uuid', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
            'service_ids' => ['present', 'array'],
            'service_ids.*' => ['uuid', 'distinct', Rule::exists(Service::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('leader_staff_id') && ! in_array($this->input('leader_staff_id'), $this->input('staff_ids', []), true)) {
                $validator->errors()->add('leader_staff_id', 'Ketua harus dipilih dari anggota aktif Tim Kerja.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.', 'present' => ':attribute wajib dikirim.', 'array' => ':attribute harus berupa daftar.',
            'distinct' => ':attribute tidak boleh duplikat.', 'exists' => ':attribute tidak aktif atau tidak ditemukan.', 'uuid' => ':attribute tidak valid.',
            'max' => ':attribute maksimal :max karakter.', 'unique' => ':attribute sudah digunakan.', 'boolean' => ':attribute harus bernilai benar atau salah.',
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'Kode Tim', 'name' => 'Nama Tim', 'staff_ids' => 'Anggota', 'staff_ids.*' => 'Pegawai', 'leader_staff_id' => 'Ketua', 'service_ids' => 'Layanan', 'service_ids.*' => 'Layanan'];
    }
}
