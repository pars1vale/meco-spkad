{{-- Detail DPA (snapshot rincian, anggaran kas, riwayat). Dirender oleh App\Http\Controllers\Dpa\DpaController::detail(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'disahkan_bud' => 'success', 'dikunci' => 'dark'][$m->status] ?? 'secondary';
  $belanja = $m->jenis === 'belanja';
  $sub = $m->subKegBl?->subKegiatan;
@endphp

@section('content')
  <x-toolbar title="Detail DPA"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'DPA'], ['label' => 'Daftar DPA', 'url' => $kembali], ['label' => 'Detail']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">DPA {{ $jenis }} · {{ $m->nomor_dpa }}</div>
              @if ($belanja)
                <div class="text-muted fs-7 mb-1">{{ $sub->kegiatan?->program?->kode_program }} {{ $sub->kegiatan?->program?->nama_program }}</div>
                <div class="text-muted fs-7 mb-2">{{ $sub->kegiatan?->kode_kegiatan }} {{ $sub->kegiatan?->nama_kegiatan }}</div>
                <h3 class="fw-bold text-gray-900 mb-2">{{ $sub->kode_lengkap }} {{ $sub->nama_sub_kegiatan }}</h3>
              @else
                <h3 class="fw-bold text-gray-900 mb-2">DPA {{ $jenis }}</h3>
              @endif
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">Jadwal: {{ $m->jadwal->nama_jadwal }}
                @if ($m->jadwal->is_dpa_aktif)<span class="badge badge-light-success ms-2">DPA aktif</span>@endif
              </div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="dpa_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm dpa-aksi" id="dpa_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            <div class="col-sm-6 col-xl-3">
              <div class="border border-dashed rounded p-4">
                <div class="text-muted fs-7">Total Anggaran</div>
                <div class="fs-3 fw-bold text-gray-900">{{ $rp($m->total_anggaran) }}</div>
              </div>
            </div>
            <div class="col-sm-6 col-xl-3">
              <div class="border border-dashed rounded p-4">
                <div class="text-muted fs-7">Jumlah Rincian</div>
                <div class="fs-3 fw-bold text-gray-900">{{ $m->rincian->count() }}</div>
              </div>
            </div>
            <div class="col-xl-6">
              <div class="border border-dashed rounded p-4 h-100">
                <div class="text-muted fs-7">Pengesahan</div>
                @if ($m->ttd_nama)
                  <div class="fs-6 fw-bold text-gray-900" id="dpa_pengesah">{{ $m->ttd_nama }}</div>
                  <div class="fs-7 text-muted">{{ $m->ttd_jabatan }} · NIP {{ $m->ttd_nip ?: '-' }} · {{ $m->ttd_tanggal?->format('d-m-Y') }}</div>
                @else
                  <div class="fs-6 text-muted">Belum disahkan BUD.</div>
                @endif
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-8">
          <div class="card mb-6">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Rincian DPA</h3></div>
            <div class="card-body pt-2 table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th>Uraian</th>
                    @if ($belanja)<th>Koefisien</th><th class="text-end">Harga</th><th class="text-end">PPN</th><th>Sumber Dana</th>@endif
                    <th class="text-end w-150px">Jumlah</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($perAkun as $baris)
                    @php $akun = $baris->first()->akun; @endphp
                    <tr class="bg-light fw-bold">
                      <td colspan="{{ $belanja ? 5 : 1 }}"><span class="text-gray-600">{{ $akun->kode_akun }}</span> {{ $akun->nama_akun }}</td>
                      <td class="text-end">{{ $rp($baris->sum('total_harga')) }}</td>
                    </tr>
                    @foreach ($baris as $r)
                      <tr>
                        <td class="ps-6">{{ $r->uraian }}@if ($r->spesifikasi)<div class="text-muted">{{ $r->spesifikasi }}</div>@endif</td>
                        @if ($belanja)
                          <td>{{ $koefisien[$r->id_rincian_asal] ?? rtrim(rtrim(number_format((float) $r->volume_total, 4, ',', '.'), '0'), ',').' '.$r->satuan?->nama_satuan }}</td>
                          <td class="text-end">{{ $rp($r->harga_satuan) }}</td>
                          <td class="text-end">{{ (float) $r->ppn_persen }}%</td>
                          <td>{{ $r->sumberdanaSubkeg?->sumberDana?->nama_dana }}</td>
                        @endif
                        <td class="text-end">{{ $rp($r->total_harga) }}</td>
                      </tr>
                    @endforeach
                  @empty
                    <tr><td colspan="6" class="text-muted">Tidak ada rincian.</td></tr>
                  @endforelse
                </tbody>
                @if ($m->rincian->isNotEmpty())
                  <tfoot><tr class="fw-bold fs-6"><td colspan="{{ $belanja ? 5 : 1 }}">Total</td><td class="text-end">{{ $rp($m->total_anggaran) }}</td></tr></tfoot>
                @endif
              </table>
            </div>
          </div>
        </div>

        <div class="col-xl-4">
          @if ($belanja)
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Anggaran Kas per Bulan</h3></div>
              <div class="card-body pt-2">
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="dpa_rak">
                  <tbody>
                    @foreach ($bulan as $b => $nama)
                      <tr><td>{{ $nama }}</td><td class="text-end">{{ $rp($rak[$b] ?? 0) }}</td></tr>
                    @endforeach
                  </tbody>
                  <tfoot><tr class="fw-bold"><td>Total</td><td class="text-end">{{ $rp(array_sum($rak)) }}</td></tr></tfoot>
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

      $('.dpa-aksi').on('click', async function () {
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

        $('.dpa-aksi').prop('disabled', true);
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
          $('.dpa-aksi').prop('disabled', false);
        }
      });
    })();
  </script>
@endpush
