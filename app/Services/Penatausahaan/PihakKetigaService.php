<?php

namespace App\Services\Penatausahaan;

use App\Exceptions\AturanBisnisException;
use App\Models\Penatausahaan\PihakKetiga;
use App\Services\Kepegawaian\PegawaiService;
use App\Services\MasterData\MasterDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Langkah 11c (F12): pihak ketiga penerima pembayaran LS (rekanan, pegawai, bendahara, lainnya). Lintas tahun & unit.
 *
 * Aturan:
 *  - bentuk perorangan: nama orang + kategori PNS / non-PNS; nama badan & PIC dikosongkan;
 *  - bentuk badan usaha: nama badan (perusahaan/jasa/usaha/lainnya), nama PIC & telepon wajib; kategori selalu
 *    non-PNS (PNS hanya perorangan); kolom nama diisi nama badan (nama tampilan di kontrak/SPP/SP2D);
 *  - telepon & NIK (perorangan / PIC) opsional; NIK 16 digit, terenkripsi & tersamar seperti NPWP;
 *  - NPWP 15/16 digit, disimpan terenkripsi (cast model); ditampilkan tersamar bagi yang tidak berhak ubah;
 *  - rekening bank diisi lengkap (bank + nomor + nama) atau dikosongkan semua; pasangan bank-nomor rekening
 *    unik di antara pihak ketiga yang belum dihapus (mencegah data ganda);
 *  - hanya pihak ketiga aktif yang ditawarkan di form kontrak / SPP;
 *  - yang sudah dirujuk kontrak, SPP, atau SP2D tidak dapat dihapus (nonaktifkan saja).
 */
class PihakKetigaService extends MasterDataService
{
    public const JENIS = ['rekanan' => 'Rekanan', 'pegawai' => 'Pegawai', 'bendahara' => 'Bendahara', 'lainnya' => 'Lainnya'];

    public const BENTUK = ['perorangan' => 'Perorangan', 'badan_usaha' => 'Badan Usaha'];

    public const KATEGORI = ['pns' => 'PNS', 'non_pns' => 'Non-PNS'];

    public const STATUS = ['1' => 'Aktif', '0' => 'Nonaktif'];

    protected function model(): string
    {
        return PihakKetiga::class;
    }

    public function kolomCari(): array
    {
        return ['pihak_ketiga.nama', 'pihak_ketiga.nama_pic', 'pihak_ketiga.no_rekening', 'pihak_ketiga.nama_rekening'];
    }

    public function urutDefault(): ?string
    {
        return 'pihak_ketiga.nama';
    }

    public function query(array $filter = []): Builder
    {
        return PihakKetiga::query()->select('pihak_ketiga.*')
            ->with('bank')
            ->when($filter['jenis'] ?? null, fn ($q, $v) => $q->where('pihak_ketiga.jenis', $v))
            ->when($filter['bentuk'] ?? null, fn ($q, $v) => $q->where('pihak_ketiga.bentuk', $v))
            ->when($filter['kategori'] ?? null, fn ($q, $v) => $q->where('pihak_ketiga.kategori', $v))
            ->when(isset($filter['status']), fn ($q) => $q->where('pihak_ketiga.active', (bool) $filter['status']));
    }

    public function label(Model $model): string
    {
        return $model->nama.' ('.(self::JENIS[$model->jenis] ?? $model->jenis).')';
    }

    protected function siapkan(array $data, Model $model): array
    {
        /** @var PihakKetiga $model */
        $teks = fn (?string $v) => $v !== null ? (trim($v) ?: null) : null;
        $data['telepon'] = $teks($data['telepon'] ?? null);
        $data['nik'] = $data['nik'] ?? null;
        if ($data['bentuk'] === 'badan_usaha') {
            $data['nama_badan'] = $teks($data['nama_badan'] ?? null);
            $data['nama_pic'] = $teks($data['nama_pic'] ?? null);
            $data['nama'] = $data['nama_badan'];
            $data['kategori'] = 'non_pns';
        } else {
            $data['nama'] = trim($data['nama']);
            $data['nama_badan'] = $data['nama_pic'] = null;
        }
        $data['active'] = (bool) ($data['active'] ?? false);
        $data['no_rekening'] = isset($data['no_rekening']) ? (preg_replace('/\s+/', '', $data['no_rekening']) ?: null) : null;
        $data['nama_rekening'] = isset($data['nama_rekening']) ? (trim($data['nama_rekening']) ?: null) : null;
        $data['id_bank'] = $data['id_bank'] ?? null;

        $isi = array_filter([$data['id_bank'], $data['no_rekening'], $data['nama_rekening']], fn ($v) => $v !== null);
        if (count($isi) > 0 && count($isi) < 3) {
            throw new AturanBisnisException('Rekening bank diisi lengkap (bank, nomor, dan nama pemilik rekening) atau dikosongkan semua.');
        }

        if ($data['no_rekening'] !== null) {
            $kembar = PihakKetiga::query()->where('id_bank', $data['id_bank'])->where('no_rekening', $data['no_rekening'])
                ->when($model->exists, fn ($q) => $q->whereKeyNot($model->id))->first();
            if ($kembar) {
                throw new AturanBisnisException("Rekening ini sudah terdaftar atas pihak ketiga \"{$kembar->nama}\".");
            }
        }

        return $data;
    }

    protected function cekHapus(Model $model): void
    {
        $dipakai = DB::table('kontrak')->where('id_pihak_ketiga', $model->id)->whereNull('deleted_at')->exists()
            || DB::table('spp')->where('id_pihak_ketiga', $model->id)->whereNull('deleted_at')->exists()
            || DB::table('sp2d')->where('id_pihak_ketiga', $model->id)->exists();
        if ($dipakai) {
            throw new AturanBisnisException("\"{$model->nama}\" sudah dipakai kontrak/SPP/SP2D dan tidak dapat dihapus. Nonaktifkan saja.");
        }
    }

    public static function samarkan(?string $npwp): string
    {
        return PegawaiService::samarkan($npwp);
    }
}
