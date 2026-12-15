<?php

namespace App\Http\Controllers;

use App\Http\Requests\LatihModelRequest;
use App\Models\ModelKlasifikasi;
use App\Models\PenilaianPkpa;
use App\Services\KlasifikasiService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ModelKlasifikasiController extends Controller
{
    public function index(): View
    {
        return view('model.index', [
            'models' => ModelKlasifikasi::with('pembuat')->latest('id')->paginate(10),
            'modelAktif' => ModelKlasifikasi::yangAktif(),
            'jumlahData' => KlasifikasiService::dataLatihan()->selectRaw('status_aktual, COUNT(*) as jumlah')->groupBy('status_aktual')->pluck('jumlah', 'status_aktual'),
        ]);
    }

    public function show(ModelKlasifikasi $model): View
    {
        $model->load('pembuat');

        return view('model.show', [
            'model' => $model, 'features' => PenilaianPkpa::FEATURE_LABELS,
            'dataUji' => $model->data()->where('bagian', 'uji')->with('peserta.angkatan')->get()->sortBy('peserta.nomor_peserta')->values(),
        ]);
    }

    public function store(LatihModelRequest $request, KlasifikasiService $service): RedirectResponse
    {
        $model = $service->latih($request->validated('nama_model'), $request->user()->id);

        return to_route('pengembang.show', $model)->with('success', 'Model selesai dilatih dan diuji. Periksa hasil ujinya, lalu aktifkan bila akan dipakai.');
    }

    public function activate(ModelKlasifikasi $model, KlasifikasiService $service): RedirectResponse
    {
        $service->aktifkan($model);

        return to_route('pengembang.show', $model)->with('success', $model->nama_model.' sekarang dipakai untuk klasifikasi.');
    }
}
