{{-- P01 Rincian TBP + aksi alur. Dirender oleh App\Http\Controllers\Penatausahaan\TbpController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diterbitkan' => 'success', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $statusSts = ['draft' => 'Draft', 'diajukan' => 'Diajukan', 'diterima_bud' => 'Diterima BUD', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];
  $tautanSts = Route::has('penatausahaan.sts.rincian') && auth()->user()->can('sts.view');
@endphp

@section('content')
  <x-toolbar title="Rincian TBP"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penatausahaan Penerimaan'], ['label' => 'TBP', 'url' => route('penatausahaan.tbp.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Tanda Bukti Pembayaran · {{ \App\Services\Penatausahaan\TbpService::CARA[$m->cara_bayar] }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="tbp_nomor">{{ $m->nomor_tbp ?: 'Draft — nomor diberikan saat diterbitkan' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Diterima {{ $m->tanggal_tbp->format('d-m-Y') }} dari <strong>{{ $m->nama_penyetor }}</strong>@if ($m->alamat_penyetor), {{ $m->alamat_penyetor }}@endif
              </div>
              <div class="fs-7 text-gray-700 mt-1">{{ $m->uraian }}</div>
              @if ($sts->isNotEmpty())
                <div class="fs-7 mt-1" id="tbp_sts">Disetor lewat STS:
                  @foreach ($sts as $s)
                    @if ($tautanSts)<a href="{{ route('penatausahaan.sts.rincian', $s->id) }}">{{ $s->nomor_sts ?: 'draft #'.$s->id }}</a>@else{{ $s->nomor_sts ?: 'draft' }}@endif
                    ({{ $statusSts[$s->status] ?? $s->status }})@if (! $loop->last), @endif
                  @endforeach
                </div>
              @elseif ($m->status === 'diterbitkan')
                <div class="fs-7 text-warning mt-1" id="tbp_belum_setor">Belum disetor ke RKUD (buat STS)</div>
              @endif
              @if ($m->status === 'dibatalkan' && $m->alasan_batal)
                <div class="text-danger fs-7 mt-1" id="tbp_alasan">Alasan batal: {{ $m->alasan_batal }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="tbp_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm dok-aksi" id="tbp_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="border border-dashed rounded p-4 mt-4 d-inline-block min-w-250px">
            <div class="text-muted fs-7">Total TBP</div>
            <div class="fs-3 fw-bold text-gray-900" data-total="tbp">{{ $rp($m->total) }}</div>
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="tbp_masalah">
              <div class="fw-bold mb-1">Belum memenuhi syarat:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif ($m->status === 'draft')
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="tbp_lolos">
              ✔ DPA pendapatan aktif · ✔ Rincian lengkap · ✔ Tanggal sah — siap diterbitkan
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">Rincian per Rekening Pendapatan</h3>
              @if ($bolehUbah)
                <div class="card-toolbar gap-2">
                  <select class="form-select form-select-sm w-350px" id="tbp_pilih_rekening">
                    <option value="">+ Tambah rekening pendapatan DPA…</option>
                    @foreach ($rekening as $r)
                      <option value="{{ $r['id_akun'] }}">{{ $r['kode_akun'] }} {{ $r['nama_akun'] }}</option>
                    @endforeach
                  </select>
                  <button type="button" class="btn btn-primary btn-sm" id="tbp_simpan"><i class="ki-outline ki-check fs-4"></i> Simpan rincian</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2 table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="tbp_tabel">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th class="min-w-250px">Rekening</th><th class="min-w-200px">Uraian</th>
                    <th class="text-end">Anggaran DPA</th><th class="text-end">TBP lain</th><th class="text-end w-175px">Nilai</th>
                    @if ($bolehUbah)<th class="w-50px"></th>@endif
                  </tr>
                </thead>
                <tbody></tbody>
                <tfoot><tr class="fw-bold fs-6"><td colspan="4">Total</td><td class="text-end" data-total="rincian"></td>@if ($bolehUbah)<td></td>@endif</tr></tfoot>
              </table>
              @if ($bolehUbah)
                <div class="text-muted fs-8 mt-2">Satu baris per rekening. Pendapatan tidak dibatasi anggaran; kolom anggaran & TBP lain hanya sebagai pembanding.</div>
              @endif
            </div>
          </div>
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
      const boleh = {{ Js::from($bolehUbah) }};
      const rekening = Object.fromEntries({{ Js::from($rekening) }}.map((r) => [r.id_akun, r]));
      let baris = {{ Js::from($rincian) }};
      const fmt = (v) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
      const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, { method, body: JSON.stringify(body),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error((json.errors ? Object.values(json.errors)[0][0] : null) || json.message || `Terjadi kesalahan (${res.status}).`);
        return json;
      }

      function render() {
        document.querySelector('#tbp_tabel tbody').innerHTML = baris.map((b, i) => `<tr data-i="${i}">
          <td><div class="fw-semibold">${esc(b.kode_akun)}</div><div class="text-gray-600">${esc(b.nama_akun)}</div></td>
          ${boleh ? `<td><input type="text" class="form-control form-control-sm tbp-b" data-k="uraian" value="${esc(b.uraian)}"></td>` : `<td>${esc(b.uraian || '—')}</td>`}
          <td class="text-end">${fmt(b.anggaran)}</td><td class="text-end">${fmt(b.tbp)}</td>
          ${boleh ? `<td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end tbp-b" data-k="nilai" value="${esc(b.nilai)}"></td>
            <td><button type="button" class="btn btn-icon btn-sm btn-light-danger tbp-hapus" title="Hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>`
          : `<td class="text-end">${fmt(b.nilai)}</td>`}
        </tr>`).join('') || `<tr><td colspan="6" class="text-muted">Belum ada rincian.${boleh ? ' Pilih rekening pendapatan di atas.' : ''}</td></tr>`;
        hitung();
      }
      const hitung = () => { document.querySelector('[data-total="rincian"]').textContent = fmt(baris.reduce((t, b) => t + (Number(b.nilai) || 0), 0)); };

      $(document).on('input change', '.tbp-b', function () {
        baris[$(this).closest('tr').data('i')][this.dataset.k] = this.value;
        if (this.dataset.k === 'nilai') hitung();
      });
      $(document).on('click', '.tbp-hapus', function () { baris.splice($(this).closest('tr').data('i'), 1); render(); });
      $('#tbp_pilih_rekening').on('change', function () {
        const r = rekening[this.value];
        this.value = '';
        if (!r) return;
        if (baris.some((b) => Number(b.id_akun) === Number(r.id_akun))) { toastr.warning('Rekening ini sudah ada di rincian.'); return; }
        baris.push({ id_akun: r.id_akun, kode_akun: r.kode_akun, nama_akun: r.nama_akun, uraian: '', nilai: '', anggaran: r.anggaran, tbp: r.tbp });
        render();
      });

      $('#tbp_simpan').on('click', async function () {
        this.disabled = true;
        try {
          const res = await kirim({{ Js::from(route('penatausahaan.tbp.rincian.simpan', $m->id)) }}, 'PUT',
            { baris: baris.map((b) => ({ id_akun: b.id_akun, uraian: b.uraian || null, nilai: b.nilai })) });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
      });

      $('.dok-aksi').on('click', async function () {
        const d = this.dataset;
        const alasan = d.alasan === '1';
        const r = await Swal.fire({
          title: d.label + '?', text: d.konfirmasi, icon: alasan ? 'warning' : 'question',
          input: alasan ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
          inputValidator: alasan ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined,
          showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;
        $('.dok-aksi').prop('disabled', true);
        try {
          const res = await kirim(d.url, 'POST', alasan ? { alasan: r.value } : {});
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); $('.dok-aksi').prop('disabled', false); }
      });

      render();
    })();
  </script>
@endpush
