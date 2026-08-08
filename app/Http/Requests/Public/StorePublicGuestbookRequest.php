<?php

namespace App\Http\Requests\Public;

use App\Enums\IdentificationType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
    public function rules(): array
    {
        return [
            // Visitor fields
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'jenis_kelamin' => ['required', 'string', 'in:L,P'],
            'alamat' => ['required', 'string', 'max:1000'],
            'jenis_identitas' => ['required', 'string', Rule::in(IdentificationType::values())],
            'nomor_identitas' => ['required', 'string', 'max:50'],
            'telepon' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],

            // Visit fields
            'instansi' => ['required', 'string', 'max:255'],
            'jabatan' => ['required', 'string', 'max:255'],
            'layanan_id' => ['required', 'string', 'exists:services,id'],
            'pegawai_id' => ['required', 'string', 'exists:staff,id'],
            'catatan' => ['nullable', 'string', 'max:5000'],

            // Document
            'surat_tugas' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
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
            'pegawai_id' => 'pegawai yang dituju',
            'catatan' => 'catatan tambahan',
            'surat_tugas' => 'surat tugas',
        ];
    }
}
