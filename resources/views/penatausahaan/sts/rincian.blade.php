{{-- Rincian STS (semua jenis) + aksi alur. Dirender oleh App\Http\Controllers\Penatausahaan\StsController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'diterima_bud' => 'success', 'ditolak' => 'warning', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $pendapatan = $m->jenis === 'PENDAPATAN';
  $menu = $pendapatan ? ['Penatausahaan Penerimaan', 'STS', 'penatausahaan.sts.index'] : ['Penatausahaan Pengeluaran', 'STS Pengembalian', 'penatausahaan.sts-pengembalian.index'];
@endphp

@section('content')
  <x-toolbar title="Rincian STS"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => $menu[0]], ['label' => $menu[1], 'url' => Route::has($menu[2]) ? route($menu[2]) : null], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Tanda Setoran · {{ $jenis }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="sts_nomor">{{ $m->nomor_sts ?: 'Draft — nomor diberikan sesuai pengaturan penomoran' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Disetor {{ $m->tanggal_sts->format('d-m-Y') }} ke <strong>{{ $m->rkud->nama_rekening }}</strong> ({{ $m->rkud->bank->nama_bank }} {{ $m->rkud->nomor_rekening }})
                @if ($m->rekeningSkpd) · dari {{ $m->rekeningSkpd->bank->nama_bank }} {{ $m->rekeningSkpd->no_rekening }} a.n. {{ $m->rekeningSkpd->nama_rekening }} @endif
              </div>
              @if ($m->tanggal_terima)
                <div class="fs-7 text-success mt-1" id="sts_diterima">Diterima BUD: masuk RKUD {{ $m->tanggal_terima->format('d-m-Y') }} · ref. {{ $m->no_ref_bank }}</div>
              @endif
              <div class="fs-7 text-gray-700 mt-1">{{ $m->uraian }}</div>
              @if ($alasan)
                <div class="text-warning fs-7 mt-1" id="sts_alasan">Alasan {{ $m->status === 'dibatalkan' ? 'batal' : 'ditolak' }}: {{ $alasan }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="sts_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm dok-aksi" id="sts_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}"
                    data-isian='@json($a['isian'] ?? [])'>
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="border border-dashed rounded p-4 mt-4 d-inline-block min-w-250px">
            <div class="text-muted fs-7">Total setoran</div>
            <div class="fs-3 fw-bold text-gray-900" data-total="sts">{{ $rp($m->total) }}</div>
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="sts_masalah">
              <div class="fw-bold mb-1">Belum memenuhi syarat:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif (in_array($m->status, ['draft', 'ditolak', 'diajukan'], true))
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="sts_lolos">
              ✔ Rincian lengkap · ✔ Tanggal sah — {{ $m->status === 'diajukan' ? 'siap diterima BUD' : 'siap diajukan' }}
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          @includeWhen($pendapatan, 'penatausahaan.sts._tbp')
          @includeWhen(! $pendapatan && View::exists('penatausahaan.sts._pengembalian'), 'penatausahaan.sts._pengembalian')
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
    window.StsHalaman = (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };
      const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

      async function kirim(url, method, body) {
        const res = await fetch(url, { method, body: JSON.stringify(body),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error((json.errors ? Object.values(json.errors)[0][0] : null) || json.message || `Terjadi kesalahan (${res.status}).`);
        return json;
      }

      $('.dok-aksi').on('click', async function () {
        const d = this.dataset;
        const alasan = d.alasan === '1';
        const isian = JSON.parse(d.isian || '[]');
        const html = isian.length ? isian.map((f) => `<div class="text-start mb-3"><label class="form-label">${esc(f.label)}</label>
          <input type="${f.tipe === 'date' ? 'date' : 'text'}" class="form-control" data-isian="${esc(f.nama)}" value="${esc(f.bawaan || (f.tipe === 'date' ? new Date().toISOString().slice(0, 10) : ''))}"></div>`).join('') : undefined;
        const r = await Swal.fire({
          title: d.label + '?', text: html ? undefined : d.konfirmasi, html: html ? `<div class="mb-4">${esc(d.konfirmasi)}</div>${html}` : undefined,
          icon: alasan ? 'warning' : 'question',
          input: alasan ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
          inputValidator: alasan ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined,
          preConfirm: html ? () => {
            const body = {};
            for (const el of Swal.getPopup().querySelectorAll('[data-isian]')) {
              if (!el.value.trim()) { Swal.showValidationMessage('Semua isian wajib diisi.'); return false; }
              body[el.dataset.isian] = el.value.trim();
            }
            return body;
          } : undefined,
          showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;
        $('.dok-aksi').prop('disabled', true);
        try {
          const res = await kirim(d.url, 'POST', alasan ? { alasan: r.value } : (html ? r.value : {}));
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); $('.dok-aksi').prop('disabled', false); }
      });

      return { kirim, esc };
    })();
  </script>
@endpush
