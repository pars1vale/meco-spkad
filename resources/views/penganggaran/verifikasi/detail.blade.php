{{-- Periksa dokumen anggaran yang diajukan. Dirender oleh App\Http\Controllers\Penganggaran\VerifikasiTapdController::detail(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'divalidasi' => 'primary', 'ditetapkan' => 'success', 'dikunci' => 'dark', 'ditolak' => 'danger'][$m->status] ?? 'secondary';
  $belanja = $m instanceof \App\Models\Penganggaran\SubKegBl;
@endphp

@section('content')
  <x-toolbar title="Periksa Dokumen"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penganggaran'], ['label' => 'Verifikasi TAPD', 'url' => $kembali], ['label' => 'Periksa']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">{{ $jenisTeks }}</div>
              @if ($belanja)
                <div class="text-muted fs-7 mb-1">{{ $m->subKegiatan->kegiatan?->program?->kode_program }} {{ $m->subKegiatan->kegiatan?->program?->nama_program }}</div>
                <div class="text-muted fs-7 mb-2">{{ $m->subKegiatan->kegiatan?->kode_kegiatan }} {{ $m->subKegiatan->kegiatan?->nama_kegiatan }}</div>
              @endif
              <h3 class="fw-bold text-gray-900 mb-2">{{ $judul }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">Jadwal: {{ $m->jadwal->nama_jadwal }}
                @if ($belanja && $m->waktu_pelaksanaan_start)
                  · Pelaksanaan {{ $bulan[$m->waktu_pelaksanaan_start] }}–{{ $bulan[$m->waktu_pelaksanaan_finish] ?? '?' }}
                @endif
              </div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="vf_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm vf-aksi" id="vf_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @php
              $kartu = $belanja
                ? [['Pagu Indikatif', $m->pagu_indikatif], ['Pagu Rincian', $m->pagu_rincian], ['Total Sumber Dana', $totalDana], ['Prakiraan Maju n+1', $m->pagu_tahun_depan]]
                : [['Nilai', $m->nilai]];
            @endphp
            @foreach ($kartu as [$l, $v])
              <div class="col-sm-6 col-xl-3">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>

          @if ($belanja && bccomp($totalDana, $paguAcuan, 2) !== 0)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700">
              Total sumber dana belum sama dengan pagu acuan (selisih {{ $rp(bcsub($paguAcuan, $totalDana, 2)) }}).
            </div>
          @endif

          @if ($belanja && $tautan)
            <div class="d-flex flex-wrap gap-2 mt-4">
              @foreach ($tautan as $label => $url)
                <a href="{{ $url }}" class="btn btn-light-primary btn-sm" target="_blank" rel="noopener"><i class="ki-outline ki-exit-right-corner fs-4"></i> {{ $label }}</a>
              @endforeach
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-7">
          @if ($belanja)
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Rincian per Akun</h3></div>
              <div class="card-body pt-2">
                <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0">
                  <thead><tr class="text-gray-500 fw-bold fs-7 text-uppercase"><th>Akun</th><th class="text-end w-80px">Item</th><th class="text-end w-175px">Total</th></tr></thead>
                  <tbody>
                    @forelse ($perAkun as $a)
                      <tr><td><span class="text-gray-600">{{ $a->kode_akun }}</span> {{ $a->nama_akun }}</td><td class="text-end">{{ $a->jumlah }}</td><td class="text-end">{{ $rp($a->total) }}</td></tr>
                    @empty
                      <tr><td colspan="3" class="text-muted">Belum ada rincian belanja.</td></tr>
                    @endforelse
                  </tbody>
                  @if ($perAkun->isNotEmpty())
                    <tfoot><tr class="fw-bold"><td>Total</td><td class="text-end">{{ $perAkun->sum('jumlah') }}</td><td class="text-end">{{ $rp($m->pagu_rincian) }}</td></tr></tfoot>
                  @endif
                </table>
              </div>
            </div>

            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Indikator Kinerja</h3></div>
              <div class="card-body pt-2">
                <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0">
                  <thead><tr class="text-gray-500 fw-bold fs-7 text-uppercase"><th class="w-150px">Jenis</th><th>Uraian</th><th class="text-end w-150px">Target</th></tr></thead>
                  <tbody>
                    @forelse ($m->indikator as $i)
                      <tr><td>{{ $jenisIndikator[$i->jenis] ?? $i->jenis }}</td><td>{{ $i->uraian }}</td><td class="text-end">{{ $i->target }} {{ $i->satuan?->nama_satuan }}</td></tr>
                    @empty
                      <tr><td colspan="3" class="text-muted">Belum ada indikator.</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          @else
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Rincian</h3></div>
              <div class="card-body pt-2">
                <table class="table table-row-dashed fs-6 gy-3 mb-0">
                  <tr><td class="text-muted w-175px">Akun</td><td>{{ $m->akun->kode_akun }} {{ $m->akun->nama_akun }}</td></tr>
                  <tr><td class="text-muted">Uraian</td><td class="text-break">{{ $m->uraian }}</td></tr>
                  <tr><td class="text-muted">Sumber dana</td><td>{{ $m->sumberDana?->nama_dana ?? '-' }}</td></tr>
                  <tr><td class="text-muted">Nilai</td><td class="fw-bold">{{ $rp($m->nilai) }}</td></tr>
                  <tr><td class="text-muted">Keterangan</td><td class="text-break">{{ $m->keterangan ?: '-' }}</td></tr>
                </table>
              </div>
            </div>
          @endif
        </div>

        <div class="col-xl-5">
          @if ($belanja)
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Sumber Dana</h3></div>
              <div class="card-body pt-2">
                <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0">
                  <tbody>
                    @forelse ($m->sumberdana as $d)
                      <tr><td>{{ $d->sumberDana?->nama_dana }}</td><td class="text-end">{{ $rp($d->nominal) }}</td></tr>
                    @empty
                      <tr><td colspan="2" class="text-muted">Belum ada sumber dana.</td></tr>
                    @endforelse
                  </tbody>
                  <tfoot><tr class="fw-bold"><td>Total</td><td class="text-end">{{ $rp($totalDana) }}</td></tr></tfoot>
                </table>
              </div>
            </div>
          @endif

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
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 5000 };

      $('.vf-aksi').on('click', async function () {
        const d = this.dataset;
        const alasan = d.alasan === '1';
        const r = await Swal.fire({
          title: d.label + '?', text: d.konfirmasi, icon: alasan ? 'warning' : 'question',
          input: alasan ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
          inputValidator: alasan ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined,
          showCancelButton: true, confirmButtonText: 'Ya, ' + d.label.toLowerCase(), cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;

        $('.vf-aksi').prop('disabled', true);
        try {
          const res = await fetch(d.url, {
            method: 'POST', body: JSON.stringify(alasan ? { alasan: r.value } : {}),
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $('.vf-aksi').prop('disabled', false);
        }
      });
    })();
  </script>
@endpush
