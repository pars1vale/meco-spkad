{{-- Dashboard Anggaran (langkah 13b). Dirender oleh App\Http\Controllers\HomeController; data dari DashboardAnggaranService. --}}
@extends('layouts.master')

@php
  $jenisDok = ['sub_keg_bl' => 'Sub Kegiatan (Renja/RKA)', 'rka_pendapatan' => 'RKA Pendapatan', 'rka_pembiayaan' => 'RKA Pembiayaan'];
  $warnaStatus = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'ditolak' => 'warning', 'divalidasi' => 'success',
    'ditetapkan' => 'success', 'dikunci' => 'dark'];
  $kartu = function (string $judul, $nilai, string $warna, string $ikon, ?string $ket = null) {
    return compact('judul', 'nilai', 'warna', 'ikon', 'ket');
  };
@endphp

@section('content')
  <div class="d-flex flex-column flex-column-fluid">
    <div id="kt_app_toolbar" class="app-toolbar py-3 py-lg-6">
      <div id="kt_app_toolbar_container" class="app-container container-fluid d-flex align-items-stretch">
        <div class="app-toolbar-wrapper d-flex flex-stack flex-wrap gap-4 w-100">
          <div class="page-title d-flex flex-column justify-content-center gap-1 me-3">
            <h1><span id="kt_typedjs_banner" class="fs-1 fw-bold"></span></h1>
          </div>
          <div class="d-flex align-items-center gap-2 gap-lg-3">
            <span class="badge badge-light-primary fs-7 fw-bold px-4 py-2">
              <i class="ki-outline ki-calendar fs-6 me-1"></i> Tahun Anggaran: {{ $tahun }}
            </span>
            @if ($daftarJadwal->count() > 1)
              <form method="get" action="{{ route('home') }}">
                <select name="jadwal" class="form-select form-select-sm w-250px" id="da_jadwal" onchange="this.form.submit()">
                  @foreach ($daftarJadwal as $j)
                    <option value="{{ $j->id }}" @selected($jadwal?->id === $j->id)>{{ $j->nama_jadwal }}{{ $j->is_dpa_aktif ? ' (DPA aktif)' : '' }}</option>
                  @endforeach
                </select>
              </form>
            @endif
          </div>
        </div>
      </div>
    </div>

    <div id="kt_app_content" class="app-content flex-column-fluid">
      <div id="kt_app_content_container" class="app-container container-fluid">

        @if (! $jadwal)
          <div class="notice bg-light-warning rounded border-warning border border-dashed p-5 mb-6 fs-6" id="da_kosong">
            Belum ada jadwal pada TA {{ $tahun }}. Buat jadwal di menu Penjadwalan → Jadwal.
          </div>
        @else
          <div class="row gx-5 gx-xl-10 mb-5">
            @foreach ([
              $kartu('Jadwal acuan', $jadwal->nama_jadwal, 'primary', 'ki-calendar-tick',
                ($jadwal->is_dpa_aktif ? 'DPA aktif · ' : '').'status '.$jadwal->status.($terakhir ? ' · diubah '.\Illuminate\Support\Carbon::parse($terakhir)->translatedFormat('d M Y H:i') : '')),
              $kartu('Anggaran SPM', rupiah($tematik['spm']), 'info', 'ki-chart-line-down', 'sub kegiatan berlabel Standar Pelayanan Minimal'),
              $kartu('Anggaran Kemiskinan Ekstrem', rupiah($tematik['kemiskinan']), 'danger', 'ki-shield-tick', 'sub kegiatan berlabel kemiskinan ekstrem'),
            ] as $k)
              <div class="col-xl-4 col-md-6 mb-5">@include('dashboard._kartu', $k)</div>
            @endforeach
          </div>

          <div class="row gx-5 gx-xl-10 mb-5" id="da_apbd">
            @foreach ([
              $kartu('Total Pendapatan', rupiah($apbd['pendapatan']), 'success', 'ki-entrance-left'),
              $kartu('Total Belanja', rupiah($apbd['belanja']), 'warning', 'ki-exit-right', (bccomp($apbd['surplus'], '0', 2) < 0 ? 'Defisit ' : 'Surplus ').rupiah(ltrim($apbd['surplus'], '-'))),
              $kartu('Pembiayaan Netto', rupiah($apbd['netto']), bccomp($apbd['netto'], '0', 2) < 0 ? 'danger' : 'primary', 'ki-arrows-loop',
                'penerimaan '.rupiah($apbd['penerimaan']).' · pengeluaran '.rupiah($apbd['pengeluaran']).' · SiLPA '.rupiah($apbd['silpa'])),
            ] as $k)
              <div class="col-xl-4 col-md-6 mb-5">@include('dashboard._kartu', $k)</div>
            @endforeach
          </div>
        @endif

        <div class="row gx-5 gx-xl-10 mb-5">
          @foreach (['SKPD' => $unit['skpd'], 'Sub Unit SKPD' => $unit['sub_unit']] as $l => $n)
            <div class="col-xl-3 col-md-6 mb-5">
              <div class="card h-100">
                <div class="card-body d-flex flex-column justify-content-center">
                  <span class="text-gray-900 fw-bolder lh-1" style="font-size: 3.5rem;">{{ $n }}</span>
                  <span class="text-gray-500 fw-semibold fs-6 mt-2">Total {{ $l }}</span>
                </div>
              </div>
            </div>
          @endforeach
          @foreach (['Data Referensi' => $referensi, 'Jenis Rekening' => $jenisRekening] as $judul => $isi)
            <div class="col-xl-3 col-md-6 mb-5">
              <div class="card h-100">
                <div class="card-header min-h-50px"><h3 class="card-title text-gray-800 fs-6">{{ $judul }}</h3></div>
                <div class="card-body pt-2">
                  @foreach ($isi as $l => $n)
                    <div class="d-flex flex-stack py-2 {{ $loop->last ? '' : 'border-bottom border-gray-200' }}">
                      <span class="text-gray-700 fw-semibold fs-6">{{ $l }}</span>
                      <span class="text-gray-900 fw-bolder fs-6">{{ number_format($n, 0, ',', '.') }} <span class="text-gray-500 fw-bold">Item</span></span>
                    </div>
                  @endforeach
                </div>
              </div>
            </div>
          @endforeach
        </div>

        @if ($jadwal)
          <div class="row gx-5 gx-xl-10 mb-5">
            @foreach ([
              $kartu('Total Belanja Hibah', rupiah($khusus['hibah']), 'primary', 'ki-gift', 'akun 5.1.05'),
              $kartu('Total Belanja Bantuan Sosial', rupiah($khusus['bansos']), 'success', 'ki-people', 'akun 5.1.06'),
              $kartu('Total Belanja Bantuan Keuangan', rupiah($khusus['bankeu']), 'warning', 'ki-bank', 'akun 5.4.02'),
            ] as $k)
              <div class="col-xl-4 col-md-6 mb-5">@include('dashboard._kartu', $k)</div>
            @endforeach
          </div>

          <div class="row gx-5 gx-xl-10 mb-5">
            <div class="col-xl-5 mb-5">
              <div class="card h-100" id="da_progres">
                <div class="card-header min-h-50px">
                  <h3 class="card-title fs-5 fw-bold">Progres status dokumen</h3>
                  <div class="card-toolbar"><span class="badge badge-light-info fs-7" id="da_menunggu">{{ $progres['menunggu'] }} menunggu verifikasi TAPD</span></div>
                </div>
                <div class="card-body pt-2">
                  @foreach ($jenisDok as $jenis => $label)
                    @php($s = $progres['per_jenis'][$jenis] ?? [])
                    @php($total = array_sum($s))
                    <div class="mb-5">
                      <div class="d-flex flex-stack mb-2"><span class="fw-semibold text-gray-800">{{ $label }}</span><span class="text-muted fs-7">{{ $total }} dokumen</span></div>
                      @if ($total)
                        <div class="progress h-10px">
                          @foreach ($statusLabel as $st => $stLabel)
                            @if (! empty($s[$st]))
                              <div class="progress-bar bg-{{ $warnaStatus[$st] }}" style="width: {{ $s[$st] / $total * 100 }}%" title="{{ $stLabel }}: {{ $s[$st] }}"></div>
                            @endif
                          @endforeach
                        </div>
                        <div class="d-flex flex-wrap gap-3 mt-2 fs-8 text-gray-600">
                          @foreach ($statusLabel as $st => $stLabel)
                            @if (! empty($s[$st]))<span><span class="bullet bg-{{ $warnaStatus[$st] }} me-1"></span>{{ $stLabel }} {{ $s[$st] }}</span>@endif
                          @endforeach
                        </div>
                      @else
                        <div class="text-muted fs-7">Belum ada dokumen.</div>
                      @endif
                    </div>
                  @endforeach
                </div>
              </div>
            </div>
            <div class="col-xl-7 mb-5">
              <div class="card h-100" id="da_skpd">
                <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Pagu indikatif vs rincian per SKPD</h3></div>
                <div class="card-body pt-2">
                  <div class="table-responsive mh-450px overflow-auto">
                    <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0">
                      <thead class="position-sticky top-0 bg-body">
                        <tr class="text-gray-500 fw-bold text-uppercase"><th>SKPD</th><th class="text-end">Pagu indikatif</th><th class="text-end">Rincian</th>
                          <th class="text-end">Sisa</th><th class="w-125px">Terinci</th></tr>
                      </thead>
                      <tbody>
                        @forelse ($perSkpd as $r)
                          <tr>
                            <td><div class="fw-semibold text-gray-800">{{ $r['nama_unit'] }}</div><div class="text-muted fs-8">{{ $r['kode_unit'] }} · {{ $r['sub_kegiatan'] }} sub kegiatan</div></td>
                            <td class="text-end">{{ rupiah($r['pagu_indikatif']) }}</td>
                            <td class="text-end">{{ rupiah($r['rincian']) }}</td>
                            <td class="text-end {{ bccomp($r['selisih'], '0', 2) < 0 ? 'text-danger' : '' }}">{{ rupiah($r['selisih']) }}</td>
                            <td>
                              <div class="d-flex align-items-center gap-2">
                                <div class="progress h-6px flex-grow-1"><div class="progress-bar bg-{{ $r['persen'] > 100 ? 'danger' : 'primary' }}" style="width: {{ min($r['persen'], 100) }}%"></div></div>
                                <span class="fs-8 text-gray-700">{{ number_format($r['persen'], 1, ',', '.') }}%</span>
                              </div>
                            </td>
                          </tr>
                        @empty
                          <tr><td colspan="5" class="text-muted">Belum ada sub kegiatan pada jadwal ini.</td></tr>
                        @endforelse
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
        @endif
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      if (typeof Typed === 'undefined' || !document.getElementById('kt_typedjs_banner')) return;
      new Typed('#kt_typedjs_banner', {
        strings: ['Dashboard Analisis Anggaran.', 'Monitoring Pendapatan Daerah.', 'Transparansi Belanja Publik.', 'Data Kemiskinan Ekstrem.',
          'Data Anggaran SPM.', 'Jumlah Pendapatan.', 'Jumlah Belanja.', 'Jumlah Pembiayaan.'],
        typeSpeed: 45, backSpeed: 15, loop: true,
      });
    });
  </script>
@endpush
