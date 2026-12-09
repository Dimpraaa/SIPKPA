<?php

namespace App\Http\Requests;

use App\Models\MateriKurikulum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KurikulumRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin_akademik';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'versi' => ['required', 'string', 'max:80', Rule::unique('kurikulum_pkpa')->ignore($this->route('kurikulum'))],
            'materi' => ['required', 'array', 'min:1', 'max:100'],
            'materi.*' => ['required', 'array:kelompok,nama_materi,jumlah_sesi,kkm,komponen_nilai,urutan'],
            'materi.*.kelompok' => ['required', Rule::in(array_keys(MateriKurikulum::KELOMPOK))],
            'materi.*.nama_materi' => ['required', 'string', 'max:255'],
            'materi.*.jumlah_sesi' => ['required', 'integer', 'between:1,100'],
            'materi.*.kkm' => ['required', 'integer', 'between:0,100'],
            'materi.*.komponen_nilai' => ['nullable', Rule::in(array_keys(MateriKurikulum::KOMPONEN_NILAI))],
            'materi.*.urutan' => ['required', 'integer', 'between:1,100', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Nama kurikulum wajib diisi.',
            'versi.required' => 'Kode versi wajib diisi.',
            'versi.unique' => 'Kode versi sudah digunakan. Gunakan kode versi yang berbeda.',
            'materi.required' => 'Tambahkan sedikitnya satu materi.',
            'materi.max' => 'Maksimal 100 materi dalam satu kurikulum.',
            'materi.*.array' => 'Kolom materi tidak sesuai.',
            'materi.*.kelompok.in' => 'Pilih kelompok materi yang tersedia.',
            'materi.*.nama_materi.required' => 'Nama setiap materi wajib diisi.',
            'materi.*.jumlah_sesi.integer' => 'Jumlah sesi harus berupa bilangan bulat.',
            'materi.*.jumlah_sesi.between' => 'Jumlah sesi harus antara 1 dan 100.',
            'materi.*.kkm.required' => 'KKM setiap materi wajib diisi.',
            'materi.*.kkm.integer' => 'KKM harus berupa bilangan bulat.',
            'materi.*.kkm.between' => 'KKM harus antara 0 dan 100.',
            'materi.*.komponen_nilai.in' => 'Pilih komponen nilai yang tersedia.',
            'materi.*.urutan.distinct' => 'Urutan materi tidak boleh berulang.',
        ];
    }
}
