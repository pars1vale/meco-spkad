{{-- F10 Bukti SPJ + aksi alur. Dirender oleh App\Http\Controllers\Penatausahaan\SpjController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'disahkan_ppk' => 'success', 'ditolak' => 'warning'][$m->status] ?? 'secondary';
@endphp

@section('content')
  <x-toolbar title="Rincian SPJ"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penatausahaan Pengeluaran'], ['label' => 'SPJ', 'url' => route('penatausahaan.spj.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Pertanggungjawaban · {{ $jenis }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="spj_nomor">{{ $m->nomor_spj ?: 'Draft — nomor diberikan sesuai pengaturan penomoran' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Periode {{ $m->periode_awal->format('d-m-Y') }} s.d. {{ $m->periode_akhir->format('d-m-Y') }}
                @if ($m->tanggal_pengesahan) · Disahkan {{ $m->tanggal_pengesahan->format('d-m-Y') }} @endif
                @if ($sppGu)
                  · Diganti SPP GU @can('spp.view')<a href="{{ route('penatausahaan.spp.rincian', $sppGu->id) }}" id="spj_spp_gu">{{ $sppGu->nomor_spp ?: 'draft #'.$sppGu->id }}</a>@else{{ $sppGu->nomor_spp ?: 'draft' }}@endcan
                @elseif ($m->jenis === 'UP_GU' && $m->status === 'disahkan_ppk')
                  · <span class="text-warning" id="spj_belum_gu">belum diajukan SPP GU</span>
                @endif
              </div>
              @if ($alasanTolak)
                <div class="text-warning fs-7 mt-1" id="spj_alasan">Alasan ditolak: {{ $alasanTolak }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="spj_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm spj-aksi" id="spj_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            <div class="col-sm-4">
              <div class="border border-dashed rounded p-4">
                <div class="text-muted fs-7">Total SPJ</div>
                <div class="fs-3 fw-bold text-gray-900" data-total="spj">{{ $rp($m->total_spj) }}</div>
              </div>
            </div>
            <div class="col-sm-8">
              <div class="border border-dashed rounded p-4" id="spj_kas" title="{{ $kas['label'] }}">
                <div class="text-muted fs-7">Kas {{ $jenis }} bendahara tersedia untuk SPJ ini</div>
                <div class="fs-3 fw-bold {{ (float) $kas['tersedia'] < (float) $m->total_spj ? 'text-danger' : 'text-gray-900' }}">{{ $rp($kas['tersedia']) }}</div>
                <div class="text-muted fs-8">SP2D {{ $m->jenis === 'TU' ? 'TU' : 'UP' }} Rp {{ $rp($kas['kas']) }} − SPJ lain Rp {{ $rp($kas['terpakai']) }}@if ((float) $kas['disetor'] > 0) − setoran sisa ke RKUD Rp {{ $rp($kas['disetor']) }}@endif</div>
              </div>
            </div>
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spj_masalah">
              <div class="fw-bold mb-1">Belum memenuhi syarat:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif (in_array($m->status, ['draft', 'ditolak', 'diajukan'], true))
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spj_lolos">
              ✔ DPA aktif · ✔ Bukti dalam periode · ✔ Dalam sisa pagu · ✔ Dalam kas bendahara —
              {{ $m->status === 'diajukan' ? 'siap disahkan PPK-SKPD' : 'siap diajukan' }}
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">Bukti Belanja</h3>
              @if ($bolehUbah)
                <div class="card-toolbar gap-2">
                  <button type="button" class="btn btn-light-primary btn-sm" id="spj_tambah"><i class="ki-outline ki-plus fs-4"></i> Tambah dari DPA</button>
                  <button type="button" class="btn btn-primary btn-sm" id="spj_simpan"><i class="ki-outline ki-check fs-4"></i> Simpan bukti</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2 table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spj_tabel">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th class="min-w-200px">Sub Kegiatan · Rekening</th><th class="w-140px">Tanggal</th><th class="w-140px">No. bukti</th>
                    <th class="min-w-175px">Uraian</th><th class="min-w-150px">Pihak ketiga</th><th class="text-end w-150px">Nilai</th>
                    @if ($bolehUbah)<th class="w-75px"></th>@endif
                  </tr>
                </thead>
                <tbody></tbody>
                <tfoot><tr class="fw-bold fs-6"><td colspan="5">Total</td><td class="text-end" data-total="bukti"></td>@if ($bolehUbah)<td></td>@endif</tr></tfoot>
              </table>
              @if ($bolehUbah)
                <div class="text-muted fs-8 mt-2">Satu rincian DPA boleh punya banyak bukti (tombol salin). Σ bukti per rincian dibatasi sisa pagu (di luar SPJ ini).</div>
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

  @if ($bolehUbah)
    <x-pilih-rincian-dpa />
  @endif
@endsection

@push('scripts')
  <script>
    (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      const boleh = {{ Js::from($bolehUbah) }};
      const pihak = {{ Js::from($pihakKetiga) }};
      const awal = {{ Js::from($m->periode_awal->toDateString()) }};
      const akhir = {{ Js::from($m->periode_akhir->toDateString()) }};
      let bukti = {{ Js::from($rincian) }};
      const fmt = (v) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
      const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, {
          method, body: JSON.stringify(body),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = json.errors ? Object.values(json.errors)[0][0] : null;
          throw new Error(galat || json.message || `Terjadi kesalahan (${res.status}).`);
        }
        return json;
      }

      const opsiPihak = (v) => '<option value="">—</option>' + Object.entries(pihak)
        .map(([id, n]) => `<option value="${esc(id)}" ${Number(v) === Number(id) ? 'selected' : ''}>${esc(n)}</option>`).join('');

      function render() {
        const tb = document.querySelector('#spj_tabel tbody');
        tb.innerHTML = bukti.map((b, i) => `<tr data-i="${i}">
          <td><div class="text-gray-600">${esc(b.kode_sub_kegiatan)} ${esc(b.nama_sub_kegiatan)}</div><div class="fw-semibold">${esc(b.kode_akun)} ${esc(b.nama_akun)}</div>
            ${boleh ? `<div class="text-muted fs-8">Sisa pagu Rp ${fmt(b.sisa)}</div>` : ''}</td>
          ${boleh ? `
          <td><input type="date" class="form-control form-control-sm spj-b" data-k="tanggal_bukti" min="${awal}" max="${akhir}" value="${esc(b.tanggal_bukti)}"></td>
          <td><input type="text" class="form-control form-control-sm spj-b" data-k="nomor_bukti" maxlength="100" value="${esc(b.nomor_bukti)}"></td>
          <td><input type="text" class="form-control form-control-sm spj-b" data-k="uraian" value="${esc(b.uraian)}"></td>
          <td><select class="form-select form-select-sm spj-b" data-k="id_pihak_ketiga">${opsiPihak(b.id_pihak_ketiga)}</select></td>
          <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end spj-b spj-nilai" data-k="nilai" value="${esc(b.nilai)}"></td>
          <td class="text-nowrap"><button type="button" class="btn btn-icon btn-sm btn-light-primary spj-salin" title="Salin (bukti lain pada rincian yang sama)"><i class="ki-outline ki-copy fs-5"></i></button>
            <button type="button" class="btn btn-icon btn-sm btn-light-danger spj-hapus" title="Hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>`
          : `<td>${esc(b.tanggal_bukti.split('-').reverse().join('-'))}</td><td>${esc(b.nomor_bukti)}</td><td>${esc(b.uraian)}</td>
          <td>${esc(b.nama_pihak_ketiga || '—')}</td><td class="text-end">${fmt(b.nilai)}</td>`}
        </tr>`).join('') || `<tr><td colspan="7" class="text-muted">Belum ada bukti.${boleh ? ' Klik "Tambah dari DPA".' : ''}</td></tr>`;
        hitung();
      }

      function hitung() {
        const perRincian = {};
        bukti.forEach((b) => { perRincian[b.id_dpa_rincian] = (perRincian[b.id_dpa_rincian] || 0) + (Number(b.nilai) || 0); });
        document.querySelectorAll('#spj_tabel tbody tr[data-i]').forEach((tr) => {
          const b = bukti[tr.dataset.i];
          const input = tr.querySelector('.spj-nilai');
          if (input) input.classList.toggle('is-invalid', perRincian[b.id_dpa_rincian] > Number(b.sisa) + 0.004);
        });
        document.querySelector('[data-total="bukti"]').textContent = fmt(bukti.reduce((t, b) => t + (Number(b.nilai) || 0), 0));
      }

      $(document).on('input change', '.spj-b', function () {
        bukti[$(this).closest('tr').data('i')][this.dataset.k] = this.value;
        if (this.dataset.k === 'nilai') hitung();
      });
      $(document).on('click', '.spj-hapus', function () { bukti.splice($(this).closest('tr').data('i'), 1); render(); });
      $(document).on('click', '.spj-salin', function () {
        const i = $(this).closest('tr').data('i');
        bukti.splice(i + 1, 0, { ...bukti[i], nomor_bukti: '', nilai: '' });
        render();
      });

      $('#spj_tambah').on('click', () => PilihRincianDpa.buka({
        unit: {{ $m->id_unit }}, kecualiSpj: {{ $m->id }}, batas: 'sisa',
        terpilih: bukti.map((b) => b.id_dpa_rincian),
        pilih: (baris) => {
          const tgl = new Date().toISOString().slice(0, 10);
          baris.forEach((r) => bukti.push({ id_dpa_rincian: r.id, kode_sub_kegiatan: r.kode_sub_kegiatan, nama_sub_kegiatan: r.nama_sub_kegiatan,
            kode_akun: r.kode_akun, nama_akun: r.nama_akun, sisa: r.sisa, tanggal_bukti: tgl < awal ? awal : (tgl > akhir ? akhir : tgl),
            nomor_bukti: '', uraian: r.uraian, id_pihak_ketiga: '', nilai: '' }));
          render();
        },
      }));

      $('#spj_simpan').on('click', async function () {
        this.disabled = true;
        try {
          const res = await kirim({{ Js::from(route('penatausahaan.spj.rincian.simpan', $m->id)) }}, 'PUT', {
            baris: bukti.map((b) => ({ id_dpa_rincian: b.id_dpa_rincian, tanggal_bukti: b.tanggal_bukti, nomor_bukti: b.nomor_bukti,
              uraian: b.uraian, id_pihak_ketiga: b.id_pihak_ketiga || null, nilai: b.nilai })),
          });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          this.disabled = false;
        }
      });

      $('.spj-aksi').on('click', async function () {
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
        $('.spj-aksi').prop('disabled', true);
        try {
          const res = await kirim(d.url, 'POST', alasan ? { alasan: r.value } : {});
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $('.spj-aksi').prop('disabled', false);
        }
      });

      render();
    })();
  </script>
@endpush
