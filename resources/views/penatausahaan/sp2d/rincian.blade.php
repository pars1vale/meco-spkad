{{-- Rincian SP2D + aksi cairkan / batal. Dirender oleh App\Http\Controllers\Penatausahaan\Sp2dController::rincian(). Isi belanja & potongan dibaca dari SPP. --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['diterbitkan' => 'info', 'dicairkan' => 'success', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $ls = \App\Services\Penatausahaan\SppService::ls($spm->jenis);
  $ttd = $m->penandatangan->first();
@endphp

@section('content')
  <x-toolbar title="Rincian SP2D"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penatausahaan Pengeluaran'], ['label' => 'SP2D', 'url' => route('penatausahaan.sp2d.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Perintah Pencairan Dana · {{ $jenis }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="sp2d_nomor">{{ $m->nomor_sp2d }}</h3>
              <div class="fs-6 text-gray-700">{{ $spm->unit->kode_unit }} – {{ $spm->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Tanggal SP2D {{ $m->tanggal_sp2d->format('d-m-Y') }} ·
                SPM @can('spm.view')<a href="{{ route('penatausahaan.spm.rincian', $spm->id) }}" id="sp2d_spm">{{ $spm->nomor_spm }}</a>@else{{ $spm->nomor_spm }}@endcan
                ({{ $spm->tanggal_spm->format('d-m-Y') }}) ·
                SPP @can('spp.view')<a href="{{ route('penatausahaan.spp.rincian', $spp->id) }}">{{ $spp->nomor_spp }}</a>@else{{ $spp->nomor_spp }}@endcan
                · SPD acuan {{ $spp->spd?->nomor_spd ?? '—' }}
                @if ($spp->kontrak) · Kontrak {{ $spp->kontrak->nomor_kontrak }} @endif
              </div>
              <div class="fs-7 text-muted" id="sp2d_tujuan">
                Sumber dana: <strong>{{ $m->rkud->nama_rekening }}</strong> ({{ $m->rkud->bank->nama_bank }} {{ $m->rkud->nomor_rekening }}) →
                @if ($m->pihakKetiga) <strong>{{ $m->pihakKetiga->nama }}</strong> ({{ $m->pihakKetiga->bank?->nama_bank }} {{ $m->pihakKetiga->no_rekening }}{{ $m->pihakKetiga->nama_rekening ? ' a.n. '.$m->pihakKetiga->nama_rekening : '' }})
                @elseif ($m->rekeningSkpd) rekening bendahara <strong>{{ $m->rekeningSkpd->bank->nama_bank }} {{ $m->rekeningSkpd->no_rekening }}</strong> a.n. {{ $m->rekeningSkpd->nama_rekening }}
                @endif
              </div>
              <div class="fs-6 text-gray-800 mt-2">{{ $spp->uraian }}</div>
              @if ($m->status === 'dicairkan')
                <div class="text-success fs-7 mt-1" id="sp2d_cair">Dicairkan {{ $m->tanggal_cair->format('d-m-Y') }} · No. referensi bank {{ $m->no_ref_bank }}</div>
              @elseif ($m->status === 'dibatalkan')
                <div class="text-danger fs-7 mt-1" id="sp2d_alasan">Dibatalkan: {{ $m->alasan_batal }}</div>
              @endif
              @if ($ttd)
                <div class="fs-7 text-muted mt-1" id="sp2d_ttd">Diterbitkan oleh {{ $ttd->jabatan }}: {{ $ttd->nama }} @if ($ttd->nip) (NIP {{ $ttd->nip }}) @endif · {{ $m->unitBud->nama_unit }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="sp2d_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm sp2d-aksi" id="sp2d_{{ $nama }}" data-url="{{ $a['url'] }}" data-nama="{{ $nama }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Nilai SP2D (bruto)', $m->nilai_brutto, 'bruto'], ['Potongan pajak', $m->nilai_potongan, 'potongan'], ['Nilai netto dibayar', $m->nilai_netto, 'netto']] as [$l, $v, $k])
              <div class="col-sm-4">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900" data-total="{{ $k }}">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          <div class="card mb-6">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Rincian Belanja (dari SPP)</h3></div>
            <div class="card-body pt-2 table-responsive">
              @if ($spm->jenis === 'UP')
                <div class="text-muted">SP2D UP tidak dirinci per rekening belanja.</div>
              @else
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="sp2d_tabel_rincian">
                  <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Sub Kegiatan · Rekening</th><th>Uraian</th><th class="text-end w-175px">Nilai</th></tr></thead>
                  <tbody>
                    @forelse ($rincian as $r)
                      <tr>
                        <td><div class="text-gray-600">{{ $r['kode_sub_kegiatan'] }} {{ $r['nama_sub_kegiatan'] }}</div><div class="fw-semibold">{{ $r['kode_akun'] }} {{ $r['nama_akun'] }}</div></td>
                        <td>{{ $r['uraian'] }}</td>
                        <td class="text-end">{{ $rp($r['nilai']) }}</td>
                      </tr>
                    @empty
                      <tr><td colspan="3" class="text-muted">Tidak ada rincian.</td></tr>
                    @endforelse
                  </tbody>
                  <tfoot><tr class="fw-bold fs-6"><td colspan="2">Total</td><td class="text-end">{{ $rp($rincian->sum(fn ($r) => (float) $r['nilai'])) }}</td></tr></tfoot>
                </table>
              @endif
            </div>
          </div>

          @if ($ls)
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Potongan Pajak (dari SPP)</h3></div>
              <div class="card-body pt-2 table-responsive">
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="sp2d_tabel_potongan">
                  <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Jenis</th><th>Akun potongan</th><th>Uraian</th><th>Kode billing</th><th class="text-end w-175px">Nilai</th></tr></thead>
                  <tbody>
                    @forelse ($spp->potongan as $p)
                      <tr>
                        <td>{{ $jenisPajak[$p->jenis_pajak] ?? $p->jenis_pajak }}</td>
                        <td>{{ $p->akunPotongan?->kode_akun }} {{ $p->akunPotongan?->nama_akun }}</td>
                        <td>{{ $p->uraian }}</td>
                        <td>{{ $p->kode_billing }}</td>
                        <td class="text-end">{{ $rp($p->nilai) }}</td>
                      </tr>
                    @empty
                      <tr><td colspan="5" class="text-muted">Tidak ada potongan.</td></tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          @endif
        </div>

        <div class="col-xl-3">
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
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };
      const swal = { showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
        customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light', input: 'form-control' } };

      $('.sp2d-aksi').on('click', async function () {
        const d = this.dataset;
        const cairkan = d.nama === 'cairkan';
        const r = await Swal.fire({ ...swal, title: d.label + '?', icon: cairkan ? 'question' : 'warning',
          html: $('<div>').text(d.konfirmasi).html() + (cairkan
            ? `<div class="text-start mt-4"><label class="form-label required fs-7">Tanggal cair</label><input type="date" class="form-control form-control-sm" id="sp2d_tgl_cair" value="{{ now()->toDateString() }}"></div>`
              + `<div class="text-start mt-4"><label class="form-label required fs-7">No. referensi bank</label><input type="text" class="form-control form-control-sm" id="sp2d_ref" maxlength="100"></div>`
            : ''),
          input: cairkan ? undefined : 'textarea', inputPlaceholder: 'Alasan (wajib)',
          inputValidator: cairkan ? undefined : (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined),
          preConfirm: cairkan ? () => {
            const tanggal = $('#sp2d_tgl_cair').val(); const ref = $('#sp2d_ref').val().trim();
            if (!tanggal || !ref) { Swal.showValidationMessage('Tanggal cair dan nomor referensi bank wajib diisi.'); return false; }
            return { tanggal_cair: tanggal, no_ref_bank: ref };
          } : undefined,
        });
        if (!r.isConfirmed) return;
        $('.sp2d-aksi').prop('disabled', true);
        const res = await fetch(d.url, { method: 'POST', body: JSON.stringify(cairkan ? r.value : { alasan: r.value }),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          toastr.error(json.errors ? Object.values(json.errors)[0][0] : (json.message || `Terjadi kesalahan (${res.status}).`), 'GAGAL');
          $('.sp2d-aksi').prop('disabled', false);
          return;
        }
        toastr.success(json.message, 'BERHASIL');
        setTimeout(() => window.location.reload(), 700);
      });
    })();
  </script>
@endpush
