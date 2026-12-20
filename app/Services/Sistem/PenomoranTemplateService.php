<?php

namespace App\Services\Sistem;

use App\Exceptions\AturanBisnisException;
use App\Models\Sistem\Penomoran;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Menu F17: baris TEMPLATE penomoran (id_unit & periode_berjalan NULL), satu per jenis dokumen per TA.
 * Baris COUNTER dibuat & dinaikkan hanya oleh PenomoranService; di sini hanya dibaca (jumlah nomor terbit).
 *
 * Setelah ada nomor yang terbit, cakupan & reset periode dikunci (mengubahnya memutus urutan nomor);
 * format, panjang urut, dan saat pemberian tetap boleh diubah.
 */
class PenomoranTemplateService extends MasterDataService
{
    public const JENIS = ['spd' => 'SPD', 'spp' => 'SPP', 'spm' => 'SPM', 'sp2d' => 'SP2D', 'spj' => 'SPJ', 'tbp' => 'TBP', 'sts' => 'STS',
        'penerimaan_pembiayaan' => 'Penerimaan Pembiayaan'];

    public const CAKUPAN = ['global' => 'Global (satu urutan se-pemda)', 'unit' => 'Per unit (urutan masing-masing SKPD)'];

    public const RESET = ['tahunan' => 'Tahunan', 'bulanan' => 'Bulanan'];

    public const DIBERIKAN = [
        'simpan' => 'Saat dokumen dibuat',
        'ajukan' => 'Saat diajukan',
        'otorisasi' => 'Saat disetujui / diotorisasi',
        'terbit' => 'Saat diterbitkan / disahkan',
    ];

    protected function model(): string
    {
        return Penomoran::class;
    }

    public function kolomCari(): array
    {
        return ['penomoran.jenis_dokumen', 'penomoran.format_nomor'];
    }

    public function urutDefault(): ?string
    {
        return 'penomoran.jenis_dokumen';
    }

    public function query(array $filter = []): Builder
    {
        return Penomoran::query()
            ->select('penomoran.*')
            ->selectSub(
                Penomoran::query()->from('penomoran as c')->selectRaw('COALESCE(SUM(c.nomor_terakhir), 0)')
                    ->whereColumn('c.tahun_anggaran', 'penomoran.tahun_anggaran')
                    ->whereColumn('c.jenis_dokumen', 'penomoran.jenis_dokumen'),
                'jumlah_terbit',
            )
            ->where('penomoran.tahun_anggaran', $this->tahun())
            ->whereNull('penomoran.id_unit')
            ->whereNull('penomoran.periode_berjalan');
    }

    protected function queryHapus(): Builder
    {
        return $this->query();
    }

    public function cari(int|string $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    public function label(Model $model): string
    {
        return self::JENIS[$model->jenis_dokumen].' TA '.$model->tahun_anggaran;
    }

    /** Sudah ada nomor yang terbit (atau counter yang dibuat) untuk jenis dokumen & tahun template ini? */
    public function sudahTerpakai(Penomoran $template): bool
    {
        return Penomoran::query()
            ->where('tahun_anggaran', $template->tahun_anggaran)
            ->where('jenis_dokumen', $template->jenis_dokumen)
            ->where(fn ($q) => $q->where('nomor_terakhir', '>', 0)->orWhere('id', '!=', $template->getKey()))
            ->exists();
    }

    protected function siapkan(array $data, Model $model): array
    {
        if ($model->exists) {
            // jenis dokumen & tahun tidak berubah setelah dibuat
            $data['jenis_dokumen'] = $model->jenis_dokumen;
            $data['tahun_anggaran'] = $model->tahun_anggaran;

            if ($this->sudahTerpakai($model)
                && ($data['cakupan'] !== $model->cakupan || $data['reset_periode'] !== $model->reset_periode)) {
                throw new AturanBisnisException('Nomor '.self::JENIS[$model->jenis_dokumen].' sudah terbit pada TA ini: cakupan dan reset periode tidak dapat diubah lagi.');
            }
        } else {
            $data['tahun_anggaran'] = $this->tahun();
            $ada = Penomoran::query()->where('tahun_anggaran', $data['tahun_anggaran'])->where('jenis_dokumen', $data['jenis_dokumen'])
                ->whereNull('id_unit')->whereNull('periode_berjalan')->exists();
            if ($ada) {
                throw new AturanBisnisException('Format penomoran '.self::JENIS[$data['jenis_dokumen']]." TA {$data['tahun_anggaran']} sudah ada; ubah data yang ada.");
            }
        }

        $format = $data['format_nomor'];
        if ($data['cakupan'] === 'unit' && ! str_contains($format, '{KODE_UNIT}')) {
            throw new AturanBisnisException('Penomoran per unit wajib memuat {KODE_UNIT} agar nomor antar-unit tidak kembar.');
        }
        if ($data['reset_periode'] === 'bulanan' && ! str_contains($format, '{BULAN}') && ! str_contains($format, '{BULAN_ROMAWI}')) {
            throw new AturanBisnisException('Penomoran dengan reset bulanan wajib memuat {BULAN} atau {BULAN_ROMAWI} agar nomor antar-bulan tidak kembar.');
        }

        // baris template sendiri tidak pernah punya unit/periode
        $data['id_unit'] = null;
        $data['periode_berjalan'] = null;

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        if ($this->sudahTerpakai($model)) {
            throw new AturanBisnisException('Format penomoran '.self::JENIS[$model->jenis_dokumen].' tidak dapat dihapus karena sudah ada nomor yang terbit.');
        }
    }
}
