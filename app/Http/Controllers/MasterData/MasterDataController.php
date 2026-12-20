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

    /**
     * Awalan permission, mis. 'referensi' (→ referensi.view/create/edit/delete), atau peta per aksi
     * ['view' => ..., 'create' => ..., 'edit' => ..., 'delete' => ...] (harus sama dengan Route::masterData).
     */
    protected string|array $izin;

    abstract protected function service(): MasterDataService;

    /** @return class-string<FormRequest> */
    abstract protected function request(): string;

    /**
     * judul, breadcrumb[], aksi? {nama: {label, ikon, warna?, konfirmasi?, alasan?: bool, tautan?: bool,
     *   isian?: [{nama, label, tipe: text|date, bawaan?}] (field wajib di dialog konfirmasi, dikirim sebagai body; jangan digabung dengan alasan)}},
     * kolom[] {data, judul, urut?: ekspresi SQL, format?: aktif|uang|angka, lebar?},
     * form[] & filter[] {nama, label, tipe: text|textarea|number|uang|tahun|select|select-ajax|select-ajax-multi|switch,
     *   wajib?, opsi?: [nilai => teks], sumber?: nama route opsi, param?: [kunci filter => nama field],
     *   filter_tetap?: [kunci filter => nilai] (dikirim ke route opsi), hanya_saat_ubah?: bool,
     *   tipe tambahan: tanggal | waktu (datetime) | file (unggah; form dikirim multipart) | password,
     *   lebar?: 1-12, bantuan?, bawaan?, kunci_saat_ubah?,
     *   tampil_bila?: [nama field lain => [nilai, ...]] (field disembunyikan & tidak dikirim bila nilai field itu tidak cocok)}, ukuran_modal?,
     * tombol? [{label, ikon?, url, konfirmasi?, muat_ulang?}] (tombol toolbar → POST url, lalu tabel dimuat ulang atau seluruh halaman
     *   bila muat_ulang; sertakan hanya bila user berhak),
     * baca_saja? (tanpa tambah/ubah/hapus; cukup route index & data)
     * hanya_tambah? (tanpa ubah/hapus: dokumen yang setelah dibuat hanya bergerak lewat aksi alur, mis. SP2D)
     * sebelum? {view, data?} (partial Blade yang dirender di atas kartu tabel, mis. ringkasan)
     */
    abstract protected function tampilan(): array;

    /** Nama permission untuk aksi view/create/edit/delete. */
    protected function izin(string $aksi): string
    {
        return is_array($this->izin) ? $this->izin[$aksi] : "{$this->izin}.$aksi";
    }

    /**
     * Aksi tambahan yang tersedia untuk baris ini: [nama aksi => URL]. Nama aksi harus ada di tampilan()['aksi'].
     * Default: tidak ada. Sertakan hanya aksi yang statusnya cocok DAN permission-nya dimiliki user.
     */
    protected function aksiBaris(Model $model): array
    {
        return [];
    }

    /**
     * Ubah/hapus boleh untuk baris ini? Default: ya (permission sudah dicek di halaman).
     *
     * @return array{edit: bool, delete: bool}
     */
    protected function bolehBaris(Model $model): array
    {
        return ['edit' => true, 'delete' => true];
    }

    /** Baris JSON DataTables; default: id + setiap kolom (mendukung relasi bertitik). */
    protected function baris(Model $model): array
    {
        $baris = [
            'id' => $model->getKey(),
            '_label' => $this->service()->label($model),
            '_aksi' => (object) $this->aksiBaris($model),
            '_boleh' => $this->bolehBaris($model),
        ];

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
            if ($v instanceof \DateTimeInterface) {
                $v = $v->format(($f['tipe'] ?? '') === 'waktu' ? 'Y-m-d\TH:i' : 'Y-m-d');
            }
            $nilai[$f['nama']] = $f['tipe'] === 'file' ? null : $v;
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
        $baca = $t['baca_saja'] ?? false;
        $izin = [
            'create' => ! $baca && $user->can($this->izin('create')),
            'edit' => ! $baca && ! ($t['hanya_tambah'] ?? false) && $user->can($this->izin('edit')),
            'delete' => ! $baca && ! ($t['hanya_tambah'] ?? false) && $user->can($this->izin('delete')),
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
                    'hanya_saat_ubah' => $f['hanya_saat_ubah'] ?? false, 'tampil_bila' => $f['tampil_bila'] ?? null,
                ])->values(),
                'aksi' => $t['aksi'] ?? (object) [],
                'izin' => $izin,
                'url' => [
                    'data' => route("{$this->route}.data"),
                    'dasar' => $baca ? null : route("{$this->route}.store"),
                    'hapus_banyak' => $baca ? null : route("{$this->route}.bulk-destroy"),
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
