{{-- F00 Dashboard Penatausahaan. Dirender oleh App\Http\Controllers\Penatausahaan\DashboardPenatausahaanController. --}}
@extends('layouts.master')

@php($rp = fn ($v) => number_format((float) $v, 2, ',', '.'))

@section('content')
  <x-toolbar title="Dashboard Penatausahaan" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Dashboard Penatausahaan']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-4 mb-6 fs-6 text-gray-700" id="dp_info">
        <div><span class="text-muted">Tahun Anggaran:</span> <strong>{{ $tahun }}</strong></div>
        <div><span class="text-muted">Jadwal DPA aktif:</span>
          @if ($jadwal) <strong>{{ $jadwal->nama_jadwal }}</strong> @else <strong class="text-danger">belum ada</strong> @endif
        </div>
        <div class="text-muted fs-7 align-self-center">Angka dibatasi unit dalam cakupan akses Anda.</div>
      </div>

      <div class="row g-5 mb-6">
        @foreach ($kartu as $k)
          <div class="{{ count($kartu) > 4 ? 'col-xxl col-xl-4' : 'col-xl-3' }} col-md-6">
            <div class="card h-100" data-kartu="{{ $k['kunci'] }}">
              <div class="card-body d-flex align-items-center py-5 px-6">
                <div class="symbol symbol-50px me-4">
                  <span class="symbol-label bg-light-{{ $k['warna'] }}"><i class="ki-outline {{ $k['ikon'] }} fs-2x text-{{ $k['warna'] }}"></i></span>
                </div>
                <div class="d-flex flex-column">
                  <span class="text-gray-500 fw-semibold fs-7">{{ $k['judul'] }}</span>
                  <span class="text-gray-900 fw-bolder fs-2" data-jumlah>{{ $k['jumlah'] }}</span>
                  <span class="text-gray-700 fw-semibold fs-7">Rp {{ $rp($k['nilai']) }}</span>
                  <span class="text-gray-500 fs-8">{{ $k['ket'] }}</span>
                </div>
              </div>
            </div>
          </div>
        @endforeach
      </div>

      <div class="row g-5">
        <div class="col-xl-5">
          <div class="card h-100" id="dp_tugas">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Tugas saya</h3></div>
            <div class="card-body pt-2">
              @forelse ($tugas as $t)
                <a href="{{ $t['url'] }}" class="d-flex align-items-center justify-content-between border-bottom border-gray-200 py-3 text-hover-primary">
                  <div>
                    <div class="fw-semibold text-gray-800">{{ $t['judul'] }}</div>
                    @if ($t['nilai'] !== null)<div class="text-muted fs-7">Rp {{ $rp($t['nilai']) }}</div>@endif
                  </div>
                  <span class="badge badge-light-primary fs-6">{{ $t['jumlah'] }}</span>
                </a>
              @empty
                <div class="text-muted py-3">Tidak ada dokumen yang menunggu tindakan Anda.</div>
              @endforelse
            </div>
          </div>
        </div>
        <div class="col-xl-7">
          <div class="card h-100">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">SP2D terbit per bulan (netto)</h3></div>
            <div class="card-body pt-2"><div id="dp_grafik" style="height: 320px"></div></div>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const g = {{ Js::from($grafik) }};
      const el = document.getElementById('dp_grafik');
      if (!el || typeof ApexCharts === 'undefined') return;
      const rp = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
      new ApexCharts(el, {
        chart: { type: 'bar', height: 320, stacked: true, toolbar: { show: false }, fontFamily: 'inherit' },
        series: [{ name: 'LS', data: g.ls }, { name: 'UP/GU/TU', data: g.kas }],
        xaxis: { categories: g.bulan },
        yaxis: { labels: { formatter: (v) => Number(v).toLocaleString('id-ID', { notation: 'compact' }) } },
        dataLabels: { enabled: false },
        tooltip: { y: { formatter: rp } },
        colors: typeof KTUtil !== 'undefined' ? [KTUtil.getCssVariableValue('--bs-primary'), KTUtil.getCssVariableValue('--bs-success')] : ['#1b84ff', '#17c653'],
        plotOptions: { bar: { columnWidth: '50%', borderRadius: 3 } },
        legend: { position: 'top' },
      }).render();
    })();
  </script>
@endpush
