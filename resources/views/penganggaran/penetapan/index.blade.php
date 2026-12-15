{{-- Penetapan Anggaran per jadwal. Dirender oleh App\Http\Controllers\Penganggaran\PenetapanController::index(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp

@section('content')
  <x-toolbar title="Penetapan Anggaran"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penganggaran'], ['label' => 'Penetapan Anggaran']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <form method="GET" class="d-flex flex-wrap align-items-center gap-3">
            <label class="fw-semibold text-gray-700" for="pn_jadwal">Jadwal</label>
            <select name="jadwal" id="pn_jadwal" class="form-select form-select-solid w-auto min-w-300px" onchange="this.form.submit()">
              @forelse ($daftar as $d)
                <option value="{{ $d->id }}" @selected($j && $d->id === $j->id)>{{ $d->nama_jadwal }} ({{ \App\Services\Penjadwalan\JadwalService::STATUS[$d->status] }})</option>
              @empty
                <option value="">Belum ada jadwal pada TA ini</option>
              @endforelse
            </select>
          </form>

          @if ($j)
            @php
              $bisaTetapkan = $j->status === 'ditutup' && ! $periksa['masalah'] && $jumlah['divalidasi'] > 0;
              $bisaKunci = $j->status === 'ditutup' && $jumlah['semua'] > 0 && $jumlah['ditetapkan'] + $jumlah['dikunci'] === $jumlah['semua'] && $jumlah['ditetapkan'] > 0 && $dokPenetapan->isNotEmpty();
            @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-4 mt-6">
              <div>
                <h3 class="fw-bold text-gray-900 mb-1">{{ $j->nama_jadwal }}</h3>
                <div class="fs-7 text-muted">Tahap {{ $j->tahap?->nama_tahap }} · status jadwal <span class="fw-bold text-gray-800" id="pn_status_jadwal">{{ $statusJadwal }}</span>
                  · {{ $jumlah['semua'] }} dokumen ({{ $jumlah['divalidasi'] }} divalidasi, {{ $jumlah['ditetapkan'] }} ditetapkan, {{ $jumlah['dikunci'] }} dikunci)</div>
              </div>
              @if ($j->status === 'dikunci')
                <span class="badge badge-light-dark fs-6" id="pn_terkunci"><i class="ki-outline ki-lock fs-5 me-1"></i> Anggaran terkunci</span>
              @else
              <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary btn-sm pn-aksi" id="pn_tetapkan" @disabled(! $bisaTetapkan)
                  data-url="{{ route('penganggaran.penetapan.tetapkan', $j->id) }}" data-judul="Tetapkan anggaran?"
                  data-teks="{{ $jumlah['divalidasi'] }} dokumen divalidasi akan ditetapkan. Setelah ditetapkan, rincian dan RAK tidak dapat diubah.">
                  <i class="ki-outline ki-check-square fs-4"></i> Tetapkan anggaran</button>
                <button type="button" class="btn btn-dark btn-sm pn-aksi" id="pn_kunci" @disabled(! $bisaKunci)
                  data-url="{{ route('penganggaran.penetapan.kunci', $j->id) }}" data-judul="Kunci anggaran?"
                  data-teks="Semua dokumen dan jadwal &quot;{{ $j->nama_jadwal }}&quot; akan dikunci permanen.">
                  <i class="ki-outline ki-lock fs-4"></i> Kunci anggaran</button>
              </div>
              @endif
            </div>

            {{-- langkah --}}
            <div class="row g-3 mt-4 fs-7">
              @foreach ([
                ['Jadwal ditutup', $j->status === 'ditutup' || $j->status === 'dikunci', 'Tutup jadwal di menu Penjadwalan → Jadwal.'],
                ['Pemeriksaan tanpa masalah', ! $periksa['masalah'], count($periksa['masalah']).' dokumen bermasalah.'],
                ['Dokumen ditetapkan', $jumlah['semua'] > 0 && $jumlah['ditetapkan'] + $jumlah['dikunci'] === $jumlah['semua'], ($jumlah['semua'] - $jumlah['ditetapkan'] - $jumlah['dikunci']).' dokumen belum ditetapkan.'],
                ['Dokumen penetapan dicatat', $dokPenetapan->isNotEmpty(), 'Catat Perda/Perkada di menu Penjadwalan → Dokumen Penetapan.'],
                ['Anggaran dikunci', $j->status === 'dikunci', 'Kunci setelah semua langkah di atas selesai.'],
              ] as $i => [$namaLangkah, $ok, $ket])
                <div class="col-md-6 col-xl">
                  <div class="border border-dashed rounded p-3 h-100 {{ $ok ? 'border-success bg-light-success' : '' }}" data-langkah="{{ $i + 1 }}" data-selesai="{{ $ok ? 1 : 0 }}">
                    <div class="fw-bold {{ $ok ? 'text-success' : 'text-gray-800' }}">
                      <i class="ki-outline {{ $ok ? 'ki-check-circle text-success' : 'ki-time text-gray-500' }} fs-4 me-1"></i>{{ $i + 1 }}. {{ $namaLangkah }}</div>
                    @unless ($ok)<div class="text-muted mt-1">{{ $ket }}</div>@endunless
                  </div>
                </div>
              @endforeach
            </div>
          @endif
        </div>
      </div>

      @if ($j)
        <div class="row g-6">
          <div class="col-xl-5">
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Ringkasan APBD</h3></div>
              <div class="card-body pt-2">
                @php $t = $ringkasan['total']; @endphp
                <table class="table table-row-dashed fs-6 gy-2 mb-0" id="pn_ringkasan">
                  <tr><td>Pendapatan</td><td class="text-end">{{ $rp($t['pendapatan']) }}</td></tr>
                  <tr><td>Belanja</td><td class="text-end">{{ $rp($t['belanja']) }}</td></tr>
                  <tr class="fw-bold"><td>Surplus / (Defisit)</td><td class="text-end">{{ $rp($t['surplus']) }}</td></tr>
                  <tr><td>Penerimaan pembiayaan</td><td class="text-end">{{ $rp($t['penerimaan']) }}</td></tr>
                  <tr><td>Pengeluaran pembiayaan</td><td class="text-end">{{ $rp($t['pengeluaran']) }}</td></tr>
                  <tr class="fw-bold"><td>Pembiayaan netto</td><td class="text-end">{{ $rp($t['netto']) }}</td></tr>
                  <tr class="fw-bolder fs-5"><td>SiLPA tahun berjalan</td><td class="text-end">{{ $rp($t['silpa']) }}</td></tr>
                </table>
                @if (bccomp($t['silpa'], '0', 2) !== 0)
                  <div class="text-muted fs-7 mt-3">Catatan: SiLPA tahun berjalan biasanya direncanakan nol (anggaran berimbang).</div>
                @endif
              </div>
            </div>

            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Status Dokumen</h3></div>
              <div class="card-body pt-2">
                <table class="table table-row-dashed fs-7 gy-2 mb-0">
                  <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Status</th>@foreach ($jenis as $jl)<th class="text-end">{{ $jl }}</th>@endforeach</tr></thead>
                  <tbody>
                    @foreach ($status as $kode => $sl)
                      <tr><td>{{ $sl }}</td>@foreach (array_keys($jenis) as $jk)<td class="text-end">{{ $ringkasan['status'][$jk][$kode] ?? 0 }}</td>@endforeach</tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </div>

            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Dokumen Penetapan</h3></div>
              <div class="card-body pt-2 fs-6">
                @forelse ($dokPenetapan as $d)
                  <div class="py-2 border-bottom border-bottom-dashed">{{ $jenisDokPenetapan[$d->jenis] ?? $d->jenis }} No. {{ $d->nomor }}
                    <span class="text-muted fs-7">({{ \Illuminate\Support\Carbon::parse($d->tanggal)->format('d-m-Y') }})</span></div>
                @empty
                  <div class="text-muted">Belum ada. Catat di menu Penjadwalan → Dokumen Penetapan sebelum mengunci.</div>
                @endforelse
              </div>
            </div>
          </div>

          <div class="col-xl-7">
            <div class="card mb-6">
              <div class="card-header min-h-50px">
                <h3 class="card-title fs-5 fw-bold">Pemeriksaan</h3>
                <div class="card-toolbar fs-7 text-muted">{{ $anggaran ? 'Tahap anggaran: rincian, sumber dana & RAK diperiksa' : 'Tahap non-anggaran: pagu & sumber dana diperiksa' }}</div>
              </div>
              <div class="card-body pt-2" id="pn_periksa">
                @if (! $periksa['masalah'] && ! $periksa['peringatan'])
                  <div class="notice bg-light-success rounded border-success border border-dashed p-4 fs-6 text-gray-700">Tidak ada masalah.</div>
                @endif
                @foreach (['masalah' => ['danger', 'Masalah (menghalangi penetapan)'], 'peringatan' => ['warning', 'Peringatan']] as $k => [$warna, $judul])
                  @if ($periksa[$k])
                    <div class="fw-bold text-{{ $warna }} mb-2 mt-2">{{ $judul }}: {{ count($periksa[$k]) }} dokumen</div>
                    <table class="table align-top table-row-dashed fs-7 gy-2 mb-4" data-periksa="{{ $k }}">
                      <tbody>
                        @foreach ($periksa[$k] as $p)
                          @php $url = $tautan($p['jenis'], $p['dokumen']); @endphp
                          <tr>
                            <td class="w-50">
                              <div class="text-muted">{{ $jenis[$p['jenis']] }} · {{ $p['dokumen']->unit->nama_unit }}</div>
                              @if ($url)<a href="{{ $url }}" class="text-gray-800 text-hover-primary">{{ $label($p['jenis'], $p['dokumen']) }}</a>
                              @else<span class="text-gray-800">{{ $label($p['jenis'], $p['dokumen']) }}</span>@endif
                            </td>
                            <td><ul class="mb-0 ps-4 text-{{ $warna }}">@foreach ($p['pesan'] as $pesan)<li>{{ $pesan }}</li>@endforeach</ul></td>
                          </tr>
                        @endforeach
                      </tbody>
                    </table>
                  @endif
                @endforeach
              </div>
            </div>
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
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };

      $('.pn-aksi').on('click', async function () {
        const d = this.dataset;
        const r = await Swal.fire({
          title: d.judul, text: d.teks, icon: 'warning', showCancelButton: true,
          confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;

        $('.pn-aksi').prop('disabled', true);
        try {
          const res = await fetch(d.url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 900);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $('.pn-aksi').prop('disabled', false);
        }
      });
    })();
  </script>
@endpush
