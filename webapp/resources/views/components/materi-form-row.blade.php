@props(['index', 'materi' => [], 'kelompok'])
@php($materi = array_filter($materi, static fn (mixed $value): bool => is_scalar($value)))

<fieldset data-materi-row class="rounded-lg border border-slate-200 p-4">
    <legend class="px-2 text-sm font-semibold">Materi <span data-materi-number>{{ is_numeric($index) ? $index + 1 : '' }}</span></legend>
    <input data-field="urutan" type="hidden" name="materi[{{ $index }}][urutan]" value="{{ $materi['urutan'] ?? (is_numeric($index) ? $index + 1 : '') }}">
    <div class="grid gap-4 md:grid-cols-12">
        <div class="md:col-span-3">
            <label data-label="kelompok" for="materi-{{ $index }}-kelompok" class="label">Kelompok <span aria-hidden="true">*</span></label>
            <select data-field="kelompok" id="materi-{{ $index }}-kelompok" name="materi[{{ $index }}][kelompok]" class="input" required>
                @foreach ($kelompok as $value => $label)
                    <option value="{{ $value }}" @selected(($materi['kelompok'] ?? 'dasar') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-9">
            <label data-label="nama_materi" for="materi-{{ $index }}-nama_materi" class="label">Nama materi <span aria-hidden="true">*</span></label>
            <input data-field="nama_materi" id="materi-{{ $index }}-nama_materi" name="materi[{{ $index }}][nama_materi]" class="input" maxlength="255" required value="{{ $materi['nama_materi'] ?? '' }}">
        </div>
        <div class="md:col-span-6">
            <label data-label="komponen_nilai" for="materi-{{ $index }}-komponen_nilai" class="label">Komponen nilai</label>
            <select data-field="komponen_nilai" id="materi-{{ $index }}-komponen_nilai" name="materi[{{ $index }}][komponen_nilai]" class="input" aria-describedby="materi-komponen-help">
                <option value="">Tidak dipetakan</option>
                @foreach (\App\Models\MateriKurikulum::KOMPONEN_NILAI as $value => $label)
                    <option value="{{ $value }}" @selected(($materi['komponen_nilai'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-3">
            <label data-label="jumlah_sesi" for="materi-{{ $index }}-jumlah_sesi" class="label">Jumlah sesi <span aria-hidden="true">*</span></label>
            <input data-field="jumlah_sesi" id="materi-{{ $index }}-jumlah_sesi" name="materi[{{ $index }}][jumlah_sesi]" type="number" min="1" max="100" step="1" required class="input tabular-nums" value="{{ $materi['jumlah_sesi'] ?? 1 }}">
        </div>
        <div class="md:col-span-3">
            <label data-label="kkm" for="materi-{{ $index }}-kkm" class="label">KKM <span aria-hidden="true">*</span></label>
            <input data-field="kkm" id="materi-{{ $index }}-kkm" name="materi[{{ $index }}][kkm]" type="number" min="0" max="100" step="1" required class="input tabular-nums" value="{{ $materi['kkm'] ?? \App\Models\MateriKurikulum::KKM_DEFAULT }}">
        </div>
    </div>
    <div class="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" class="btn-secondary" data-materi-action="up">Naik</button>
        <button type="button" class="btn-secondary" data-materi-action="down">Turun</button>
        <button type="button" class="btn-secondary" data-materi-action="remove">Hapus materi</button>
    </div>
</fieldset>
