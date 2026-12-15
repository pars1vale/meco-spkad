{{-- Isi anggaran kas (RAK) per sub kegiatan. Dirender oleh App\Http\Controllers\Penganggaran\RakController::isi(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'divalidasi' => 'primary', 'ditetapkan' => 'success', 'dikunci' => 'dark', 'ditolak' => 'danger'][$m->status];
  $singkat = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
@endphp

@push('styles')
  <style>
    #rak_tabel input.rak-nilai { min-width: 115px; text-align: right; padding: .4rem .5rem; }
    #rak_tabel td.rak-kunci, #rak_tabel th.rak-kunci { position: sticky; left: 0; background: var(--bs-body-bg); z-index: 1; }
    #rak_tabel tr.rak-selisih td { color: var(--bs-danger); }
  </style>
@endpush

@section('content')
  <x-toolbar title="Anggaran Kas (RAK)"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penganggaran'], ['label' => 'Anggaran Kas (RAK)', 'url' => route('penganggaran.rak.index')], ['label' => 'Isi']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div>
              <h3 class="fw-bold text-gray-900 mb-2">{{ $judul }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">Jadwal: {{ $m->jadwal->nama_jadwal }}
                · Pelaksanaan {{ $m->waktu_pelaksanaan_start ? $bulan[$m->waktu_pelaksanaan_start].'–'.($bulan[$m->waktu_pelaksanaan_finish] ?? '?') : 'belum diisi (bagi rata Januari–Desember)' }}</div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4">{{ $status }}</span>
              <div>
                <a href="{{ route('penganggaran.rak.index') }}" class="btn btn-light btn-sm me-2">Kembali</a>
                @can('rka-belanja.view')
                  <a href="{{ route('penganggaran.rka-belanja.rincian', $m->id) }}" class="btn btn-light-primary btn-sm">Rincian belanja</a>
                @endcan
              </div>
            </div>
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-5 fs-6 text-gray-700">
              <div class="fw-bold mb-1">{{ count($masalah) }} rincian belum sesuai (Σ RAK harus sama dengan total rincian):</div>
              <ul class="mb-0">@foreach (array_slice($masalah, 0, 5) as $x)<li>{{ $x }}</li>@endforeach</ul>
              @if (count($masalah) > 5)<div class="text-muted fs-7">dan {{ count($masalah) - 5 }} lainnya.</div>@endif
            </div>
          @elseif ($rincian->isNotEmpty())
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-5 fs-6 text-gray-700">Seluruh rincian sudah memiliki RAK yang sesuai.</div>
          @endif
          @if (! $boleh)
            <div class="notice bg-light-info rounded border-info border border-dashed p-4 mt-4 fs-6 text-gray-700">
              RAK hanya dapat diubah oleh operator saat input RAK pada jadwal ini dibuka untuk unit ini dan dokumen belum ditetapkan.
            </div>
          @endif
        </div>
      </div>

      <div class="card mb-6">
        <div class="card-header min-h-60px">
          <h3 class="card-title fs-5 fw-bold">Rencana Penarikan per Bulan</h3>
          @if ($boleh && $rincian->isNotEmpty())
            <div class="card-toolbar gap-2">
              <button type="button" class="btn btn-light-primary btn-sm" id="rak_bagi_semua"><i class="ki-outline ki-abstract-26 fs-4"></i> Bagi rata semua</button>
              <button type="button" class="btn btn-primary btn-sm" id="rak_simpan"><i class="ki-outline ki-check fs-4"></i> Simpan</button>
            </div>
          @endif
        </div>
        <div class="card-body pt-2">
          @if ($rincian->isEmpty())
            <div class="text-muted text-center py-10">Belum ada rincian belanja pada sub kegiatan ini.</div>
          @else
            <div class="table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="rak_tabel">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th class="rak-kunci min-w-250px">Rincian</th>
                    <th class="text-end min-w-125px">Total Rincian</th>
                    @foreach ($singkat as $s)<th class="text-end">{{ $s }}</th>@endforeach
                    <th class="text-end min-w-125px">Σ RAK</th>
                    <th class="text-end min-w-100px">Selisih</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($rincian as $r)
                    @php $nilai = $r->rak->pluck('nilai', 'bulan'); @endphp
                    <tr data-id="{{ $r->id }}" data-total="{{ $r->total_harga }}">
                      <td class="rak-kunci">
                        <div class="text-gray-800 fw-semibold">{{ $r->nama_komponen }}</div>
                        <div class="text-muted">{{ $r->akun->kode_akun }} · {{ $r->kelompok->uraian }}</div>
                        @if ($boleh)<a href="#" class="fs-8 rak-bagi-baris">bagi rata baris ini</a>@endif
                      </td>
                      <td class="text-end fw-semibold">{{ $rp($r->total_harga) }}</td>
                      @foreach (range(1, 12) as $b)
                        <td class="text-end">
                          @if ($boleh)
                            <input type="number" step="0.01" min="0" class="form-control form-control-sm rak-nilai" data-bulan="{{ $b }}" value="{{ isset($nilai[$b]) ? (float) $nilai[$b] : '' }}">
                          @else
                            {{ isset($nilai[$b]) ? $rp($nilai[$b]) : '-' }}
                          @endif
                        </td>
                      @endforeach
                      <td class="text-end fw-semibold rak-jumlah">{{ $rp($r->rak->sum('nilai')) }}</td>
                      <td class="text-end rak-sisa">{{ $rp(bcsub((string) $r->total_harga, (string) $r->rak->sum('nilai'), 2)) }}</td>
                    </tr>
                  @endforeach
                </tbody>
                <tfoot>
                  <tr class="fw-bold fs-6">
                    <td class="rak-kunci">Total</td>
                    <td class="text-end">{{ $rp($rincian->sum('total_harga')) }}</td>
                    @foreach (range(1, 12) as $b)<td class="text-end rak-total-bulan" data-bulan="{{ $b }}">{{ $rp($rincian->sum(fn ($r) => $r->rak->firstWhere('bulan', $b)?->nilai ?? 0)) }}</td>@endforeach
                    <td class="text-end" id="rak_total">{{ $rp($rincian->sum(fn ($r) => $r->rak->sum('nilai'))) }}</td>
                    <td class="text-end" id="rak_selisih"></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          @endif
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const cfg = {{ Js::from($js) }};
      const $t = $('#rak_tabel');
      if (!$t.length || !$t.find('.rak-nilai').length) return;
      const rp = (sen) => (sen / 100).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const sen = (v) => Math.round(Number(v || 0) * 100);
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, { method, body: JSON.stringify(body || {}), headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = Object.values(json.errors || {}).flat();
          throw new Error(galat.length ? galat.join(' ') : (json.message || `Terjadi kesalahan (${res.status}).`));
        }
        return json;
      }

      // sama dengan RakService::rata(): bagi dalam sen, sisa ke bulan terakhir pelaksanaan
      function rata(totalSen) {
        const mulai = cfg.pelaksanaan[0] || 1;
        const selesai = cfg.pelaksanaan[1] && cfg.pelaksanaan[1] >= mulai ? cfg.pelaksanaan[1] : 12;
        const n = selesai - mulai + 1;
        const per = Math.floor(totalSen / n);
        const hasil = {};
        for (let b = 1; b <= 12; b++) hasil[b] = b >= mulai && b <= selesai ? per : 0;
        hasil[selesai] = totalSen - per * (n - 1);
        return hasil;
      }

      function hitung() {
        const bulan = Array(13).fill(0);
        let semua = 0; let selisihSemua = 0;
        $t.find('tbody tr').each(function () {
          let jml = 0;
          $(this).find('.rak-nilai').each(function () { const v = sen(this.value); jml += v; bulan[this.dataset.bulan] += v; });
          const sisa = sen(this.dataset.total) - jml;
          semua += jml; selisihSemua += Math.abs(sisa);
          $(this).find('.rak-jumlah').text(rp(jml));
          $(this).find('.rak-sisa').text(rp(sisa));
          $(this).toggleClass('rak-selisih', sisa !== 0);
        });
        $t.find('.rak-total-bulan').each(function () { $(this).text(rp(bulan[this.dataset.bulan])); });
        $('#rak_total').text(rp(semua));
        $('#rak_selisih').text(selisihSemua ? 'belum sesuai' : 'sesuai').toggleClass('text-danger', !!selisihSemua).toggleClass('text-success', !selisihSemua);
      }
      $t.on('input', '.rak-nilai', hitung);
      $t.on('click', '.rak-bagi-baris', function (e) {
        e.preventDefault();
        const $tr = $(this).closest('tr');
        const h = rata(sen($tr.data('total')));
        $tr.find('.rak-nilai').each(function () { const v = h[this.dataset.bulan]; this.value = v ? (v / 100).toFixed(2) : ''; });
        hitung();
      });
      hitung();

      $('#rak_simpan').on('click', async function () {
        const nilai = {};
        $t.find('tbody tr').each(function () {
          const baris = {};
          $(this).find('.rak-nilai').each(function () { baris[this.dataset.bulan] = this.value === '' ? 0 : this.value; });
          nilai[this.dataset.id] = baris;
        });
        this.disabled = true;
        try {
          const res = await kirim(cfg.url.simpan, 'PUT', { nilai });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
      });

      $('#rak_bagi_semua').on('click', async function () {
        const r = await Swal.fire({
          title: 'Bagi rata semua rincian?', text: 'RAK seluruh rincian akan ditimpa dengan pembagian rata ke bulan pelaksanaan.', icon: 'warning',
          showCancelButton: true, confirmButtonText: 'Ya, bagi rata', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' },
        });
        if (!r.isConfirmed) return;
        this.disabled = true;
        try {
          const res = await kirim(cfg.url.bagi_rata, 'POST', {});
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
      });
    })();
  </script>
@endpush
