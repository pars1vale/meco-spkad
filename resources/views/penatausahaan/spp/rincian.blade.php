{{-- F02 Rincian & potongan SPP + aksi alur. Dirender oleh App\Http\Controllers\Penatausahaan\SppController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'diverifikasi_ppk' => 'primary', 'ditolak' => 'warning', 'disetujui' => 'success', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $ls = \App\Services\Penatausahaan\SppService::ls($m->jenis);
  $totalPotongan = $potongan->sum(fn ($p) => (float) $p['nilai']);
@endphp

@section('content')
  <x-toolbar title="Rincian SPP"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penatausahaan Pengeluaran'], ['label' => 'SPP', 'url' => route('penatausahaan.spp.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Permintaan Pembayaran · {{ $jenis }}</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="spp_nomor">{{ $m->nomor_spp ?: 'Draft — nomor diberikan sesuai pengaturan penomoran' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                Tanggal {{ $m->tanggal_spp->format('d-m-Y') }} · SPD acuan {{ $m->spd?->nomor_spd ?? '—' }}
                @if ($m->spj) · SPJ @can('spj.view')<a href="{{ route('penatausahaan.spj.rincian', $m->spj->id) }}" id="spp_spj">{{ $m->spj->nomor_spj ?: '#'.$m->spj->id }}</a>@else{{ $m->spj->nomor_spj ?: '#'.$m->spj->id }}@endcan @endif
                @if ($m->kontrak) · Kontrak {{ $m->kontrak->nomor_kontrak }} @endif
                @if ($m->dasar_nomor) · <span id="spp_dasar">Dasar {{ $m->dasar_jenis }} {{ $m->dasar_nomor }} tgl {{ $m->dasar_tanggal?->format('d-m-Y') }}</span> @endif
                @if ($m->spmAktif)
                  · SPM @can('spm.view')<a href="{{ route('penatausahaan.spm.rincian', $m->spmAktif->id) }}" id="spp_spm">{{ $m->spmAktif->nomor_spm ?: 'draft #'.$m->spmAktif->id }}</a>@else{{ $m->spmAktif->nomor_spm ?: 'draft' }}@endcan
                @endif
              </div>
              <div class="fs-7 text-muted">
                @if ($ls) Penerima: <strong>{{ $m->pihakKetiga?->nama }}</strong>
                  @if ($m->pihakKetiga?->no_rekening) ({{ $m->pihakKetiga->bank?->nama_bank }} {{ $m->pihakKetiga->no_rekening }}) @endif
                @elseif ($m->rekeningSkpd) Rekening bendahara: <strong>{{ $m->rekeningSkpd->bank->nama_bank }} {{ $m->rekeningSkpd->no_rekening }}</strong> a.n. {{ $m->rekeningSkpd->nama_rekening }}
                @endif
              </div>
              <div class="fs-6 text-gray-800 mt-2">{{ $m->uraian }}</div>
              @if ($m->status === 'ditolak' && $m->alasan_tolak)
                <div class="text-warning fs-7 mt-1" id="spp_alasan">Alasan ditolak: {{ $m->alasan_tolak }}</div>
              @endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="spp_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm spp-aksi" id="spp_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Nilai SPP (bruto)', $m->nilai_spp, 'bruto'], ['Potongan pajak', $totalPotongan, 'potongan'], ['Nilai bersih', (float) $m->nilai_spp - $totalPotongan, 'bersih']] as [$l, $v, $k])
              <div class="col-sm-4">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900" data-total="{{ $k }}">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spp_masalah">
              <div class="fw-bold mb-1">Belum memenuhi syarat:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif (in_array($m->status, ['draft', 'ditolak', 'diajukan', 'diverifikasi_ppk'], true))
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spp_lolos">
              ✔ DPA aktif & SPD acuan sah · ✔ Rincian lengkap · ✔ {{ $pembiayaan ? 'Dalam sisa anggaran pembiayaan' : 'Dalam sisa pagu & sisa SPD' }} · ✔ Syarat jenis {{ $jenis }} terpenuhi
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          {{-- rincian --}}
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">{{ $pembiayaan ? 'Rincian Pengeluaran Pembiayaan' : 'Rincian Belanja' }}</h3>
              @if ($bolehUbah && $rincianDpa)
                <div class="card-toolbar gap-2">
                  <button type="button" class="btn btn-light-primary btn-sm" id="spp_tambah_rincian"><i class="ki-outline ki-plus fs-4"></i> Tambah dari DPA</button>
                  <button type="button" class="btn btn-primary btn-sm" id="spp_simpan_rincian"><i class="ki-outline ki-check fs-4"></i> Simpan rincian</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2 table-responsive">
              @if ($m->jenis === 'UP')
                <div class="text-muted" id="spp_up">SPP UP tidak dirinci per rekening belanja; pagu terserap saat SPJ disahkan.</div>
              @else
                @if ($m->jenis === 'GU')
                  <div class="text-muted fs-7 mb-2">Rincian SPP GU disalin dari SPJ acuan saat header disimpan.</div>
                @endif
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spp_tabel_rincian">
                  <thead>
                    <tr class="text-gray-500 fw-bold text-uppercase">
                      <th>Sub Kegiatan · Rekening</th><th>Uraian</th>
                      @if ($rincianDpa)<th class="text-end">Tersedia</th>@endif
                      <th class="text-end w-175px">Nilai</th>@if ($bolehUbah && $rincianDpa)<th class="w-40px"></th>@endif
                    </tr>
                  </thead>
                  <tbody></tbody>
                  <tfoot><tr class="fw-bold fs-6"><td colspan="{{ $rincianDpa ? 3 : 2 }}">Total</td><td class="text-end" data-total="rincian"></td>@if ($bolehUbah && $rincianDpa)<td></td>@endif</tr></tfoot>
                </table>
              @endif
            </div>
          </div>

          {{-- potongan --}}
          @if ($ls)
            <div class="card mb-6">
              <div class="card-header min-h-50px">
                <h3 class="card-title fs-5 fw-bold">Potongan Pajak</h3>
                @if ($bolehUbah)
                  <div class="card-toolbar gap-2">
                    <button type="button" class="btn btn-light-primary btn-sm" id="spp_tambah_potongan"><i class="ki-outline ki-plus fs-4"></i> Tambah potongan</button>
                    <button type="button" class="btn btn-primary btn-sm" id="spp_simpan_potongan"><i class="ki-outline ki-check fs-4"></i> Simpan potongan</button>
                  </div>
                @endif
              </div>
              <div class="card-body pt-2 table-responsive">
                @if ($bolehUbah && $akunPotongan->isEmpty())
                  <div class="text-warning fs-7 mb-2">Belum ada akun utang PFK (kode 2.1.01…, level 6) pada TA ini. Tambahkan di Referensi → Akun / Rekening.</div>
                @endif
                <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spp_tabel_potongan">
                  <thead>
                    <tr class="text-gray-500 fw-bold text-uppercase">
                      <th class="w-150px">Jenis</th><th>Akun potongan</th><th>Uraian</th><th class="w-150px">Kode billing</th><th class="text-end w-175px">Nilai</th>
                      @if ($bolehUbah)<th class="w-40px"></th>@endif
                    </tr>
                  </thead>
                  <tbody></tbody>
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

  @if ($bolehUbah && $rincianDpa && ! $pembiayaan)
    <x-pilih-rincian-dpa />
  @endif
@endsection

@push('scripts')
  <script>
    (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      const boleh = {{ Js::from($bolehUbah) }};
      const rincianDpa = {{ Js::from($rincianDpa) }};
      const akun = {{ Js::from($akunPotongan) }};
      const jenisPajak = {{ Js::from($jenisPajak) }};
      let rincian = {{ Js::from($rincian) }};
      let potongan = {{ Js::from($potongan) }};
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

      // ---------------------------------------------------------------- rincian
      function renderRincian() {
        const tb = document.querySelector('#spp_tabel_rincian tbody');
        if (!tb) return;
        const ubah = boleh && rincianDpa;
        tb.innerHTML = rincian.map((r, i) => `<tr data-i="${i}">
          <td><div class="text-gray-600">${esc(r.kode_sub_kegiatan)} ${esc(r.nama_sub_kegiatan)}</div><div class="fw-semibold">${esc(r.kode_akun)} ${esc(r.nama_akun)}</div></td>
          <td>${ubah ? `<input type="text" class="form-control form-control-sm spp-r-uraian" value="${esc(r.uraian)}">` : esc(r.uraian)}</td>
          ${rincianDpa ? `<td class="text-end" title="min(sisa pagu, sisa SPD) di luar SPP ini">${fmt(r.tersedia)}</td>` : ''}
          <td class="text-end">${ubah ? `<input type="number" step="0.01" min="0" class="form-control form-control-sm text-end spp-r-nilai" value="${esc(r.nilai)}">` : fmt(r.nilai)}</td>
          ${ubah ? '<td><button type="button" class="btn btn-icon btn-sm btn-light-danger spp-r-hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>' : ''}
        </tr>`).join('') || `<tr><td colspan="5" class="text-muted">Belum ada rincian.${ubah ? ' Klik "Tambah dari DPA".' : ''}</td></tr>`;
        hitung();
      }

      function hitung() {
        const total = rincian.reduce((t, r) => t + (Number(r.nilai) || 0), 0);
        document.querySelectorAll('#spp_tabel_rincian tbody tr[data-i]').forEach((tr) => {
          const r = rincian[tr.dataset.i];
          const input = tr.querySelector('.spp-r-nilai');
          if (input) input.classList.toggle('is-invalid', Number(r.nilai) > Number(r.tersedia) + 0.004);
        });
        const el = document.querySelector('[data-total="rincian"]');
        if (el) el.textContent = fmt(total);
      }

      $(document).on('input', '.spp-r-nilai', function () { rincian[$(this).closest('tr').data('i')].nilai = this.value; hitung(); });
      $(document).on('input', '.spp-r-uraian', function () { rincian[$(this).closest('tr').data('i')].uraian = this.value; });
      $(document).on('click', '.spp-r-hapus', function () { rincian.splice($(this).closest('tr').data('i'), 1); renderRincian(); });

      const opsiPembiayaan = {{ Js::from($opsiPembiayaan) }};
      $('#spp_tambah_rincian').on('click', async () => {
        if (!{{ Js::from($pembiayaan) }}) return bukaDpa();
        const sisa = opsiPembiayaan.filter((o) => !rincian.some((r) => Number(r.id_dpa_rincian) === Number(o.id)));
        if (!sisa.length) return toastr.info('Semua rekening pengeluaran pembiayaan sudah dicantumkan.');
        const r = await Swal.fire({
          title: 'Rekening pengeluaran pembiayaan', input: 'select', showCancelButton: true, confirmButtonText: 'Tambah', cancelButtonText: 'Batal',
          inputOptions: Object.fromEntries(sisa.map((o) => [o.id, `${o.kode_akun} ${o.nama_akun} (tersedia ${fmt(o.tersedia)})`])),
          buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;
        const o = sisa.find((x) => String(x.id) === String(r.value));
        rincian.push({ ...o, id_dpa_rincian: o.id, nilai: Number(o.tersedia).toFixed(2), uraian: o.uraian });
        renderRincian();
      });
      const bukaDpa = () => PilihRincianDpa.buka({
        unit: {{ $m->id_unit }}, kecualiSpp: {{ $m->id }}, batas: 'tersedia',
        terpilih: rincian.map((r) => r.id_dpa_rincian),
        pilih: (baris) => {
          baris.forEach((b) => rincian.push({ ...b, id_dpa_rincian: b.id, nilai: Number(b.tersedia).toFixed(2), uraian: b.uraian }));
          renderRincian();
        },
      });

      $('#spp_simpan_rincian').on('click', async function () {
        this.disabled = true;
        try {
          const res = await kirim({{ Js::from(route('penatausahaan.spp.rincian.simpan', $m->id)) }}, 'PUT',
            { baris: rincian.map((r) => ({ id_dpa_rincian: r.id_dpa_rincian, nilai: r.nilai, uraian: r.uraian })) });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          this.disabled = false;
        }
      });

      // ---------------------------------------------------------------- potongan
      function renderPotongan() {
        const tb = document.querySelector('#spp_tabel_potongan tbody');
        if (!tb) return;
        const opsiJenis = (v) => Object.entries(jenisPajak).map(([k, t]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${esc(t)}</option>`).join('');
        const opsiAkun = (v) => '<option value="">- Pilih -</option>' + akun.map((a) => `<option value="${a.id}" ${Number(v) === a.id ? 'selected' : ''}>${esc(a.kode_akun)} ${esc(a.nama_akun)}</option>`).join('');
        const namaAkun = (v) => { const a = akun.find((x) => x.id === Number(v)); return a ? `${a.kode_akun} ${a.nama_akun}` : v; };
        tb.innerHTML = potongan.map((p, i) => boleh ? `<tr data-i="${i}">
          <td><select class="form-select form-select-sm spp-p" data-k="jenis_pajak">${opsiJenis(p.jenis_pajak)}</select></td>
          <td><select class="form-select form-select-sm spp-p" data-k="id_akun_potongan">${opsiAkun(p.id_akun_potongan)}</select></td>
          <td><input type="text" class="form-control form-control-sm spp-p" data-k="uraian" value="${esc(p.uraian)}"></td>
          <td><input type="text" class="form-control form-control-sm spp-p" data-k="kode_billing" maxlength="30" value="${esc(p.kode_billing)}"></td>
          <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end spp-p" data-k="nilai" value="${esc(p.nilai)}"></td>
          <td><button type="button" class="btn btn-icon btn-sm btn-light-danger spp-p-hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>
        </tr>` : `<tr><td>${esc(jenisPajak[p.jenis_pajak])}</td><td>${esc(namaAkun(p.id_akun_potongan))}</td><td>${esc(p.uraian)}</td>
          <td>${esc(p.kode_billing)}</td><td class="text-end">${fmt(p.nilai)}</td></tr>`).join('')
          || '<tr><td colspan="6" class="text-muted">Tidak ada potongan.</td></tr>';
      }

      $(document).on('input change', '.spp-p', function () { potongan[$(this).closest('tr').data('i')][this.dataset.k] = this.value; });
      $(document).on('click', '.spp-p-hapus', function () { potongan.splice($(this).closest('tr').data('i'), 1); renderPotongan(); });
      $('#spp_tambah_potongan').on('click', () => {
        potongan.push({ jenis_pajak: 'PPh23', id_akun_potongan: akun.length === 1 ? akun[0].id : '', uraian: '', nilai: '', kode_billing: '' });
        renderPotongan();
      });
      $('#spp_simpan_potongan').on('click', async function () {
        this.disabled = true;
        try {
          const res = await kirim({{ Js::from(route('penatausahaan.spp.potongan.simpan', $m->id)) }}, 'PUT', { baris: potongan });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          this.disabled = false;
        }
      });

      // ---------------------------------------------------------------- aksi alur
      $('.spp-aksi').on('click', async function () {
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
        $('.spp-aksi').prop('disabled', true);
        try {
          const res = await kirim(d.url, 'POST', alasan ? { alasan: r.value } : {});
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $('.spp-aksi').prop('disabled', false);
        }
      });

      renderRincian();
      renderPotongan();
    })();
  </script>
@endpush
