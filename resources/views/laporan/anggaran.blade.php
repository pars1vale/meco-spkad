{{-- Langkah 13d1 Laporan Anggaran — Rekap APBD. Dirender oleh App\Http\Controllers\Laporan\LaporanAnggaranController. --}}
@extends('layouts.master')

@php
  use App\Services\Laporan\LaporanAnggaranService as L;
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $neg = fn ($v) => (float) $v < 0 ? 'text-danger' : '';
  $kolom = $rekap['kolom'] ?? [];
  $tebal = $per === 'akun' ? [1 => 'fw-bolder text-gray-900', 2 => 'fw-bold text-gray-800', 3 => 'text-gray-700'] : [1 => 'fw-bold text-gray-900', 2 => 'text-gray-700'];
@endphp

@section('content')
  <x-toolbar title="Laporan Anggaran" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Monitoring & Laporan'], ['label' => 'Laporan Anggaran']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body py-5">
          <form method="get" action="{{ route('laporan.anggaran.index') }}" class="row g-3 align-items-end" id="la_filter">
            <div class="col-md-3">
              <label class="form-label fs-7">Jadwal</label>
              <select name="jadwal" class="form-select form-select-sm">
                @foreach ($daftarJadwal as $j)
                  <option value="{{ $j->id }}" @selected($jadwal?->id === $j->id)>{{ $j->nama_jadwal }}{{ $j->is_dpa_aktif ? ' (DPA aktif)' : '' }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label fs-7">Rekap per</label>
              <select name="per" class="form-select form-select-sm" id="la_per">
                @foreach (L::PER as $k => $l)<option value="{{ $k }}" @selected($per === $k)>{{ $l }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-2 {{ $per === 'label' ? '' : 'd-none' }}" id="la_label_wrap">
              <label class="form-label fs-7">Jenis label</label>
              <select name="label" class="form-select form-select-sm">
                @foreach (L::LABEL as $k => $l)<option value="{{ $k }}" @selected($label === $k)>{{ $l }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label fs-7">Unit (beserta sub unit)</label>
              <select name="unit" class="form-select form-select-sm" id="la_unit" data-placeholder="Semua unit dalam cakupan">
                @if ($unitPilih)<option value="{{ $unitPilih->id }}" selected>{{ $unitLabel }}</option>@endif
              </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
              <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="ki-outline ki-filter fs-4"></i> Tampilkan</button>
              @if ($jadwal)
                <a href="{{ route('laporan.anggaran.index', array_filter(['jadwal' => $jadwal->id, 'per' => $per, 'label' => $per === 'label' ? $label : null, 'unit' => $unitPilih?->id, 'format' => 'csv'])) }}"
                   class="btn btn-sm btn-light-success" id="la_unduh" title="Unduh CSV (Excel)"><i class="ki-outline ki-file-down fs-4"></i></a>
              @endif
            </div>
          </form>
          <div class="text-muted fs-7 mt-3">
            Belanja = pagu sub kegiatan (Σ rincian aktif bila sudah dirinci, selainnya pagu indikatif) · Pendapatan & pembiayaan dari RKA pendapatan/pembiayaan ·
            Unduhan berformat CSV (pemisah titik koma) yang langsung terbuka di Excel.
          </div>
        </div>
      </div>

      @if (! $jadwal)
        <div class="notice bg-light-warning rounded border-warning border border-dashed p-5 mb-6" id="la_kosong">Belum ada jadwal pada TA ini.</div>
      @else
        <div class="row g-4 mb-6" id="la_ringkas">
          @foreach ([['pendapatan', 'Pendapatan', 'success'], ['belanja', 'Belanja', 'danger'], ['surplus', 'Surplus / (Defisit)', 'primary'],
            ['netto', 'Pembiayaan Netto', 'info'], ['silpa', 'SiLPA', 'dark']] as [$k, $l, $w])
            <div class="col">
              <div class="card h-100" data-ringkas="{{ $k }}"><div class="card-body py-4">
                <div class="text-muted fs-7">{{ $l }}</div>
                <div class="fs-4 fw-bold text-{{ $w }} {{ $neg($ringkasan[$k]) }}">{{ $rp($ringkasan[$k]) }}</div>
                @if ($k === 'netto')<div class="text-muted fs-8">terima {{ $rp($ringkasan['penerimaan']) }} · keluar {{ $rp($ringkasan['pengeluaran']) }}</div>@endif
              </div></div>
            </div>
          @endforeach
        </div>

        <div class="card mb-6">
          <div class="card-header min-h-50px">
            <h3 class="card-title fs-5 fw-bold">Rekap per {{ L::PER[$per] }}{{ $per === 'label' ? ' – '.L::LABEL[$label] : '' }}
              <span class="badge badge-light ms-2">{{ $jadwal->nama_jadwal }}</span></h3>
          </div>
          <div class="card-body pt-2 table-responsive">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="la_tabel">
              <thead>
                <tr class="text-gray-500 fw-bold text-uppercase">
                  <th class="w-150px">Kode</th><th class="min-w-300px">Uraian</th>
                  @if ($per !== 'akun')<th class="text-end w-100px">Sub Keg.</th>@endif
                  @foreach ($kolom as $l)<th class="text-end min-w-150px">{{ $l }}</th>@endforeach
                </tr>
              </thead>
              <tbody>
                @forelse ($rekap['baris'] as $b)
                  <tr class="{{ $tebal[$b['level']] ?? '' }}" data-level="{{ $b['level'] }}" data-kode="{{ $b['kode'] }}">
                    <td class="text-nowrap" style="padding-left: {{ ($b['level'] - 1) * 1.25 }}rem">{{ $b['kode'] }}</td>
                    <td style="padding-left: {{ ($b['level'] - 1) * 1.25 }}rem">{{ $b['nama'] }}</td>
                    @if ($per !== 'akun')<td class="text-end">{{ $b['sub_kegiatan'] ?? '' }}</td>@endif
                    @foreach ($kolom as $k => $l)<td class="text-end text-nowrap">{{ $rp($b['nilai'][$k] ?? 0) }}</td>@endforeach
                  </tr>
                @empty
                  <tr><td colspan="{{ 3 + count($kolom) }}" class="text-center text-muted py-6">Tidak ada data.</td></tr>
                @endforelse
              </tbody>
              @if ($rekap['total'])
                <tfoot>
                  <tr class="fw-bolder text-gray-900 border-top border-gray-300" id="la_total">
                    <td colspan="{{ $per === 'akun' ? 2 : 3 }}">JUMLAH</td>
                    @foreach ($kolom as $k => $l)<td class="text-end text-nowrap">{{ $rp($rekap['total'][$k]) }}</td>@endforeach
                  </tr>
                </tfoot>
              @endif
              @if (! empty($rekap['ringkas_label']))
                <tfoot id="la_ringkas_label">
                  @foreach ($rekap['ringkas_label'] as $k => $b)
                    <tr class="fw-bold text-gray-800 {{ $loop->first ? 'border-top border-gray-300' : '' }}" data-ringkas-label="{{ $k }}">
                      <td colspan="2">{{ $b['nama'] }}</td><td class="text-end">{{ $b['sub_kegiatan'] }}</td><td class="text-end text-nowrap">{{ $rp($b['nilai']['belanja']) }}</td>
                    </tr>
                  @endforeach
                </tfoot>
              @endif
            </table>
            @if ($rekap['catatan'])<div class="text-muted fs-8 mt-3">{{ $rekap['catatan'] }}</div>@endif
          </div>
        </div>
      @endif
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    $(function () {
      $('#la_unit').select2({
        allowClear: true, placeholder: 'Semua unit dalam cakupan', minimumInputLength: 0,
        ajax: { url: {{ Js::from(route('pengaturan.perangkat-daerah.pilihan')) }}, dataType: 'json', delay: 250,
          data: (p) => ({ q: p.term || '' }), processResults: (d) => ({ results: d.results || [] }) },
      });
      $('#la_per').on('change', function () { $('#la_label_wrap').toggleClass('d-none', this.value !== 'label'); });
    });
  </script>
@endpush
