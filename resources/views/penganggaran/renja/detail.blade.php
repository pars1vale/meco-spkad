{{-- Detail Renja / sub kegiatan. Dirender oleh App\Http\Controllers\Penganggaran\RenjaController::detail(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $sk = $m->subKegiatan;
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'divalidasi' => 'primary', 'ditetapkan' => 'success', 'dikunci' => 'dark', 'ditolak' => 'danger'][$m->status];
@endphp

@section('content')
  <x-toolbar title="Detail Sub Kegiatan"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penganggaran'], ['label' => 'Renja / Sub Kegiatan', 'url' => route('penganggaran.renja.index')], ['label' => 'Detail']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      {{-- ringkasan --}}
      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-muted fs-7 mb-1">{{ $sk->kegiatan?->program?->kode_program }} {{ $sk->kegiatan?->program?->nama_program }}</div>
              <div class="text-muted fs-7 mb-2">{{ $sk->kegiatan?->kode_kegiatan }} {{ $sk->kegiatan?->nama_kegiatan }}</div>
              <h3 class="fw-bold text-gray-900 mb-2">{{ $judul }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">Jadwal: {{ $m->jadwal->nama_jadwal }}
                @if ($m->waktu_pelaksanaan_start)
                  · Pelaksanaan {{ \App\Services\Penganggaran\RenjaService::BULAN[$m->waktu_pelaksanaan_start] }}–{{ \App\Services\Penganggaran\RenjaService::BULAN[$m->waktu_pelaksanaan_finish] ?? '?' }}
                @endif
              </div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4">{{ $status }}</span>
              <div>
                <a href="{{ route('penganggaran.renja.index') }}" class="btn btn-light btn-sm me-2">Kembali</a>
                @if ($boleh['ajukan'])
                  <button type="button" class="btn btn-success btn-sm" id="rj_ajukan"><i class="ki-outline ki-send fs-4"></i> Ajukan ke TAPD</button>
                @endif
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Pagu Indikatif', $m->pagu_indikatif], ['Pagu Rincian', $m->pagu_rincian], ['Total Sumber Dana', $totalDana], ['Prakiraan Maju n+1', $m->pagu_tahun_depan]] as [$l, $v])
              <div class="col-sm-6 col-xl-3">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>
          @if (bccomp($totalDana, $paguAcuan, 2) !== 0)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700">
              Total sumber dana belum sama dengan pagu {{ bccomp((string) $m->pagu_rincian, '0', 2) > 0 ? 'rincian' : 'indikatif' }}
              (selisih {{ $rp(bcsub($paguAcuan, $totalDana, 2)) }}). Dokumen belum dapat diajukan.
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-5">
          {{-- pagu indikatif (TAPD) --}}
          @if ($boleh['pagu'])
            <div class="card mb-6">
              <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Pagu Indikatif (TAPD)</h3></div>
              <div class="card-body">
                <div class="input-group">
                  <span class="input-group-text">Rp</span>
                  <input type="number" step="0.01" min="0" class="form-control" id="rj_pagu" value="{{ $m->pagu_indikatif }}">
                  <button type="button" class="btn btn-primary" id="rj_pagu_simpan">Simpan</button>
                </div>
              </div>
            </div>
          @endif

          {{-- sumber dana --}}
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">Sumber Dana</h3>
              @if ($boleh['dana'])
                <div class="card-toolbar">
                  <button type="button" class="btn btn-light-primary btn-sm me-2" id="rj_dana_tambah"><i class="ki-outline ki-plus fs-4"></i> Baris</button>
                  <button type="button" class="btn btn-primary btn-sm" id="rj_dana_simpan">Simpan</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2">
              <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0">
                <thead><tr class="text-gray-500 fw-bold fs-7 text-uppercase"><th>Sumber Dana</th><th class="text-end w-175px">Nominal</th><th class="w-40px"></th></tr></thead>
                <tbody id="rj_dana"></tbody>
                <tfoot><tr class="fw-bold"><td>Total</td><td class="text-end" id="rj_dana_total"></td><td></td></tr></tfoot>
              </table>
            </div>
          </div>
        </div>

        <div class="col-xl-7">
          {{-- indikator --}}
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">Indikator Kinerja</h3>
              @if ($boleh['indikator'])
                <div class="card-toolbar">
                  <button type="button" class="btn btn-light-primary btn-sm me-2" id="rj_ind_tambah"><i class="ki-outline ki-plus fs-4"></i> Baris</button>
                  <button type="button" class="btn btn-primary btn-sm" id="rj_ind_simpan">Simpan</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2">
              <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0">
                <thead><tr class="text-gray-500 fw-bold fs-7 text-uppercase"><th class="w-150px">Jenis</th><th class="min-w-250px">Uraian</th><th class="w-125px">Satuan</th><th class="w-80px">Target</th><th class="w-40px"></th></tr></thead>
                <tbody id="rj_ind"></tbody>
              </table>
            </div>
          </div>

          {{-- riwayat --}}
          <div class="card mb-6">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Riwayat Persetujuan</h3></div>
            <div class="card-body pt-2">
              @forelse ($m->approvalLogs as $log)
                <div class="d-flex border-bottom border-dashed py-3">
                  <div class="flex-grow-1">
                    <div class="fw-bold text-gray-800">{{ ucfirst($log->langkah) }}
                      <span class="text-muted fw-normal fs-7">{{ $log->status_dari ?? '-' }} → {{ $log->status_ke }}</span></div>
                    <div class="text-muted fs-7">{{ $log->pegawai?->pegawaiProfil?->nama }}</div>
                    @if ($log->catatan)<div class="fs-7 text-gray-700 mt-1">{{ $log->catatan }}</div>@endif
                  </div>
                  <div class="text-muted fs-7 text-nowrap">{{ \Illuminate\Support\Carbon::parse($log->waktu)->format('d-m-Y H:i') }}</div>
                </div>
              @empty
                <div class="text-muted fs-6">Belum ada riwayat.</div>
              @endforelse
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const cfg = {{ Js::from($js) }};
      const boleh = {{ Js::from($boleh) }};
      const esc = (v) => (v === null || v === undefined ? '' : String(v)).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      const rp = (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 5000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, {
          method, body: JSON.stringify(body || {}),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = Object.values(json.errors || {}).flat();
          throw new Error(galat.length ? galat.join(' ') : (json.message || `Terjadi kesalahan (${res.status}).`));
        }
        return json;
      }

      async function simpan(tombol, url, method, body, muatUlang = true) {
        tombol.disabled = true;
        try {
          const res = await kirim(url, method, body);
          toastr.success(res.message, 'BERHASIL');
          if (muatUlang) setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
        } finally {
          tombol.disabled = false;
        }
      }

      function select2Ajax($el, url, teks, nilai) {
        if (nilai) $el.append(new Option(teks || nilai, nilai, true, true));
        $el.select2({ width: '100%', placeholder: '- Pilih -', ajax: { url, delay: 300, data: (p) => ({ q: p.term || '' }), processResults: (d) => d } });
      }

      // ---------------------------------------------------------- sumber dana
      const $dana = $('#rj_dana');
      function totalDana() {
        let t = 0;
        $dana.find('.rj-nominal').each(function () { t += Number(this.value || 0); });
        $('#rj_dana_total').text(rp(t));
      }
      function barisDana(d = {}) {
        const $tr = $(`<tr>
          <td>${boleh.dana ? '<select class="form-select form-select-sm rj-dana"></select>' : esc(d.teks)}</td>
          <td class="text-end">${boleh.dana ? `<input type="number" step="0.01" min="0" class="form-control form-control-sm text-end rj-nominal" value="${esc(d.nominal)}">` : rp(d.nominal) + `<input type="hidden" class="rj-nominal" value="${esc(d.nominal)}">`}</td>
          <td>${boleh.dana ? '<button type="button" class="btn btn-icon btn-sm btn-light-danger rj-hapus"><i class="ki-outline ki-trash fs-5"></i></button>' : ''}</td>
        </tr>`);
        $dana.append($tr);
        if (boleh.dana) select2Ajax($tr.find('.rj-dana'), cfg.url.opsi_dana, d.teks, d.id_sumber_dana);
      }
      cfg.dana.forEach(barisDana);
      if (!cfg.dana.length && !boleh.dana) $dana.append('<tr><td colspan="3" class="text-muted">Belum ada sumber dana.</td></tr>');
      totalDana();
      $dana.on('input', '.rj-nominal', totalDana);
      $dana.on('click', '.rj-hapus', function () { $(this).closest('tr').remove(); totalDana(); });
      $('#rj_dana_tambah').on('click', () => barisDana());
      $('#rj_dana_simpan').on('click', function () {
        const baris = $dana.find('tr').map((i, tr) => ({ id_sumber_dana: $(tr).find('.rj-dana').val(), nominal: $(tr).find('.rj-nominal').val() })).get();
        simpan(this, cfg.url.dana, 'PUT', { baris });
      });

      // ---------------------------------------------------------- indikator
      const $ind = $('#rj_ind');
      function barisInd(d = {}) {
        const jenis = Object.entries(cfg.jenis).map(([k, v]) => `<option value="${k}" ${k === d.jenis ? 'selected' : ''}>${esc(v)}</option>`).join('');
        const $tr = boleh.indikator ? $(`<tr>
          <td><select class="form-select form-select-sm rj-jenis">${jenis}</select></td>
          <td><textarea class="form-control form-control-sm rj-uraian" rows="2">${esc(d.uraian)}</textarea></td>
          <td><select class="form-select form-select-sm rj-satuan"></select></td>
          <td><input type="text" maxlength="100" class="form-control form-control-sm rj-target" value="${esc(d.target)}"></td>
          <td><button type="button" class="btn btn-icon btn-sm btn-light-danger rj-hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>
        </tr>`) : $(`<tr><td>${esc(cfg.jenis[d.jenis])}</td><td>${esc(d.uraian)}</td><td>${esc(d.satuan_teks)}</td><td>${esc(d.target)}</td><td></td></tr>`);
        $ind.append($tr);
        if (boleh.indikator) select2Ajax($tr.find('.rj-satuan'), cfg.url.opsi_satuan, d.satuan_teks, d.id_satuan);
      }
      cfg.indikator.forEach(barisInd);
      if (!cfg.indikator.length && !boleh.indikator) $ind.append('<tr><td colspan="5" class="text-muted">Belum ada indikator.</td></tr>');
      $ind.on('click', '.rj-hapus', function () { $(this).closest('tr').remove(); });
      $('#rj_ind_tambah').on('click', () => barisInd({ jenis: 'keluaran_subkegiatan' }));
      $('#rj_ind_simpan').on('click', function () {
        const baris = $ind.find('tr').map((i, tr) => ({
          jenis: $(tr).find('.rj-jenis').val(), uraian: $(tr).find('.rj-uraian').val(),
          id_satuan: $(tr).find('.rj-satuan').val() || null, target: $(tr).find('.rj-target').val() || null,
        })).get();
        simpan(this, cfg.url.indikator, 'PUT', { baris });
      });

      // ---------------------------------------------------------- pagu & ajukan
      $('#rj_pagu_simpan').on('click', function () { simpan(this, cfg.url.pagu, 'PUT', { pagu_indikatif: $('#rj_pagu').val() }); });
      $('#rj_ajukan').on('click', async function () {
        const r = await Swal.fire({
          title: 'Ajukan ke TAPD?', text: 'Setelah diajukan, isi dokumen tidak dapat diubah kecuali dikembalikan (ditolak).', icon: 'question',
          showCancelButton: true, confirmButtonText: 'Ya, ajukan', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-success', cancelButton: 'btn btn-secondary' },
        });
        if (r.isConfirmed) simpan(this, cfg.url.ajukan, 'POST', {});
      });
    })();
  </script>
@endpush
