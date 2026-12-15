<?php

namespace App\Http\Controllers\Penganggaran;

use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Requests\Penganggaran\RenjaIndikatorRequest;
use App\Http\Requests\Penganggaran\RenjaRequest;
use App\Http\Requests\Penganggaran\RenjaSumberDanaRequest;
use App\Services\MasterData\MasterDataService;
use App\Services\Organisasi\UnitService;
use App\Services\Penganggaran\RenjaService;
use App\Services\Penjadwalan\JadwalService;
use App\Services\Referensi\LabelPrioritasService;
use App\Services\Referensi\Nomenklatur\SubKegiatanService;
use App\Services\Referensi\SatuanService;
use App\Services\Referensi\SumberDanaService;
use App\Services\Referensi\WilayahService;
use App\Services\Sistem\DokumenWorkflowService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Langkah 8a: Renja / Sub Kegiatan. Daftar & modal (data master generik) + halaman detail. */
class RenjaController extends MasterDataController
{
    protected string $route = 'penganggaran.renja';

    protected string|array $izin = 'renja';

    protected function service(): MasterDataService
    {
        return app(RenjaService::class);
    }

    private function renja(): RenjaService
    {
        return app(RenjaService::class);
    }

    protected function request(): string
    {
        return RenjaRequest::class;
    }

    protected function tampilan(): array
    {
        $jadwalAktif = $this->renja()->jadwalAktif();
        $bawaan = $this->renja()->jadwalDefault();
        $tombol = [];
        if ($jadwalAktif?->id_jadwal_sumber && auth()->user()->can('renja.create')) {
            $tombol[] = ['label' => 'Salin dari jadwal sumber', 'ikon' => 'ki-copy', 'url' => route('penganggaran.renja.salin'),
                'konfirmasi' => "Sub kegiatan unit Anda pada \"{$jadwalAktif->jadwalSumber->nama_jadwal}\" akan disalin ke \"{$jadwalAktif->nama_jadwal}\". Yang sudah ada dilewati."];
        }
        $bulan = RenjaService::BULAN;

        return [
            'judul' => 'Renja / Sub Kegiatan',
            'breadcrumb' => ['Penganggaran', 'Renja / Sub Kegiatan'],
            'ukuran_modal' => 'mw-900px',
            'tombol' => $tombol,
            'aksi' => [
                'detail' => ['label' => 'Detail: pagu, sumber dana, indikator', 'ikon' => 'ki-document', 'tautan' => true],
                'ajukan' => ['label' => 'Ajukan', 'ikon' => 'ki-send', 'warna' => 'success', 'konfirmasi' => 'Ajukan sub kegiatan ini ke TAPD?'],
            ],
            'kolom' => [
                ['data' => 'unit_teks', 'judul' => 'Unit', 'urut' => 'unit.kode_unit', 'lebar' => '175px'],
                ['data' => 'sub_kegiatan_teks', 'judul' => 'Sub Kegiatan', 'urut' => 'sub_kegiatan.kode_lengkap', 'lebar' => '300px'],
                ['data' => 'pagu_indikatif', 'judul' => 'Pagu Indikatif', 'format' => 'uang', 'urut' => 'sub_keg_bl.pagu_indikatif'],
                ['data' => 'pagu_rincian', 'judul' => 'Pagu Rincian', 'format' => 'uang', 'urut' => 'sub_keg_bl.pagu_rincian'],
                ['data' => 'total_sumber_dana', 'judul' => 'Sumber Dana', 'format' => 'uang'],
                ['data' => 'status_teks', 'judul' => 'Status', 'urut' => 'sub_keg_bl.status'],
            ],
            'form' => [
                ['nama' => 'id_unit', 'label' => 'Unit', 'tipe' => 'select-ajax', 'sumber' => 'pengaturan.perangkat-daerah.pilihan', 'wajib' => true, 'kunci_saat_ubah' => true],
                ['nama' => 'id_sub_kegiatan', 'label' => 'Sub kegiatan', 'tipe' => 'select-ajax', 'sumber' => 'referensi.sub-kegiatan.opsi', 'wajib' => true, 'kunci_saat_ubah' => true,
                    'bantuan' => 'Nomenklatur yang berlaku pada TA aktif. Baris baru masuk ke jadwal aktif'.($jadwalAktif ? ": {$jadwalAktif->nama_jadwal}." : ' (belum ada).')],
                ['nama' => 'waktu_pelaksanaan_start', 'label' => 'Pelaksanaan mulai', 'tipe' => 'select', 'opsi' => $bulan, 'lebar' => 6],
                ['nama' => 'waktu_pelaksanaan_finish', 'label' => 'Pelaksanaan selesai', 'tipe' => 'select', 'opsi' => $bulan, 'lebar' => 6],
                ['nama' => 'pagu_tahun_lalu', 'label' => 'Pagu tahun lalu', 'tipe' => 'uang', 'lebar' => 4],
                ['nama' => 'pagu_tahun_depan', 'label' => 'Prakiraan maju n+1', 'tipe' => 'uang', 'lebar' => 4],
                ['nama' => 'pagu_2tahun_depan', 'label' => 'Prakiraan maju n+2', 'tipe' => 'uang', 'lebar' => 4],
                ['nama' => 'lokasi', 'label' => 'Lokasi', 'tipe' => 'select-ajax-multi', 'sumber' => 'referensi.wilayah.opsi'],
                ['nama' => 'label', 'label' => 'Label prioritas', 'tipe' => 'select-ajax-multi', 'sumber' => 'referensi.label-prioritas.opsi'],
            ],
            'filter' => [
                ['nama' => 'jadwal', 'label' => 'Semua jadwal', 'tipe' => 'select', 'bawaan' => $bawaan?->id,
                    'opsi' => \App\Models\Penjadwalan\Jadwal::query()->where('tahun_anggaran', session('tahun_anggaran'))
                        ->orderByDesc('waktu_mulai')->pluck('nama_jadwal', 'id')->all()],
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
            'total_sumber_dana' => $model->total_sumber_dana ?? 0,
            'status_teks' => RenjaService::STATUS[$model->status],
        ]);
    }

