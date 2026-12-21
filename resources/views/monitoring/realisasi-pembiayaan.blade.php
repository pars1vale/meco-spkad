{{-- PB03 Monitoring Realisasi Pembiayaan. Dirender oleh App\Http\Controllers\Monitoring\RealisasiPembiayaanController. --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $pct = fn ($v) => number_format((float) $v, 2, ',', '.').'%';
  $t1 = $kelompok['6.1']['total'];
  $t2 = $kelompok['6.2']['total'];
@endphp

@section('content')
  <x-toolbar title="Realisasi Pembiayaan" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Monitoring & Laporan'], ['label' => 'Realisasi Pembiayaan']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body py-5">
          <form method="get" action="{{ route('monitoring.realisasi-pembiayaan') }}" class="row g-3 align-items-end" id="mpb_filter">
            <div class="col-md-3">
              <label class="form-label fs-7">Posisi per tanggal</label>
              <input type="date" name="per" class="form-control form-control-sm" value="{{ $f['per'] ?? '' }}">
            </div>
            <div class="col-md-4">
              <label class="form-label fs-7">Cari rekening</label>
              <input type="text" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" placeholder="kode / nama">
            </div>
            <div class="col-md-2">
              <button type="submit" class="btn btn-sm btn-primary w-100"><i class="ki-outline ki-filter fs-4"></i> Tampilkan</button>
            </div>
          </form>
          <div class="text-muted fs-7 mt-3">
            Jadwal DPA aktif: <strong>{{ $jadwal?->nama_jadwal ?? 'belum ada' }}</strong> ·
            Realisasi penerimaan = penerimaan pembiayaan disahkan BUD (per tanggal masuk RKUD) · Realisasi pengeluaran = SP2D LS Pembiayaan terbit/cair ·
            Proses = belum disahkan / SPP belum ber-SP2D · Netto = penerimaan − pengeluaran
          </div>
        </div>
      </div>

      @if (! $jadwal)
        <div class="notice bg-light-warning rounded border-warning border border-dashed p-5 mb-6" id="mpb_kosong">Belum ada jadwal DPA aktif pada TA ini.</div>
      @else
        <div class="row g-4 mb-6" id="mpb_ringkas">
          @foreach ([['Penerimaan pembiayaan', $t1, 'success', 'penerimaan'], ['Pengeluaran pembiayaan', $t2, 'danger', 'pengeluaran']] as [$l, $t, $w, $k])
            <div class="col-md-4">
              <div class="card h-100" data-ringkas="{{ $k }}"><div class="card-body py-4">
                <div class="text-muted fs-7">{{ $l }} · anggaran {{ $rp($t['anggaran']) }}</div>
                <div class="fs-3 fw-bold text-{{ $w }}">{{ $rp($t['realisasi']) }}</div>
                <div class="text-muted fs-8">capaian <strong>{{ $pct($t['capaian']) }}</strong> · proses {{ $rp($t['proses']) }}</div>
                <div class="progress h-5px mt-2"><div class="progress-bar bg-{{ $w }}" style="width: {{ min((float) $t['capaian'], 100) }}%"></div></div>
              </div></div>
            </div>
          @endforeach
          <div class="col-md-4">
            <div class="card h-100" data-ringkas="netto"><div class="card-body py-4">
              <div class="text-muted fs-7">Pembiayaan netto · anggaran {{ $rp($netto['anggaran']) }}</div>
              <div class="fs-3 fw-bold text-primary" id="mpb_netto">{{ $rp($netto['realisasi']) }}</div>
              <div class="text-muted fs-8">realisasi penerimaan − realisasi pengeluaran</div>
            </div></div>
          </div>
        </div>

        @foreach ($kelompok as $kode => $g)
          @php $keluar = $kode === '6.2'; @endphp
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">{{ $kode }} {{ $g['judul'] }} <span class="badge badge-light ms-2">{{ $g['baris']->count() }}</span></h3>
            </div>
            <div class="card-body pt-2 table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="mpb_tabel_{{ $keluar ? 'keluar' : 'terima' }}">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th class="min-w-250px">Rekening</th><th class="text-end">Anggaran</th>
                    @if ($keluar)<th class="text-end">SPD sah</th>@endif
                    <th class="text-end">Proses</th><th class="text-end">Realisasi</th><th class="text-end">Sisa</th><th class="w-125px">Capaian</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($g['baris'] as $r)
                    <tr>
                      <td>
                        <div class="fw-semibold text-gray-800"><span class="text-gray-600">{{ $r['kode_akun'] }}</span> {{ $r['nama_akun'] }}</div>
                        <div class="text-muted fs-8">{{ $r['kode_unit'] }} {{ $r['nama_unit'] }}</div>
                      </td>
                      <td class="text-end">{{ $rp($r['anggaran']) }}</td>
                      @if ($keluar)<td class="text-end">{{ $rp($r['spd']) }}</td>@endif
                      <td class="text-end">{{ $rp($r['proses']) }}</td>
                      <td class="text-end fw-semibold">{{ $rp($r['realisasi']) }}</td>
                      <td class="text-end">{{ $rp($r['sisa']) }}</td>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <div class="progress h-6px flex-grow-1"><div class="progress-bar bg-{{ $keluar ? 'danger' : 'success' }}" style="width: {{ min((float) $r['capaian'], 100) }}%"></div></div>
                          <span class="fs-8">{{ $pct($r['capaian']) }}</span>
                        </div>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="{{ $keluar ? 7 : 6 }}" class="text-muted">Tidak ada rekening {{ strtolower($g['judul']) }} pada DPA pembiayaan yang disahkan.</td></tr>
                  @endforelse
                </tbody>
                @if ($g['baris']->isNotEmpty())
                  <tfoot>
                    <tr class="fw-bold fs-6 border-top">
                      <td>Total</td><td class="text-end">{{ $rp($g['total']['anggaran']) }}</td>
                      @if ($keluar)<td class="text-end">{{ $rp($g['total']['spd']) }}</td>@endif
                      <td class="text-end">{{ $rp($g['total']['proses']) }}</td><td class="text-end">{{ $rp($g['total']['realisasi']) }}</td>
                      <td class="text-end">{{ $rp($g['total']['sisa']) }}</td><td>{{ $pct($g['total']['capaian']) }}</td>
                    </tr>
                  </tfoot>
                @endif
              </table>
            </div>
          </div>
        @endforeach
      @endif
    </div>
  </div>
@endsection
