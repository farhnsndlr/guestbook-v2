<?php

namespace App\Http\Requests\Public;

use App\Enums\IdentificationType;
use App\Models\Service;
use App\Services\LeadershipServiceAvailabilityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePublicGuestbookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('registration_key') && $this->header('Idempotency-Key') !== null) {
            $this->merge(['registration_key' => $this->header('Idempotency-Key')]);
        }
    }

    public function rules(): array
    {
        return [
            'registration_key' => ['required', 'uuid'],
            // Visitor fields
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'jenis_kelamin' => ['required', 'string', 'in:L,P'],
            'alamat' => ['required', 'string', 'max:1000'],
            'jenis_identitas' => ['required', 'string', Rule::in(IdentificationType::values())],
            'nomor_identitas' => ['required', 'string', 'max:50'],
            'telepon' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255'],

            // Visit fields
            'instansi' => ['required', 'string', 'max:255'],
            'jabatan' => ['required', 'string', 'max:255'],
            'layanan_id' => ['required', 'string', 'exists:services,id'],
            'pegawai_id' => ['prohibited'],
            'staff_id' => ['prohibited'],
            'team_id' => ['prohibited'],
            'catatan' => ['nullable', 'string', 'max:5000'],

            // Document
            'surat_tugas' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    /**
     * Customize the after-validation hook.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $serviceId = $this->input('layanan_id');
            if ($serviceId) {
                $service = Service::find($serviceId);
                if ($service && $service->isLeadershipCorrespondence()) {
                    if (! app(LeadershipServiceAvailabilityService::class)->isServiceActive()) {
                        $validator->errors()->add('layanan_id', 'Layanan Korespondensi Pimpinan belum dibuka hari ini.');
                    }
                }
            }
        });
    }

    /**
     * Custom validation messages in Indonesian.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'nama_lengkap.string' => 'Nama lengkap harus berupa teks.',
            'nama_lengkap.max' => 'Nama lengkap maksimal 255 karakter.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'jenis_kelamin.in' => 'Pilihan jenis kelamin tidak valid.',
            'alamat.required' => 'Alamat tempat tinggal wajib diisi.',
            'alamat.max' => 'Alamat tempat tinggal maksimal 1000 karakter.',
            'jenis_identitas.required' => 'Jenis identitas wajib dipilih.',
            'jenis_identitas.in' => 'Pilihan jenis identitas tidak valid.',
            'nomor_identitas.required' => 'Nomor identitas wajib diisi.',
            'nomor_identitas.max' => 'Nomor identitas maksimal 50 karakter.',
            'telepon.required' => 'Nomor telepon wajib diisi.',
            'telepon.max' => 'Nomor telepon maksimal 20 karakter.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.max' => 'Alamat email maksimal 255 karakter.',
            'instansi.required' => 'Nama instansi wajib diisi.',
            'instansi.max' => 'Nama instansi maksimal 255 karakter.',
            'jabatan.required' => 'Jabatan wajib diisi.',
            'jabatan.max' => 'Jabatan maksimal 255 karakter.',
            'layanan_id.required' => 'Layanan wajib dipilih.',
            'layanan_id.exists' => 'Layanan yang dipilih tidak valid.',
            'pegawai_id.prohibited' => 'Pegawai tidak boleh ditentukan oleh pengunjung.',
            'staff_id.prohibited' => 'Pegawai tidak boleh ditentukan oleh pengunjung.',
            'team_id.prohibited' => 'Tim kerja tidak boleh ditentukan oleh pengunjung.',
            'catatan.string' => 'Keperluan harus berupa teks.',
            'catatan.max' => 'Keperluan maksimal 5000 karakter.',
            'surat_tugas.required' => 'Surat tugas wajib diunggah.',
            'surat_tugas.file' => 'Surat tugas harus berupa file.',
            'surat_tugas.mimes' => 'Surat tugas harus berformat PDF.',
            'surat_tugas.max' => 'Ukuran surat tugas maksimal 10 MB.',
        ];
    }

    /**
     * Custom validation attribute names in Indonesian.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama_lengkap' => 'nama lengkap',
            'jenis_kelamin' => 'jenis kelamin',
            'alamat' => 'alamat tempat tinggal',
            'jenis_identitas' => 'jenis identitas',
            'nomor_identitas' => 'nomor identitas',
            'telepon' => 'nomor telepon',
            'email' => 'alamat email',
            'instansi' => 'nama instansi',
            'jabatan' => 'jabatan',
            'layanan_id' => 'layanan',
            'pegawai_id' => 'pegawai',
            'staff_id' => 'pegawai',
            'team_id' => 'tim kerja',
            'catatan' => 'keperluan',
            'surat_tugas' => 'surat tugas',
        ];
    }
}
