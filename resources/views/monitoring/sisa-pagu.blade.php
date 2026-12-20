{{-- F15 Monitoring Sisa Pagu. Dirender oleh App\Http\Controllers\Monitoring\SisaPaguController; data dari MonitoringSisaPaguService. --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $pct = fn ($v) => number_format((float) $v, 2, ',', '.').'%';
  $rincian = $kelompok === 'rincian';
  $rekapSkpd = $kelompok === 'skpd';
@endphp

@section('content')
  <x-toolbar title="Monitoring Sisa Pagu" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Monitoring & Laporan'], ['label' => 'Monitoring Sisa Pagu']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body py-5">
          <form method="get" action="{{ route('monitoring.sisa-pagu') }}" class="row g-3 align-items-end" id="msp_filter">
            <div class="col-md-2">
              <label class="form-label fs-7">Kelompokkan per</label>
              <select name="kelompok" class="form-select form-select-sm">
                @foreach ($opsiKelompok as $k => $l)<option value="{{ $k }}" @selected($kelompok === $k)>{{ $l }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label fs-7">Unit</label>
              <select name="unit" class="form-select form-select-sm" id="msp_unit" data-placeholder="Pilih unit">
                @if ($unitPilih)<option value="{{ $unitPilih->id }}" selected>{{ $unitLabel }}</option>@endif
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label fs-7">Posisi per tanggal</label>
              <input type="date" name="per" class="form-control form-control-sm" value="{{ $f['per'] ?? '' }}">
            </div>
            <div class="col-md-2">
              <label class="form-label fs-7">Cari</label>
              <input type="text" name="q" class="form-control form-control-sm" value="{{ $f['q'] ?? '' }}" placeholder="kode / uraian">
            </div>
            <div class="col-md-2 d-flex flex-column gap-2">
              <label class="form-check form-check-sm form-check-custom">
                <input class="form-check-input" type="checkbox" name="semua_sub_unit" value="1" @checked($f['semua_sub_unit'] ?? false)>
                <span class="form-check-label fs-7">Sertakan sub unit</span>
              </label>
              <button type="submit" class="btn btn-sm btn-primary"><i class="ki-outline ki-filter fs-4"></i> Tampilkan</button>
            </div>
          </form>
          <div class="text-muted fs-7 mt-3">
            Jadwal DPA aktif: <strong>{{ $jadwal?->nama_jadwal ?? 'belum ada' }}</strong> ·
            Realisasi: LS = SP2D terbit/cair, UP/GU/TU = SPJ disahkan, dikurangi contra pos (STS diterima BUD) · Outstanding: SPP LS belum ber-SP2D & SPJ belum disahkan ·
            Serapan = realisasi ÷ pagu{{ $levelSpd ? ' · Level SPD: '.$levelSpd : '' }}
          </div>
        </div>
      </div>

      @if (! $jadwal)
        <div class="notice bg-light-warning rounded border-warning border border-dashed p-5 mb-6" id="msp_kosong">Belum ada jadwal DPA aktif pada TA ini.</div>
      @elseif (! $rekapSkpd && ! $unitPilih)
        <div class="notice bg-light-primary rounded border-primary border border-dashed p-5 mb-6" id="msp_pilih">Pilih unit untuk melihat posisi pagu, atau kelompokkan per SKPD.</div>
      @else
        <div class="row g-4 mb-6" id="msp_ringkas">
          @foreach ([['Pagu DPA', $total['pagu'], 'gray-900'], ['Realisasi', $total['realisasi'], 'success'], ['Outstanding', $total['outstanding'], 'warning'],
            ['Sisa pagu', $total['sisa'], 'primary']] as [$l, $v, $w])
            <div class="col-md-3 col-6">
              <div class="card h-100"><div class="card-body py-4">
                <div class="text-muted fs-7">{{ $l }}</div>
                <div class="fs-3 fw-bold text-{{ $w }}" data-total="{{ \Illuminate\Support\Str::slug($l) }}">{{ $rp($v) }}</div>
                @if ($l === 'Realisasi')
                  <div class="text-muted fs-8">LS {{ $rp($total['realisasi_ls']) }} · SPJ {{ $rp($total['realisasi_spj']) }}@if ((float) $total['contra_pos']) · contra pos −{{ $rp($total['contra_pos']) }}@endif · serapan <strong>{{ $pct($total['serapan']) }}</strong></div>
                  <div class="progress h-5px mt-2"><div class="progress-bar bg-success" style="width: {{ min($total['serapan'], 100) }}%"></div></div>
                @endif
              </div></div>
            </div>
          @endforeach
        </div>

        @if ($spd)
          <div class="notice d-flex flex-wrap gap-6 bg-light-info rounded border-info border border-dashed p-4 mb-6 fs-6" id="msp_spd">
            <div><span class="text-muted">SPD kumulatif sah{{ $rekapSkpd ? '' : ' (tingkat SKPD)' }}:</span> <strong>{{ $rp($spd['spd']) }}</strong></div>
            <div><span class="text-muted">Terpakai (realisasi + outstanding):</span> <strong>{{ $rp($spd['terpakai']) }}</strong></div>
            <div><span class="text-muted">Sisa SPD:</span> <strong class="{{ bccomp($spd['sisa_spd'], '0', 2) < 0 ? 'text-danger' : '' }}">{{ $rp($spd['sisa_spd']) }}</strong></div>
          </div>
        @endif

        <div class="card">
          <div class="card-header min-h-50px">
            <h3 class="card-title fs-5 fw-bold">{{ $opsiKelompok[$kelompok] }} <span class="badge badge-light ms-2">{{ $baris->count() }}</span></h3>
          </div>
          <div class="card-body pt-2 table-responsive">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="msp_tabel">
              <thead>
                <tr class="text-gray-500 fw-bold text-uppercase">
                  <th class="min-w-250px">{{ $opsiKelompok[$kelompok] }}</th>
                  <th class="text-end">Pagu</th><th class="text-end">Realisasi LS</th><th class="text-end">Realisasi SPJ</th><th class="text-end">Contra pos</th>
                  <th class="text-end">Outstanding</th><th class="text-end">Sisa pagu</th><th class="w-125px">Serapan</th>
                  @if ($rincian)<th class="text-end">Sisa SPD</th><th class="text-end">Tersedia</th>@endif
                  @if ($rekapSkpd)<th class="text-end">SPD sah</th><th class="text-end">Sisa SPD</th>@endif
                </tr>
              </thead>
              <tbody>
                @forelse ($baris as $r)
                  <tr>
                    <td>
                      <div class="fw-semibold text-gray-800">@if ($r['kode'])<span class="text-gray-600">{{ $r['kode'] }}</span> @endif{{ $r['nama'] }}</div>
                      @if ($r['ket'])<div class="text-muted fs-8">{{ $r['ket'] }}</div>@endif
                    </td>
                    <td class="text-end">{{ $rp($r['pagu']) }}</td>
                    <td class="text-end">{{ $rp($r['realisasi_ls']) }}</td>
                    <td class="text-end">{{ $rp($r['realisasi_spj']) }}</td>
                    <td class="text-end">{{ (float) $r['contra_pos'] ? '−'.$rp($r['contra_pos']) : '—' }}</td>
                    <td class="text-end">{{ $rp($r['outstanding']) }}</td>
                    <td class="text-end fw-semibold {{ bccomp($r['sisa'], '0', 2) < 0 ? 'text-danger' : '' }}">{{ $rp($r['sisa']) }}</td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress h-6px flex-grow-1"><div class="progress-bar bg-success" style="width: {{ min($r['serapan'], 100) }}%"></div></div>
                        <span class="fs-8">{{ $pct($r['serapan']) }}</span>
                      </div>
                    </td>
                    @if ($rincian)
                      <td class="text-end">{{ $r['sisa_spd'] === null ? '—' : $rp($r['sisa_spd']) }}</td>
                      <td class="text-end">{{ $rp($r['tersedia']) }}</td>
                    @endif
                    @if ($rekapSkpd)
                      <td class="text-end">{{ $rp($r['spd']) }}</td>
                      <td class="text-end">{{ $rp($r['sisa_spd']) }}</td>
                    @endif
                  </tr>
                @empty
                  <tr><td colspan="12" class="text-muted">Tidak ada rincian DPA belanja yang disahkan untuk pilihan ini.</td></tr>
                @endforelse
              </tbody>
              @if ($baris->isNotEmpty())
                <tfoot>
                  <tr class="fw-bold fs-6 border-top">
                    <td>Total</td><td class="text-end">{{ $rp($total['pagu']) }}</td><td class="text-end">{{ $rp($total['realisasi_ls']) }}</td>
                    <td class="text-end">{{ $rp($total['realisasi_spj']) }}</td><td class="text-end">{{ (float) $total['contra_pos'] ? '−'.$rp($total['contra_pos']) : '—' }}</td>
                    <td class="text-end">{{ $rp($total['outstanding']) }}</td>
                    <td class="text-end">{{ $rp($total['sisa']) }}</td><td>{{ $pct($total['serapan']) }}</td>
                    @if ($rincian || $rekapSkpd)<td colspan="2"></td>@endif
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
      $('#msp_unit').select2({
        allowClear: true, placeholder: 'Pilih unit', minimumInputLength: 0,
        ajax: { url: {{ Js::from(route('pengaturan.perangkat-daerah.pilihan')) }}, dataType: 'json', delay: 250,
          data: (p) => ({ q: p.term || '' }), processResults: (d) => ({ results: d.results || [] }) },
      });
    });
  </script>
@endpush
