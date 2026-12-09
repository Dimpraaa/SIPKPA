<?php

namespace App\Http\Requests;

use App\Services\ForwardChainingEngine;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AturanEvaluasiRequest extends FormRequest
{
    public const NAMA_FAKTA = '/^[a-z][a-z0-9_]{1,39}$/';

    public function authorize(): bool
    {
        return $this->user()?->role === 'admin_akademik';
    }

    /** Baris syarat yang belum memilih fakta diabaikan. */
    protected function prepareForValidation(): void
    {
        $syarat = array_values(array_filter((array) $this->input('syarat', []), fn (mixed $row): bool => is_array($row) && filled($row['fakta'] ?? null)));
        $this->merge(['syarat' => $syarat, 'aktif' => $this->boolean('aktif'), 'hasil_fakta' => $this->input('hasil_fakta') ?: 'status']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $versiId = $this->route('versi')?->id ?? $this->route('aturan')?->versi_id;

        return [
            'kode' => ['required', 'string', 'max:20', 'regex:/^[A-Z][A-Z0-9_-]*$/', Rule::unique('aturan_evaluasi')->where('versi_id', $versiId)->ignore($this->route('aturan'))],
            'prioritas' => ['required', 'integer', 'between:1,999'],
            'aktif' => ['boolean'],
            'logika' => ['required', 'in:semua,salah_satu'],
            'syarat' => ['required', 'array', 'min:1', 'max:6'],
            'syarat.*.fakta' => ['required', 'string', 'regex:'.self::NAMA_FAKTA],
            'syarat.*.operator' => ['required', Rule::in(array_keys(ForwardChainingEngine::OPERATOR))],
            'syarat.*.nilai' => ['nullable', 'numeric', 'between:0,100'],
            'syarat.*.fakta_pembanding' => ['nullable', 'string', 'regex:'.self::NAMA_FAKTA],
            'hasil_fakta' => ['required', 'string', 'regex:'.self::NAMA_FAKTA],
            'hasil_nilai' => ['required', 'string', 'max:60'],
            'keterangan' => ['required', 'string', 'max:255'],
            'sumber' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->input('syarat', []) as $index => $syarat) {
                $butuhPembanding = ! in_array($syarat['operator'] ?? '', ForwardChainingEngine::OPERATOR_TANPA_PEMBANDING, true);
                if ($butuhPembanding && blank($syarat['nilai'] ?? null) && blank($syarat['fakta_pembanding'] ?? null)) {
                    $validator->errors()->add('syarat.'.$index.'.nilai', 'Syarat '.($index + 1).' memerlukan angka atau fakta pembanding.');
                }
            }
            if ($this->input('hasil_fakta') === 'status' && ! in_array($this->input('hasil_nilai'), ForwardChainingEngine::STATUS, true)) {
                $validator->errors()->add('hasil_nilai', 'Kesimpulan status harus salah satu dari: '.implode(', ', ForwardChainingEngine::STATUS).'.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['kode' => 'kode aturan', 'syarat' => 'kondisi IF', 'hasil_nilai' => 'hasil THEN', 'hasil_fakta' => 'fakta hasil'];
    }

    /** @return array{kode: string, prioritas: int, aktif: bool, kondisi: array<string, mixed>, hasil_fakta: string, hasil_nilai: string, keterangan: string, sumber: ?string} */
    public function dataAturan(): array
    {
        $data = $this->validated();
        $syarat = array_map(function (array $row): array {
            $item = ['fakta' => $row['fakta'], 'operator' => $row['operator']];
            if (! in_array($row['operator'], ForwardChainingEngine::OPERATOR_TANPA_PEMBANDING, true)) {
                if (filled($row['fakta_pembanding'] ?? null)) {
                    $item['fakta_pembanding'] = $row['fakta_pembanding'];
                } else {
                    $item['nilai'] = (float) $row['nilai'] == (int) $row['nilai'] ? (int) $row['nilai'] : (float) $row['nilai'];
                }
            }

            return $item;
        }, $data['syarat']);

        return [
            'kode' => $data['kode'], 'prioritas' => (int) $data['prioritas'], 'aktif' => (bool) $data['aktif'],
            'kondisi' => ['logika' => $data['logika'], 'syarat' => $syarat],
            'hasil_fakta' => $data['hasil_fakta'], 'hasil_nilai' => $data['hasil_nilai'],
            'keterangan' => $data['keterangan'], 'sumber' => $data['sumber'] ?? null,
        ];
    }
}