    protected function aksiBaris(Model $model): array
    {
        $aksi = ['detail' => route('penganggaran.renja.detail', $model->id)];
        if (in_array('ajukan', app(DokumenWorkflowService::class)->aksiTersedia($model), true)) {
            $aksi['ajukan'] = route('penganggaran.renja.ajukan', $model->id);
        }

        return $aksi;
    }

    protected function bolehBaris(Model $model): array
    {
        $edit = app(DokumenWorkflowService::class)->bolehDiubah($model);

        return ['edit' => $edit, 'delete' => $edit];
    }

    protected function nilaiForm(Model $model): array
    {
        return array_merge(parent::nilaiForm($model), [
            'lokasi' => $model->lokasi()->pluck('id_wilayah')->all(),
            'label' => $model->label()->pluck('id_label_prioritas')->all(),
        ]);
    }

    protected function teksPilihan(Model $model): array
    {
        $wilayah = app(WilayahService::class);
        $label = app(LabelPrioritasService::class);

        return [
            'id_unit' => app(UnitService::class)->label($model->unit),
            'id_sub_kegiatan' => app(SubKegiatanService::class)->label($model->subKegiatan),
            'lokasi' => $model->lokasi()->with('wilayah')->get()->mapWithKeys(fn ($l) => [$l->id_wilayah => $wilayah->label($l->wilayah)])->all(),
            'label' => $model->label()->with('labelPrioritas')->get()->mapWithKeys(fn ($l) => [$l->id_label_prioritas => $label->label($l->labelPrioritas)])->all(),
        ];
    }

    // ------------------------------------------------------------------ halaman detail

