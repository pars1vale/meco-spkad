<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Services\MasterData\MasterDataService;
use App\Support\DataTables\DataTablesServer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller dasar halaman data master: satu view generik (resources/views/master-data/index.blade.php),
 * daftar DataTables server-side, modal tambah/ubah lewat AJAX, hapus & hapus banyak, pilihan select2.
 *
 * Route didaftarkan dengan Route::masterData() (AppServiceProvider), permission per aksi
 * <izin>.view / .create / .edit / .delete.
 *
 * Subkelas menentukan: service(), request(), tampilan() (judul, kolom, form, filter).
 */
abstract class MasterDataController extends Controller
{
    /** Awalan nama route, mis. 'referensi.urusan' */
    protected string $route;

    /** Awalan permission, mis. 'referensi' */
    protected string $izin;

    abstract protected function service(): MasterDataService;

    /** @return class-string<FormRequest> */
    abstract protected function request(): string;

    /**
     * judul, breadcrumb[], kolom[] {data, judul, urut?: ekspresi SQL, format?: aktif|uang|angka, lebar?},
     * form[] & filter[] {nama, label, tipe: text|textarea|number|uang|tahun|select|select-ajax|select-ajax-multi|switch,
     *   wajib?, opsi?: [nilai => teks], sumber?: nama route opsi, param?: [kunci filter => nama field],
     *   filter_tetap?: [kunci filter => nilai] (dikirim ke route opsi),
     *   lebar?: 1-12, bantuan?, bawaan?, kunci_saat_ubah?}, ukuran_modal?
     */
    abstract protected function tampilan(): array;

    /** Baris JSON DataTables; default: id + setiap kolom (mendukung relasi bertitik). */
    protected function baris(Model $model): array
    {
        $baris = ['id' => $model->getKey(), '_label' => $this->service()->label($model)];

        // data_set: kolom bertitik (relasi.kolom) menjadi objek bersarang, seperti yang dibaca DataTables
        foreach ($this->tampilan()['kolom'] as $k) {
            data_set($baris, $k['data'], data_get($model, $k['data']));
        }

        return $baris;
    }

    /** Nilai awal field form saat modal ubah dibuka. Field select-ajax-multi: array id. */
    protected function nilaiForm(Model $model): array
    {
        $nilai = [];

        foreach ($this->tampilan()['form'] as $f) {
            $v = $model->getAttribute($f['nama']);
            $nilai[$f['nama']] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }

        return $nilai;
    }

    /**
     * Teks awal untuk field select-ajax saat modal ubah dibuka: [nama field => teks];
     * select-ajax-multi: [nama field => [id => teks, ...]].
     */
    protected function teksPilihan(Model $model): array
    {
        return [];
    }

    public function index(): View
    {
        $t = $this->tampilan() + ['filter' => [], 'ukuran_modal' => 'mw-650px', 'breadcrumb' => []];
        $user = auth()->user();
        $izin = [
            'create' => $user->can("{$this->izin}.create"),
            'edit' => $user->can("{$this->izin}.edit"),
            'delete' => $user->can("{$this->izin}.delete"),
        ];

        return view('master-data.index', [
            't' => $t,
            'izin' => $izin,
            // konfigurasi public/assets/js/shared/master-data.js
            'js' => [
                'judul' => $t['judul'],
                'kolom' => $t['kolom'],
                'form' => collect($t['form'])->map(fn ($f) => [
                    'nama' => $f['nama'], 'tipe' => $f['tipe'], 'kunci_saat_ubah' => $f['kunci_saat_ubah'] ?? false,
                ])->values(),
                'izin' => $izin,
                'url' => [
                    'data' => route("{$this->route}.data"),
                    'dasar' => route("{$this->route}.store"),
                    'hapus_banyak' => route("{$this->route}.bulk-destroy"),
                ],
                'csrf' => csrf_token(),
            ],
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $service = $this->service();
        $kolom = collect($this->tampilan()['kolom'])
            ->filter(fn ($k) => isset($k['urut']))
            ->mapWithKeys(fn ($k) => [$k['data'] => $k['urut']])
            ->all();

        return DataTablesServer::respon(
            $request,
            $service->query($this->filter($request)),
            $kolom,
            $service->kolomCari(),
            fn (Model $m) => $this->baris($m),
            $service->urutDefault(),
        );
    }

    /** Pilihan select2: ?q=kata&filter[kunci]=nilai → {results: [{id, text}]} */
    public function opsi(Request $request): JsonResponse
    {
        return response()->json([
            'results' => $this->service()->opsi((string) $request->input('q', ''), (array) $request->input('filter', [])),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $model = $this->service()->cari($id);

        return response()->json(['data' => $this->nilaiForm($model), 'teks' => $this->teksPilihan($model)]);
    }

    public function store(): JsonResponse
    {
        $data = app($this->request())->validated();
        $model = $this->service()->simpan($data);

        return response()->json(['message' => 'Data berhasil ditambahkan.', 'id' => $model->getKey()], 201);
    }

    public function update(int $id): JsonResponse
    {
        $model = $this->service()->cari($id);
        $data = app($this->request())->validated();
        $this->service()->simpan($data, $model);

        return response()->json(['message' => 'Data berhasil diperbarui.']);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->service()->hapus($this->service()->cari($id));

        return response()->json(['message' => 'Data berhasil dihapus.']);
    }

    public function bulkDestroy(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer'])['ids'];
        $jumlah = $this->service()->hapusBanyak($ids);

        return response()->json(['message' => "$jumlah data berhasil dihapus."]);
    }

    /** Hanya filter yang dideklarasikan di tampilan() yang diteruskan ke service. */
    private function filter(Request $request): array
    {
        $boleh = collect($this->tampilan()['filter'] ?? [])->pluck('nama')->all();

        return collect((array) $request->input('filter', []))
            ->only($boleh)
            ->reject(fn ($v) => $v === null || $v === '')
            ->all();
    }
}
