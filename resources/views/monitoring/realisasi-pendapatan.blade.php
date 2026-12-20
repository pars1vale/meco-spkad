{{-- P05 Monitoring Realisasi Pendapatan. Dirender oleh App\Http\Controllers\Monitoring\RealisasiPendapatanController. --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $pct = fn ($v) => number_format((float) $v, 2, ',', '.').'%';
  $rekap = $kelompok === 'skpd';
@endphp

@section('content')
  <x-toolbar title="Realisasi Pendapatan" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Monitoring & Laporan'], ['label' => 'Realisasi Pendapatan']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body py-5">
          <form method="get" action="{{ route('monitoring.realisasi-pendapatan') }}" class="row g-3 align-items-end" id="mrp_filter">
            <div class="col-md-2">
              <label class="form-label fs-7">Tampilkan</label>
              <select name="kelompok" class="form-select form-select-sm">
                @foreach ($opsiKelompok as $k => $l)<option value="{{ $k }}" @selected($kelompok === $k)>{{ $l }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label fs-7">Unit</label>
              <select name="unit" class="form-select form-select-sm" id="mrp_unit" data-placeholder="Pilih unit">
                @if ($unitPilih)<option value="{{ $unitPilih->id }}" selected>{{ $unitLabel }}</option>@endif
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label fs-7">Posisi per tanggal</label>
              <input type="date" name="per" class="form-control form-control-sm" value="{{ $f['per'] ?? '' }}">
            </div>
            <div class="col-md-2">
              <label class="form-label fs-7">Cari rekening</label>
              <input type="text" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" placeholder="kode / nama">
            </div>
            <div class="col-md-2">
              <button type="submit" class="btn btn-sm btn-primary w-100"><i class="ki-outline ki-filter fs-4"></i> Tampilkan</button>
            </div>
          </form>
          <div class="text-muted fs-7 mt-3">
            Jadwal DPA aktif: <strong>{{ $jadwal?->nama_jadwal ?? 'belum ada' }}</strong> ·
            TBP = diterima bendahara penerimaan · Realisasi = STS pendapatan diterima BUD (per tanggal masuk RKUD) · Capaian = realisasi ÷ anggaran
          </div>
        </div>
      </div>

      @if (! $jadwal)
        <div class="notice bg-light-warning rounded border-warning border border-dashed p-5 mb-6" id="mrp_kosong">Belum ada jadwal DPA aktif pada TA ini.</div>
      @elseif (! $rekap && ! $unitPilih)
        <div class="notice bg-light-primary rounded border-primary border border-dashed p-5 mb-6" id="mrp_pilih">Pilih unit untuk melihat realisasi per rekening, atau tampilkan rekap per unit.</div>
      @else
        <div class="row g-4 mb-6" id="mrp_ringkas">
          @foreach ([['Anggaran pendapatan', $total['anggaran'], 'gray-900'], ['Realisasi (diterima BUD)', $total['realisasi'], 'success'],
            ['Belum disetor / proses setor', bcadd($total['belum_setor'], $total['proses_setor'], 2), 'warning'], ['Sisa target', $total['sisa'], 'primary']] as [$l, $v, $w])
            <div class="col-md-3 col-6">
              <div class="card h-100"><div class="card-body py-4">
                <div class="text-muted fs-7">{{ $l }}</div>
                <div class="fs-3 fw-bold text-{{ $w }}">{{ $rp($v) }}</div>
                @if ($loop->index === 1)
                  <div class="text-muted fs-8">capaian <strong>{{ $pct($total['capaian']) }}</strong></div>
                  <div class="progress h-5px mt-2"><div class="progress-bar bg-success" style="width: {{ min($total['capaian'], 100) }}%"></div></div>
                @elseif ($loop->index === 2)
                  <div class="text-muted fs-8">TBP belum disetor {{ $rp($total['belum_setor']) }} · STS menunggu BUD {{ $rp($total['proses_setor']) }}</div>
                @endif
              </div></div>
            </div>
          @endforeach
        </div>

        <div class="card">
          <div class="card-header min-h-50px">
            <h3 class="card-title fs-5 fw-bold">{{ $opsiKelompok[$kelompok] }} <span class="badge badge-light ms-2">{{ $baris->count() }}</span></h3>
          </div>
          <div class="card-body pt-2 table-responsive">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="mrp_tabel">
              <thead>
                <tr class="text-gray-500 fw-bold text-uppercase">
                  <th class="min-w-250px">{{ $rekap ? 'Unit' : 'Rekening' }}</th><th class="text-end">Anggaran</th><th class="text-end">TBP diterima</th>
                  <th class="text-end">Belum disetor</th><th class="text-end">STS proses</th><th class="text-end">Realisasi</th><th class="text-end">Sisa target</th><th class="w-125px">Capaian</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($baris as $r)
                  <tr>
                    <td>
                      @if ($rekap)
                        <a href="{{ route('monitoring.realisasi-pendapatan', array_filter(['kelompok' => 'rekening', 'unit' => $r['kunci'], 'per' => $f['per'] ?? null])) }}" class="fw-semibold text-gray-800 text-hover-primary">
                          <span class="text-gray-600">{{ $r['kode'] }}</span> {{ $r['nama'] }}</a>
                      @else
                        <div class="fw-semibold text-gray-800"><span class="text-gray-600">{{ $r['kode'] }}</span> {{ $r['nama'] }}</div>
                        @if ($r['ket'])<div class="text-muted fs-8">{{ $r['ket'] }}</div>@endif
                      @endif
                    </td>
                    <td class="text-end">{{ $rp($r['anggaran']) }}</td>
                    <td class="text-end">{{ $rp($r['tbp']) }}</td>
                    <td class="text-end">{{ $rp($r['belum_setor']) }}</td>
                    <td class="text-end">{{ $rp($r['proses_setor']) }}</td>
                    <td class="text-end fw-semibold">{{ $rp($r['realisasi']) }}</td>
                    <td class="text-end {{ bccomp($r['sisa'], '0', 2) < 0 ? 'text-success' : '' }}">{{ $rp($r['sisa']) }}</td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress h-6px flex-grow-1"><div class="progress-bar bg-success" style="width: {{ min($r['capaian'], 100) }}%"></div></div>
                        <span class="fs-8">{{ $pct($r['capaian']) }}</span>
                      </div>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="8" class="text-muted">Tidak ada DPA pendapatan yang disahkan untuk pilihan ini.</td></tr>
                @endforelse
              </tbody>
              @if ($baris->isNotEmpty())
                <tfoot>
                  <tr class="fw-bold fs-6 border-top">
                    <td>Total</td><td class="text-end">{{ $rp($total['anggaran']) }}</td><td class="text-end">{{ $rp($total['tbp']) }}</td>
                    <td class="text-end">{{ $rp($total['belum_setor']) }}</td><td class="text-end">{{ $rp($total['proses_setor']) }}</td>
                    <td class="text-end">{{ $rp($total['realisasi']) }}</td><td class="text-end">{{ $rp($total['sisa']) }}</td><td>{{ $pct($total['capaian']) }}</td>
                  </tr>
                </tfoot>
              @endif
            </table>
          </div>
        </div>
      @endif
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    $(function () {
      $('#mrp_unit').select2({
        allowClear: true, placeholder: 'Pilih unit',
        ajax: { url: {{ Js::from(route('pengaturan.perangkat-daerah.pilihan')) }}, dataType: 'json', delay: 250,
          data: (p) => ({ q: p.term || '' }), processResults: (d) => ({ results: d.results || [] }) },
      });
    });
  </script>
@endpush
