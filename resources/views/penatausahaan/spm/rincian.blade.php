{{-- F06 Rincian SPM + aksi alur. Dirender oleh App\Http\Controllers\Penatausahaan\SpmController::rincian(). Isi belanja & potongan dibaca dari SPP. --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan_ke_bud' => 'info', 'diterima_bud' => 'success', 'ditolak' => 'warning', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $ls = \App\Services\Penatausahaan\SppService::ls($m->jenis);
@endphp

@section('content')
  <x-toolbar title="Rincian SPM"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penatausahaan Pengeluaran'], ['label' => 'SPM', 'url' => route('penatausahaan.spm.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Perintah Membayar · {{ $jenis }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="spm_nomor">{{ $m->nomor_spm ?: 'Draft — nomor diberikan saat dikirim ke BUD (sesuai pengaturan penomoran)' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Tanggal SPM {{ $m->tanggal_spm->format('d-m-Y') }} ·
                SPP <a href="{{ route('penatausahaan.spp.rincian', $spp->id) }}" id="spm_spp">{{ $spp->nomor_spp }}</a> ({{ $spp->tanggal_spp->format('d-m-Y') }})
                · SPD acuan {{ $spp->spd?->nomor_spd ?? '—' }}
                @if ($spp->kontrak) · Kontrak {{ $spp->kontrak->nomor_kontrak }} @endif
                @foreach ($m->sp2d->sortBy('id') as $sp2d)
                  · SP2D @can('sp2d.view')<a href="{{ route('penatausahaan.sp2d.rincian', $sp2d->id) }}" class="spm-sp2d">{{ $sp2d->nomor_sp2d }}</a>@else{{ $sp2d->nomor_sp2d }}@endcan
                  ({{ \App\Services\Penatausahaan\Sp2dService::STATUS[$sp2d->status] ?? $sp2d->status }})
                @endforeach
              </div>
              <div class="fs-7 text-muted">
                @if ($ls) Penerima: <strong>{{ $spp->pihakKetiga?->nama }}</strong>
                  @if ($spp->pihakKetiga?->no_rekening) ({{ $spp->pihakKetiga->bank?->nama_bank }} {{ $spp->pihakKetiga->no_rekening }}) @endif
                @elseif ($spp->rekeningSkpd) Rekening bendahara: <strong>{{ $spp->rekeningSkpd->bank->nama_bank }} {{ $spp->rekeningSkpd->no_rekening }}</strong> a.n. {{ $spp->rekeningSkpd->nama_rekening }}
                @endif
              </div>
              <div class="fs-6 text-gray-800 mt-2">{{ $spp->uraian }}</div>
              @if ($m->alasan_tolak && in_array($m->status, ['draft', 'ditolak'], true))
                <div class="text-warning fs-7 mt-1" id="spm_alasan">
                  {{ $m->status === 'draft' ? 'Dikembalikan PA/KPA' : 'Ditolak BUD' }}: {{ $m->alasan_tolak }}</div>
              @elseif ($m->status === 'dibatalkan' && $m->alasan_tolak)
                <div class="text-danger fs-7 mt-1" id="spm_alasan">Dibatalkan: {{ $m->alasan_tolak }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="spm_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @if ($bolehUbah)
                  <button type="button" class="btn btn-light-primary btn-sm" id="spm_ubah_tanggal"><i class="ki-outline ki-calendar fs-4"></i> Ubah tanggal</button>
                @endif
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm spm-aksi" id="spm_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Nilai SPM (bruto)', $m->nilai_spm, 'bruto'], ['Potongan pajak', $m->nilai_potongan, 'potongan'], ['Nilai bersih dibayar', $m->nilai_bersih, 'bersih']] as [$l, $v, $k])
              <div class="col-sm-4">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900" data-total="{{ $k }}">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spm_masalah">
              <div class="fw-bold mb-1">Belum memenuhi syarat:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif (in_array($m->status, ['draft', 'diajukan_ke_bud'], true))
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spm_lolos">
              ✔ SPP acuan disetujui · ✔ Nilai & potongan sama dengan SPP · ✔ Tanggal sah · ✔ Penerima aktif —
              {{ $m->status === 'draft' ? 'siap ditandatangani & dikirim PA/KPA' : 'siap diterima BUD' }}
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          <div class="card mb-6">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Rincian Belanja (dari SPP)</h3></div>
            <div class="card-body pt-2 table-responsive">
              @if ($m->jenis === 'UP')
                <div class="text-muted" id="spm_up">SPM UP tidak dirinci per rekening belanja.</div>
              @else
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spm_tabel_rincian">
                  <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Sub Kegiatan · Rekening</th><th>Uraian</th><th class="text-end w-175px">Nilai</th></tr></thead>
                  <tbody>
                    @forelse ($rincian as $r)
                      <tr>
                        <td><div class="text-gray-600">{{ $r['kode_sub_kegiatan'] }} {{ $r['nama_sub_kegiatan'] }}</div><div class="fw-semibold">{{ $r['kode_akun'] }} {{ $r['nama_akun'] }}</div></td>
                        <td>{{ $r['uraian'] }}</td>
                        <td class="text-end">{{ $rp($r['nilai']) }}</td>
                      </tr>
                    @empty
                      <tr><td colspan="3" class="text-muted">Tidak ada rincian.</td></tr>
                    @endforelse
                  </tbody>
                  <tfoot><tr class="fw-bold fs-6"><td colspan="2">Total</td><td class="text-end">{{ $rp($rincian->sum(fn ($r) => (float) $r['nilai'])) }}</td></tr></tfoot>
                </table>
              @endif
            </div>
          </div>

          @if ($ls)
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Potongan Pajak (dari SPP)</h3></div>
              <div class="card-body pt-2 table-responsive">
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spm_tabel_potongan">
                  <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Jenis</th><th>Akun potongan</th><th>Uraian</th><th>Kode billing</th><th class="text-end w-175px">Nilai</th></tr></thead>
                  <tbody>
                    @forelse ($spp->potongan as $p)
                      <tr>
                        <td>{{ $jenisPajak[$p->jenis_pajak] ?? $p->jenis_pajak }}</td>
                        <td>{{ $p->akunPotongan?->kode_akun }} {{ $p->akunPotongan?->nama_akun }}</td>
                        <td>{{ $p->uraian }}</td>
                        <td>{{ $p->kode_billing }}</td>
                        <td class="text-end">{{ $rp($p->nilai) }}</td>
                      </tr>
                    @empty
                      <tr><td colspan="5" class="text-muted">Tidak ada potongan.</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          @endif
        </div>

        <div class="col-xl-3">
          <x-riwayat-persetujuan :logs="$m->approvalLogs" />
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };
      const swal = { showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
        customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' } };

      async function kirim(url, method, body) {
        const res = await fetch(url, {
          method, body: JSON.stringify(body),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = json.errors ? Object.values(json.errors)[0][0] : null;
          throw new Error(galat || json.message || `Terjadi kesalahan (${res.status}).`);
        }
        return json;
      }

      async function jalankan(tombol, url, method, body) {
        $(tombol).prop('disabled', true);
        try {
          const res = await kirim(url, method, body);
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $(tombol).prop('disabled', false);
        }
      }

      $('#spm_ubah_tanggal').on('click', async function () {
        const r = await Swal.fire({ ...swal, title: 'Ubah tanggal SPM', input: 'date', inputValue: {{ Js::from($m->tanggal_spm->toDateString()) }},
          inputValidator: (v) => (!v ? 'Tanggal SPM wajib diisi.' : undefined), icon: 'question' });
        if (r.isConfirmed) jalankan(this, {{ Js::from(route('penatausahaan.spm.update', $m->id)) }}, 'PUT', { tanggal_spm: r.value });
      });

      $('.spm-aksi').on('click', async function () {
        const d = this.dataset;
        const alasan = d.alasan === '1';
        const r = await Swal.fire({ ...swal,
          title: d.label + '?', text: d.konfirmasi, icon: alasan ? 'warning' : 'question',
          input: alasan ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
          inputValidator: alasan ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined,
        });
        if (r.isConfirmed) jalankan('.spm-aksi', d.url, 'POST', alasan ? { alasan: r.value } : {});
      });
    })();
  </script>
@endpush