    public function detail(int $id): View
    {
        $m = $this->renja()->cari($id);
        $m->load(['subKegiatan.kegiatan.program', 'jadwal', 'sumberdana.sumberDana', 'indikator.satuan', 'approvalLogs.pegawai.pegawaiProfil']);
        $user = auth()->user();
        $workflow = app(DokumenWorkflowService::class);
        $jadwal = app(JadwalService::class);
        $bolehUbah = $workflow->bolehDiubah($m);
        $gerbang = fn (string $f) => $jadwal->bolehInput($m->jadwal, $m->id_unit, $f);
        $sumberDana = app(SumberDanaService::class);
        $satuan = app(SatuanService::class);

        return view('penganggaran.renja.detail', [
            'm' => $m,
            'judul' => $this->renja()->label($m),
            'status' => RenjaService::STATUS[$m->status],
            'paguAcuan' => RenjaService::paguAcuan($m),
            'totalDana' => (string) $m->sumberdana->sum('nominal'),
            'jenisIndikator' => RenjaService::JENIS_INDIKATOR,
            'boleh' => [
                'dana' => $bolehUbah && $user->canAny(['renja.edit', 'rka-belanja.edit']) && ($gerbang('allow_sub_kegiatan') || $gerbang('allow_rincian_belanja')),
                'indikator' => $bolehUbah && $user->can('renja.edit') && $gerbang('allow_sub_kegiatan'),
                'pagu' => $bolehUbah && $user->can('renja.set-pagu') && $m->jadwal->status === 'aktif',
                'ajukan' => in_array('ajukan', $workflow->aksiTersedia($m), true),
            ],
            'js' => [
                'csrf' => csrf_token(),
                'url' => [
                    'dana' => route('penganggaran.renja.sumber-dana', $m->id),
                    'indikator' => route('penganggaran.renja.indikator', $m->id),
                    'pagu' => route('penganggaran.renja.pagu', $m->id),
                    'ajukan' => route('penganggaran.renja.ajukan', $m->id),
                    'opsi_dana' => route('referensi.sumber-dana.opsi'),
                    'opsi_satuan' => route('referensi.satuan.opsi'),
                ],
                'dana' => $m->sumberdana->map(fn ($d) => ['id_sumber_dana' => $d->id_sumber_dana, 'teks' => $sumberDana->label($d->sumberDana), 'nominal' => $d->nominal])->values(),
                'indikator' => $m->indikator->map(fn ($i) => ['jenis' => $i->jenis, 'uraian' => $i->uraian, 'id_satuan' => $i->id_satuan,
                    'satuan_teks' => $i->satuan ? $satuan->label($i->satuan) : null, 'target' => $i->target])->values(),
                'jenis' => RenjaService::JENIS_INDIKATOR,
            ],
        ]);
    }

    public function sumberDana(RenjaSumberDanaRequest $request, int $id): JsonResponse
    {
        $this->renja()->aturSumberDana($this->renja()->cari($id), $request->validated()['baris']);

        return response()->json(['message' => 'Sumber dana disimpan.']);
    }

    public function indikator(RenjaIndikatorRequest $request, int $id): JsonResponse
    {
        $this->renja()->aturIndikator($this->renja()->cari($id), $request->validated()['baris']);

        return response()->json(['message' => 'Indikator disimpan.']);
    }

    public function pagu(Request $request, int $id): JsonResponse
    {
        $pagu = $request->validate(['pagu_indikatif' => ['required', 'numeric', 'min:0', 'max:9999999999999999']], [], ['pagu_indikatif' => 'Pagu indikatif'])['pagu_indikatif'];
        $this->renja()->aturPagu($this->renja()->cari($id), bcadd((string) $pagu, '0', 2));

        return response()->json(['message' => 'Pagu indikatif disimpan.']);
    }

    public function ajukan(int $id): JsonResponse
    {
        $m = $this->renja()->ajukan($this->renja()->cari($id));

        return response()->json(['message' => '"'.$this->renja()->label($m->load('subKegiatan')).'" diajukan ke TAPD.']);
    }

    public function salin(): JsonResponse
    {
        $h = $this->renja()->salinDariSumber();

        return response()->json(['message' => "{$h['disalin']} sub kegiatan disalin, {$h['dilewati']} dilewati (sudah ada, gerbang unit tertutup, atau nomenklatur tidak berlaku)."]);
    }
}
