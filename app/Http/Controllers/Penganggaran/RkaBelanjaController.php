<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penganggaran\RkaKelompokRequest;
use App\Http\Requests\Penganggaran\RkaRincianRequest;
use App\Models\Penjadwalan\Jadwal;
use App\Services\MasterData\MasterDataService;
use App\Services\Penganggaran\RenjaService;
use App\Services\Penganggaran\RkaBelanjaService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Langkah 8b: RKA Belanja. Daftar (baca saja, baris sub_keg_bl) + halaman rincian per sub kegiatan.
 * Sub kegiatan sendiri ditambah lewat menu Renja.
 */
class RkaBelanjaController extends MasterDataController
{
    protected string $route = 'penganggaran.rka-belanja';

    protected string|array $izin = 'rka-belanja';

    protected function service(): MasterDataService
    {
        return app(RenjaService::class);
    }

    private function rka(): RkaBelanjaService
    {
        return app(RkaBelanjaService::class);
    }

    protected function request(): string
    {
        return RkaRincianRequest::class; // tidak dipakai: daftar baca saja
    }

    protected function tampilan(): array
    {
        return [
            'judul' => 'RKA Belanja',
            'breadcrumb' => ['Penganggaran', 'RKA Belanja'],
            'baca_saja' => true,
            'aksi' => [
                'rincian' => ['label' => 'Rincian belanja', 'ikon' => 'ki-row-horizontal', 'tautan' => true],
                'ajukan' => ['label' => 'Ajukan', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan sub kegiatan ini ke TAPD?'],
            ],
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '175px'],
                ['data' => 'sub_kegiatan_teks', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'lebar' => '300px'],
                ['data' => 'pagu_indikatif', 'judul' => 'Pagu Indikatif', 'format' => 'uang', 'urut' => 'sub_keg_bl.pagu_indikatif'],
                ['data' => 'pagu_rincian', 'judul' => 'Total Rincian', 'format' => 'uang', 'urut' => 'sub_keg_bl.pagu_rincian'],
                ['data' => 'sisa', 'judul' => 'Sisa Pagu', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'sub_keg_bl.status'],
            ],
            'form' => [],
            'filter' => [
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => app(RenjaService::class)->jadwalDefault()?->id,
                    'opsi' => Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))->orderByDesc('waktu_mulai')->pluck('nama_jadwal', 'id')->all()],
                ['nama' => 'unit', 'label' => 'Semua unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan'],
                ['nama' => 'status', 'label' => 'Semua status', 'tipe' => 'select', 'opsi' => RenjaService::STATUS],
            ],
        ];
    }

    protected function baris(Model $model): array
    {
        return array_merge(parent::baris($model), [
            'unit_teks' => $model->unit->nama_unit,
            'sub_kegiatan_teks' => $model->subKegiatan->kode_lengkap.' '.$model->subKegiatan->nama_sub_kegiatan,
            'sisa' => bcsub((string) $model->pagu_indikatif, (string) $model->pagu_rincian, 2),
            'status_teks' => RenjaService::STATUS[$model->status],
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['rincian' => route('penganggaran.rka-belanja.rincian', $model->id)];
        if (in_array('ajukan', app(DokumenWorkflowService::class)->aksiTersedia($model), true)) {
            $aksi['ajukan'] = route('penganggaran.renja.ajukan', $model->id);
        }

        return $aksi;
    }

    // ------------------------------------------------------------------ halaman rincian

    public function rincian(int $id): View
    {
        $m = $this->rka()->dokumen($id);
        $m->load(['subKegiatan.kegiatan.program', 'jadwal', 'sumberdana.sumberDana']);
        $user = auth()->user();
        $workflow = app(DokumenWorkflowService::class);
        $terbuka = $workflow->bolehDiubah($m) && app(JadwalService::class)->bolehInput($m->jadwal, $m->id_unit, 'allow_rincian_belanja');
        $kelompok = $this->rka()->kelompok($m);
        $rincian = $this->rka()->rincian($m);

        return view('penganggaran.rka-belanja.rincian', [
            'm' => $m,
            'judul' => app(RenjaService::class)->label($m),
            'status' => RenjaService::STATUS[$m->status],
            'pohon' => $this->pohon($kelompok, $rincian),
            'terbuka' => $terbuka,
            'boleh' => [
                'create' => $terbuka && $user->can('rka-belanja.create'),
                'edit' => $terbuka && $user->can('rka-belanja.edit'),
                'delete' => $terbuka && $user->can('rka-belanja.delete'),
                'ajukan' => in_array('ajukan', $workflow->aksiTersedia($m), true),
            ],
            'js' => [
                'csrf' => csrf_token(),
                'url' => [
                    'kelompok' => route('penganggaran.rka-belanja.kelompok.store', $m->id),
                    'rincian' => route('penganggaran.rka-belanja.rincian.store', $m->id),
                    'komponen' => route('penganggaran.rka-belanja.komponen', $m->id),
                    'satuan' => route('referensi.satuan.opsi'),
                    'ajukan' => route('penganggaran.renja.ajukan', $m->id),
                ],
                'kelompok' => $kelompok->map(fn ($k) => $k->only(['id', 'tipe', 'id_induk', 'uraian', 'urutan']))->values(),
                'rincian' => $rincian->mapWithKeys(fn ($r) => [$r->id => [
                    'id' => $r->id, 'id_kelompok' => $r->id_kelompok, 'id_akun' => $r->id_akun, 'akun_teks' => "{$r->akun->kode_akun} {$r->akun->nama_akun}",
                    'id_standar_harga' => $r->id_standar_harga, 'komponen_teks' => $r->nama_komponen, 'harga' => $r->harga_satuan,
                    'satuan' => $r->satuan->nama_satuan, 'id_sumberdana_subkeg' => $r->id_sumberdana_subkeg,
                    'spesifikasi_komponen' => $r->spesifikasi_komponen, 'ppn_persen' => $r->ppn_persen,
                    'koefisien' => $r->koefisien->sortBy('urutan')->map(fn ($c) => ['volume' => $c->volume, 'id_satuan' => $c->id_satuan, 'satuan_teks' => $c->satuan->nama_satuan])->values(),
                ]]),
                'dana' => $m->sumberdana->map(fn ($d) => ['id' => $d->id, 'text' => $d->sumberDana->nama_dana])->values(),
            ],
        ]);
    }

    /**
     * Susun baris tabel: subtitle → (rincian langsung) → paket → rincian, dengan subtotal per kelompok.
     *
     * @return array<int, array{jenis: string, data: mixed, total?: string}>
     */
    private function pohon($kelompok, $rincian): array
    {
        $perKelompok = $rincian->groupBy('id_kelompok');
        $jumlah = fn ($id) => (string) ($perKelompok->get($id)?->where('is_aktif', true)->sum('total_harga') ?? 0);
        $baris = [];

        foreach ($kelompok->whereNull('id_induk') as $s) {
            $paket = $kelompok->where('id_induk', $s->id);
            $total = bcadd($jumlah($s->id), (string) $paket->sum(fn ($p) => $jumlah($p->id)), 2);
            $baris[] = ['jenis' => 'subtitle', 'data' => $s, 'total' => $total];
            foreach ($perKelompok->get($s->id, []) as $r) {
                $baris[] = ['jenis' => 'rincian', 'data' => $r];
            }
            foreach ($paket as $p) {
                $baris[] = ['jenis' => 'paket', 'data' => $p, 'total' => bcadd($jumlah($p->id), '0', 2)];
                foreach ($perKelompok->get($p->id, []) as $r) {
                    $baris[] = ['jenis' => 'rincian', 'data' => $r];
                }
            }
        }

        return $baris;
    }

    public function komponen(Request $request, int $id): JsonResponse
    {
        return response()->json($this->rka()->opsiKomponen($this->rka()->dokumen($id), trim((string) $request->query('q', '')), max(1, (int) $request->query('page', 1))));
    }

    public function simpanKelompok(RkaKelompokRequest $request, int $id, ?int $idKelompok = null): JsonResponse
    {
        $m = $this->rka()->dokumen($id);
        $k = $idKelompok ? $this->rka()->cariKelompok($m, $idKelompok) : null;
        $k = $this->rka()->simpanKelompok($m, $request->validated(), $k);

        return response()->json(['message' => ($k->tipe === 'subtitle' ? 'Subtitle' : 'Paket').' disimpan.', 'id' => $k->id], $idKelompok ? 200 : 201);
    }

    public function hapusKelompok(int $id, int $idKelompok): JsonResponse
    {
        $m = $this->rka()->dokumen($id);
        $this->rka()->hapusKelompok($m, $this->rka()->cariKelompok($m, $idKelompok));

        return response()->json(['message' => 'Kelompok dihapus.']);
    }

    public function simpanRincian(RkaRincianRequest $request, int $id, ?int $idRincian = null): JsonResponse
    {
        $m = $this->rka()->dokumen($id);
        $r = $idRincian ? $this->rka()->cariRincian($m, $idRincian) : null;
        $r = $this->rka()->simpanRincian($m, $request->validated(), $r);

        return response()->json(['message' => 'Rincian disimpan: '.RenjaService::rupiah($r->total_harga).'.', 'id' => $r->id], $idRincian ? 200 : 201);
    }

    public function hapusRincian(int $id, int $idRincian): JsonResponse
    {
        $m = $this->rka()->dokumen($id);
        $this->rka()->hapusRincian($m, $this->rka()->cariRincian($m, $idRincian));

        return response()->json(['message' => 'Rincian dihapus.']);
    }
}
