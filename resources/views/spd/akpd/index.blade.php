{{-- Langkah 12i: Anggaran Kas Pemerintah Daerah (AKPD) belanja, pendapatan & pembiayaan. Dirender oleh App\Http\Controllers\Spd\AkpdController@index. --}}
@extends('layouts.master')

@php
  use App\Services\Spd\AkpdService;
  $rp = fn ($v) => $v === null ? '–' : number_format((float) $v, 2, ',', '.');
  $belanja = $jenis === AkpdService::BELANJA;
  $q = fn (array $x = []) => array_filter(['jenis' => $belanja ? null : $jenis, 'status' => $f['status'] ?? null, 'q' => $f['q'] ?? null] + $x);
  $selisihKelas = fn ($v) => $v === null ? '' : (bccomp((string) $v, '0', 2) === 0 ? 'text-success' : 'text-danger fw-bold');
@endphp

@section('content')
  <x-toolbar title="Anggaran Kas Pemerintah Daerah (AKPD)" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'SPD'], ['label' => 'AKPD']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      @if (! $jadwal)
        <div class="alert alert-warning" id="akpd_tanpa_jadwal">
          Belum ada jadwal <b>DPA aktif</b> pada TA {{ session('tahun_anggaran') }}. AKPD disusun dari DPA jadwal DPA aktif;
          jadikan jadwal DPA aktif di menu Penjadwalan.
        </div>
      @else
        <ul class="nav nav-pills mb-5 fs-6" id="akpd_jenis">
          @foreach (AkpdService::JENIS as $k => $l)
            <li class="nav-item"><a class="nav-link {{ $jenis === $k ? 'active' : '' }}" href="{{ route('spd.akpd.index', $k === AkpdService::BELANJA ? [] : ['jenis' => $k]) }}">AKPD {{ $l }}</a></li>
          @endforeach
        </ul>
        <div class="card mb-6">
          <div class="card-body py-5">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-4">
              <div>
                <div class="text-muted fs-7">Jadwal DPA aktif</div>
                <div class="fw-bold fs-5">{{ $jadwal->nama_jadwal }}</div>
                <div class="text-muted fs-7 mt-1">
                  @if ($belanja)
                    AKPD belanja per SKPD. Saat dibuka, RAK penetapan disalin; perbaikan dilakukan di AKPD, RAK penetapan tetap utuh.
                  @elseif ($jenis === AkpdService::PEMBIAYAAN)
                    AKPD pembiayaan per SKPD (penerimaan 6.1 & pengeluaran 6.2). Saat dibuka nilai awal dibagi rata Januari–Desember;
                    setelah divalidasi menjadi batas anggaran kas baris pembiayaan SPD.
                  @else
                    AKPD pendapatan per SKPD. RKA pendapatan tidak memiliki rencana per bulan, jadi saat dibuka nilai awal dibagi rata Januari–Desember.
                  @endif
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2" id="akpd_ringkas">
                @foreach (AkpdService::STATUS as $k => $l)
                  <a href="{{ route('spd.akpd.index', $q(['status' => $k])) }}"
                     class="badge badge-light-{{ AkpdService::WARNA[$k] }} fs-7 py-3 px-4 {{ ($f['status'] ?? '') === $k ? 'border border-dashed border-'.AkpdService::WARNA[$k] : '' }}"
                     data-status="{{ $k }}">{{ $l }}: {{ $ringkas[$k] }}</a>
                @endforeach
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header border-0 pt-6">
            <form method="get" action="{{ route('spd.akpd.index') }}" class="d-flex flex-wrap gap-3 align-items-center" id="akpd_filter">
              <select name="status" class="form-select form-select-sm w-175px">
                <option value="">Semua status</option>
                @foreach (AkpdService::STATUS as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach
              </select>
              <input type="text" name="q" class="form-control form-control-sm w-250px" value="{{ $f['q'] ?? '' }}" placeholder="Cari kode / nama SKPD">
              <input type="hidden" name="tampil" value="{{ $perBulan ? 'bulan' : '' }}">
              @unless ($belanja)<input type="hidden" name="jenis" value="{{ $jenis }}">@endunless
              <button class="btn btn-sm btn-light-primary">Terapkan</button>
              @if (! empty($f['status']) || ! empty($f['q']))<a href="{{ route('spd.akpd.index', $belanja ? [] : ['jenis' => $jenis]) }}" class="btn btn-sm btn-light">Reset</a>@endif
            </form>
          </div>
          <div class="card-body pt-0">
            <ul class="nav nav-tabs nav-line-tabs mb-5 fs-6" id="akpd_tampil">
              <li class="nav-item"><a class="nav-link {{ $perBulan ? '' : 'active' }}" href="{{ route('spd.akpd.index', $q()) }}">Ringkasan</a></li>
              <li class="nav-item"><a class="nav-link {{ $perBulan ? 'active' : '' }}" href="{{ route('spd.akpd.index', $q(['tampil' => 'bulan'])) }}">Rekap per bulan</a></li>
            </ul>
            @if ($perBulan)
              <div class="table-responsive">
                <table class="table table-row-bordered align-middle fs-7 gy-3" id="akpd_rekap_bulan">
                  <thead>
                    <tr class="fw-bold text-muted text-uppercase fs-8">
                      <th class="min-w-250px">SKPD</th>
                      <th>Sumber</th>
                      @foreach (AkpdService::BULAN as $s)<th class="text-end min-w-100px">{{ $s }}</th>@endforeach
                      <th class="text-end min-w-125px">Jumlah</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($perBulan['baris'] as $b)
                      <tr data-unit="{{ $b['id_unit'] }}">
                        <td><span class="text-muted">{{ $b['kode_unit'] }}</span><br>{{ $b['nama_unit'] }}</td>
                        <td><span class="badge badge-light-{{ $b['sumber'] === 'AKPD' ? AkpdService::WARNA[$b['status']] : 'secondary' }}"
                                  title="{{ AkpdService::STATUS[$b['status']] }}">{{ $b['sumber'] }}</span></td>
                        @foreach ($b['bulan'] as $v)<td class="text-end">{{ $rp($v) }}</td>@endforeach
                        <td class="text-end fw-semibold">{{ $rp($b['jumlah']) }}</td>
                      </tr>
                    @empty
                      <tr><td colspan="15" class="text-center text-muted py-10">Tidak ada SKPD.</td></tr>
                    @endforelse
                  </tbody>
                  @if ($perBulan['baris']->isNotEmpty())
                    <tfoot>
                      <tr class="fw-bold border-top border-gray-300">
                        <td colspan="2">Jumlah ({{ $perBulan['baris']->count() }} SKPD)</td>
                        @foreach ($perBulan['total'] as $v)<td class="text-end">{{ $rp($v) }}</td>@endforeach
                        <td class="text-end">{{ $rp(array_reduce($perBulan['total'], fn ($a, $v) => bcadd($a, $v, 2), '0')) }}</td>
                      </tr>
                    </tfoot>
                  @endif
                </table>
              </div>
              <div class="text-muted fs-8">@if ($belanja)Sumber AKPD = AKPD SKPD yang sudah dibuka (warna menurut status); RAK = AKPD belum dibuka, ditampilkan RAK penetapan. SPD memakai AKPD hanya bila sudah divalidasi.@else Sumber AKPD = AKPD SKPD yang sudah dibuka (warna menurut status); – = AKPD {{ $jenis }} belum dibuka.@endif</div>
            @else
            <div class="table-responsive">
              <table class="table table-row-bordered align-middle fs-7 gy-3" id="akpd_tabel">
                <thead>
                  <tr class="fw-bold text-muted text-uppercase fs-8">
                    <th class="w-40px">No</th>
                    <th class="min-w-250px">SKPD</th>
                    <th class="text-end">Anggaran DPA</th>
                    @if ($belanja)
                      <th class="text-end">RAK Penetapan</th>
                      <th class="text-end">Selisih RAK</th>
                    @endif
                    <th class="text-end">AKPD</th>
                    <th class="text-end">Selisih AKPD</th>
                    <th>Status</th>
                    <th class="text-end w-125px">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($baris as $i => $b)
                    <tr data-unit="{{ $b['id_unit'] }}">
                      <td>{{ $i + 1 }}</td>
                      <td><span class="text-muted">{{ $b['kode_unit'] }}</span><br>{{ $b['nama_unit'] }}
                        <div class="text-muted fs-8">{{ $b['jumlah_rincian'] }} rincian DPA</div></td>
                      <td class="text-end">{{ $rp($b['anggaran']) }}</td>
                      @if ($belanja)
                        <td class="text-end">{{ $rp($b['rak']) }}</td>
                        <td class="text-end {{ $selisihKelas($b['selisih_rak']) }}">{{ $rp($b['selisih_rak']) }}</td>
                      @endif
                      <td class="text-end">{{ $rp($b['akpd']) }}</td>
                      <td class="text-end {{ $selisihKelas($b['selisih_akpd']) }}">{{ $rp($b['selisih_akpd']) }}</td>
                      <td><span class="badge badge-light-{{ AkpdService::WARNA[$b['status']] }}">{{ AkpdService::STATUS[$b['status']] }}</span></td>
                      <td class="text-end">
                        @if ($b['id_akpd'])
                          <a href="{{ route('spd.akpd.rincian', $b['id_akpd']) }}" class="btn btn-sm btn-light-primary">Rincian</a>
                        @endif
                        @if ($b['status'] === 'belum' && $bolehBuka)
                          <button type="button" class="btn btn-sm btn-light-primary akpd-buka" data-url="{{ route('spd.akpd.buka', ['unit' => $b['id_unit']] + ($belanja ? [] : ['jenis' => $jenis])) }}"
                                  data-nama="{{ $b['nama_unit'] }}">Buka</button>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="{{ $belanja ? 9 : 7 }}" class="text-center text-muted py-10" id="akpd_kosong">Tidak ada SKPD dengan DPA {{ $jenis }} sah pada jadwal DPA aktif{{ ! empty($f['status']) || ! empty($f['q']) ? ' yang cocok dengan filter' : '' }}.</td></tr>
                  @endforelse
                </tbody>
                @if ($baris->isNotEmpty())
                  <tfoot>
                    <tr class="fw-bold border-top border-gray-300">
                      <td colspan="2">Jumlah ({{ $baris->count() }} SKPD)</td>
                      <td class="text-end">{{ $rp($total['anggaran']) }}</td>
                      @if ($belanja)
                        <td class="text-end">{{ $rp($total['rak']) }}</td>
                        <td class="text-end">{{ $rp(bcsub($total['anggaran'], $total['rak'], 2)) }}</td>
                      @endif
                      <td class="text-end">{{ $rp($total['akpd']) }}</td>
                      <td colspan="3"></td>
                    </tr>
                  </tfoot>
                @endif
              </table>
            </div>
            @endif
          </div>
        </div>
      @endif

    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 8000 };

      $('.akpd-buka').on('click', async function () {
        const d = this.dataset;
        const r = await Swal.fire({
          title: 'Buka AKPD?', icon: 'question',
          text: {{ Js::from($belanja) }} ? `AKPD ${d.nama} akan dibuka dan RAK penetapan disalin sebagai nilai awal.`
            : `AKPD {{ $jenis }} ${d.nama} akan dibuka; nilai awal dibagi rata Januari–Desember.`,
          showCancelButton: true, confirmButtonText: 'Ya, buka', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;
        $('.akpd-buka').prop('disabled', true);
        try {
          const res = await fetch(d.url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 1200);
        } catch (e) { toastr.error(e.message, 'GAGAL'); $('.akpd-buka').prop('disabled', false); }
      });
    })();
  </script>
@endpush
