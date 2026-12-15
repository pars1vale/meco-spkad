{{-- Rincian RKA belanja per sub kegiatan. Dirender oleh App\Http\Controllers\Penganggaran\RkaBelanjaController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $angka = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
  $sk = $m->subKegiatan;
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'verifikasi_tapd' => 'primary', 'divalidasi' => 'primary', 'ditetapkan' => 'success', 'dikunci' => 'dark', 'ditolak' => 'danger'][$m->status];
  $sisa = bcsub((string) $m->pagu_indikatif, (string) $m->pagu_rincian, 2);
  $adaAksi = $boleh['edit'] || $boleh['delete'];
@endphp

@section('content')
  <x-toolbar title="Rincian Belanja"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Penganggaran'], ['label' => 'RKA Belanja', 'url' => route('penganggaran.rka-belanja.index')], ['label' => 'Rincian']]" />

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
              <div class="fs-7 text-muted mt-1">Jadwal: {{ $m->jadwal->nama_jadwal }}</div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4">{{ $status }}</span>
              <div>
                <a href="{{ route('penganggaran.rka-belanja.index') }}" class="btn btn-light btn-sm me-2">Kembali</a>
                @can('renja.view')
                  <a href="{{ route('penganggaran.renja.detail', $m->id) }}" class="btn btn-light-primary btn-sm me-2">Sumber dana &amp; indikator</a>
                @endcan
                @if ($boleh['ajukan'])
                  <button type="button" class="btn btn-success btn-sm" id="rk_ajukan"><i class="ki-outline ki-send fs-4"></i> Ajukan ke TAPD</button>
                @endif
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Pagu Indikatif', $m->pagu_indikatif, 'gray-900'], ['Total Rincian', $m->pagu_rincian, 'gray-900'], ['Sisa Pagu', $sisa, bccomp($sisa, '0', 2) === 0 ? 'success' : 'warning']] as [$l, $v, $c])
              <div class="col-sm-4">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-{{ $c }}" @if ($l === 'Sisa Pagu') id="rk_sisa" @endif>{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>
          <div class="d-flex flex-wrap gap-2 mt-4">
            @forelse ($m->sumberdana as $d)
              <span class="badge badge-light fs-7 fw-semibold">{{ $d->sumberDana->nama_dana }}: {{ $rp($d->nominal) }}</span>
            @empty
              <span class="text-warning fs-7">Belum ada sumber dana: isi lewat menu Renja sebelum menambah rincian.</span>
            @endforelse
          </div>
          @if (! $terbuka)
            <div class="notice bg-light-info rounded border-info border border-dashed p-4 mt-4 fs-6 text-gray-700">
              Rincian hanya dapat diubah saat dokumen berstatus draft/ditolak dan input rincian belanja pada jadwal ini dibuka untuk unit ini.
            </div>
          @endif
        </div>
      </div>

      {{-- rincian --}}
      <div class="card mb-6">
        <div class="card-header min-h-60px">
          <h3 class="card-title fs-5 fw-bold">Rincian Belanja</h3>
          @if ($boleh['create'])
            <div class="card-toolbar gap-2">
              <button type="button" class="btn btn-light-primary btn-sm" data-rk-kelompok="subtitle"><i class="ki-outline ki-plus fs-4"></i> Subtitle</button>
              <button type="button" class="btn btn-light-primary btn-sm" data-rk-kelompok="paket"><i class="ki-outline ki-plus fs-4"></i> Paket</button>
              <button type="button" class="btn btn-primary btn-sm" id="rk_tambah_rincian"><i class="ki-outline ki-plus fs-4"></i> Rincian</button>
            </div>
          @endif
        </div>
        <div class="card-body pt-2">
          <div class="table-responsive">
            <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0" id="rk_tabel">
              <thead>
                <tr class="text-gray-500 fw-bold fs-7 text-uppercase">
                  <th class="min-w-300px">Uraian</th>
                  <th class="min-w-150px">Akun</th>
                  <th class="min-w-150px">Koefisien</th>
                  <th class="text-end min-w-125px">Harga Satuan</th>
                  <th class="text-end w-60px">PPN</th>
                  <th class="text-end min-w-150px">Total</th>
                  <th class="min-w-100px">Sumber Dana</th>
                  @if ($adaAksi)<th class="text-end w-90px"></th>@endif
                </tr>
              </thead>
              <tbody>
                @forelse ($pohon as $b)
                  @php $d = $b['data']; @endphp
                  @if ($b['jenis'] === 'rincian')
                    <tr>
                      <td class="ps-10">
                        <div class="text-gray-800">{{ $d->nama_komponen }}</div>
                        @if ($d->spesifikasi_komponen)<div class="text-muted fs-7">{{ $d->spesifikasi_komponen }}</div>@endif
                      </td>
                      <td class="fs-7"><span class="text-gray-800">{{ $d->akun->kode_akun }}</span><div class="text-muted">{{ $d->akun->nama_akun }}</div></td>
                      <td class="fs-7">{{ $d->koefisien->sortBy('urutan')->map(fn ($c) => $angka($c->volume).' '.$c->satuan->nama_satuan)->join(' × ') }}</td>
                      <td class="text-end">{{ $rp($d->harga_satuan) }}<div class="text-muted fs-8">/ {{ $d->satuan->nama_satuan }}</div></td>
                      <td class="text-end">{{ $angka($d->ppn_persen) }}%</td>
                      <td class="text-end fw-semibold">{{ $rp($d->total_harga) }}</td>
                      <td class="fs-7">{{ $d->sumberdanaSubkeg->sumberDana->nama_dana }}</td>
                      @if ($adaAksi)
                        <td class="text-end text-nowrap">
                          @if ($boleh['edit'])<button type="button" class="btn btn-icon btn-sm btn-bg-light btn-active-color-primary me-1 rk-ubah-rincian" data-id="{{ $d->id }}" title="Ubah"><i class="ki-outline ki-pencil fs-4"></i></button>@endif
                          @if ($boleh['delete'])<button type="button" class="btn btn-icon btn-sm btn-bg-light btn-active-color-danger rk-hapus" data-url="{{ route('penganggaran.rka-belanja.rincian.destroy', [$m->id, $d->id]) }}" data-label="{{ $d->nama_komponen }}" title="Hapus"><i class="ki-outline ki-trash fs-4"></i></button>@endif
                        </td>
                      @endif
                    </tr>
                  @else
                    <tr class="{{ $b['jenis'] === 'subtitle' ? 'bg-light-primary' : 'bg-light' }}">
                      <td colspan="5" class="{{ $b['jenis'] === 'subtitle' ? 'ps-3 fw-bold text-gray-900' : 'ps-6 fw-semibold text-gray-800' }}">
                        {{ $b['jenis'] === 'subtitle' ? '[#]' : '[-]' }} {{ $d->uraian }}
                      </td>
                      <td class="text-end fw-bold">{{ $rp($b['total']) }}</td>
                      <td></td>
                      @if ($adaAksi)
                        <td class="text-end text-nowrap">
                          @if ($boleh['edit'])<button type="button" class="btn btn-icon btn-sm btn-bg-white btn-active-color-primary me-1 rk-ubah-kelompok" data-id="{{ $d->id }}" title="Ubah"><i class="ki-outline ki-pencil fs-4"></i></button>@endif
                          @if ($boleh['delete'])<button type="button" class="btn btn-icon btn-sm btn-bg-white btn-active-color-danger rk-hapus" data-url="{{ route('penganggaran.rka-belanja.kelompok.destroy', [$m->id, $d->id]) }}" data-label="{{ $d->uraian }}" title="Hapus"><i class="ki-outline ki-trash fs-4"></i></button>@endif
                        </td>
                      @endif
                    </tr>
                  @endif
                @empty
                  <tr><td colspan="8" class="text-muted text-center py-10">Belum ada rincian. Mulai dengan menambah subtitle.</td></tr>
                @endforelse
              </tbody>
              @if ($pohon)
                <tfoot><tr class="fw-bold fs-5"><td colspan="5">Total</td><td class="text-end">{{ $rp($m->pagu_rincian) }}</td><td colspan="2"></td></tr></tfoot>
              @endif
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- modal kelompok --}}
  <div class="modal fade" id="rk_modal_kelompok" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mw-600px">
      <div class="modal-content">
        <div class="modal-header"><h2 class="fw-bold" id="rk_kelompok_judul">Subtitle</h2>
          <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal"><i class="ki-outline ki-cross fs-1"></i></div></div>
        <div class="modal-body">
          <div class="mb-5" id="rk_induk_wrap">
            <label class="required fw-semibold fs-6 mb-2">Subtitle</label>
            <select class="form-select" id="rk_induk"></select>
          </div>
          <div class="mb-5">
            <label class="required fw-semibold fs-6 mb-2">Uraian</label>
            <textarea class="form-control" id="rk_uraian" rows="2" maxlength="1000"></textarea>
          </div>
          <div>
            <label class="fw-semibold fs-6 mb-2">Urutan</label>
            <input type="number" min="0" class="form-control w-150px" id="rk_urutan">
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="rk_kelompok_simpan">Simpan</button></div>
      </div>
    </div>
  </div>

  {{-- modal rincian --}}
  <div class="modal fade" id="rk_modal_rincian" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered mw-900px">
      <div class="modal-content">
        <div class="modal-header"><h2 class="fw-bold" id="rk_rincian_judul">Tambah Rincian</h2>
          <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal"><i class="ki-outline ki-cross fs-1"></i></div></div>
        <div class="modal-body">
          <div class="row g-5">
            <div class="col-md-6">
              <label class="required fw-semibold fs-6 mb-2">Kelompok (subtitle / paket)</label>
              <select class="form-select" id="rk_kelompok"></select>
            </div>
            <div class="col-md-6">
              <label class="required fw-semibold fs-6 mb-2">Sumber dana</label>
              <select class="form-select" id="rk_dana"></select>
            </div>
            <div class="col-12">
              <label class="required fw-semibold fs-6 mb-2">Komponen (standar harga)</label>
              <select class="form-select" id="rk_komponen"></select>
              <div class="form-text">Hanya komponen TA {{ $m->tahun_anggaran }} yang dipetakan ke akun belanja.</div>
            </div>
            <div class="col-12">
              <label class="required fw-semibold fs-6 mb-2">Akun belanja</label>
              <select class="form-select" id="rk_akun"></select>
            </div>
            <div class="col-12">
              <label class="fw-semibold fs-6 mb-2">Spesifikasi</label>
              <textarea class="form-control" id="rk_spesifikasi" rows="2" maxlength="2000"></textarea>
            </div>
            <div class="col-12">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <label class="required fw-semibold fs-6">Koefisien (maks. 4)</label>
                <button type="button" class="btn btn-light-primary btn-sm" id="rk_koef_tambah"><i class="ki-outline ki-plus fs-4"></i> Koefisien</button>
              </div>
              <div id="rk_koef"></div>
            </div>
            <div class="col-md-4">
              <label class="fw-semibold fs-6 mb-2">PPN (%)</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="rk_ppn" value="0">
            </div>
            <div class="col-md-8">
              <div class="border border-dashed rounded p-4 h-100 d-flex flex-column justify-content-center">
                <div class="text-muted fs-7" id="rk_rumus">Pilih komponen dan isi koefisien</div>
                <div class="fs-3 fw-bold text-gray-900" id="rk_pratinjau">0,00</div>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="rk_rincian_simpan">Simpan</button></div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const cfg = {{ Js::from($js) }};
      const esc = (v) => (v === null || v === undefined ? '' : String(v)).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      const rp = (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 5000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, {
          method, body: method === 'GET' ? undefined : JSON.stringify(body || {}),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = Object.values(json.errors || {}).flat();
          throw new Error(galat.length ? galat.join(' ') : (json.message || `Terjadi kesalahan (${res.status}).`));
        }
        return json;
      }
      async function simpan(tombol, url, method, body) {
        tombol.disabled = true;
        try {
          const res = await kirim(url, method, body);
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          tombol.disabled = false;
        }
      }
      const konfirmasi = (title, text, tombol = 'Ya', warna = 'danger') => Swal.fire({
        title, text, icon: 'warning', showCancelButton: true, confirmButtonText: tombol, cancelButtonText: 'Batal', buttonsStyling: false,
        customClass: { confirmButton: `btn btn-${warna}`, cancelButton: 'btn btn-secondary' },
      });
      const opsi = (daftar, nilai) => daftar.map((o) => `<option value="${esc(o.id)}" ${String(o.id) === String(nilai) ? 'selected' : ''}>${esc(o.text)}</option>`).join('');

      // ---------------------------------------------------------- kelompok
      const subtitle = cfg.kelompok.filter((k) => k.tipe === 'subtitle');
      const $mk = $('#rk_modal_kelompok');
      let kelompok = null;
      function bukaKelompok(k) {
        kelompok = k;
        const paket = k.tipe === 'paket';
        $('#rk_kelompok_judul').text((k.id ? 'Ubah ' : 'Tambah ') + (paket ? 'Paket' : 'Subtitle'));
        $('#rk_induk_wrap').toggle(paket);
        $('#rk_induk').html(opsi(subtitle.map((s) => ({ id: s.id, text: s.uraian })), k.id_induk));
        $('#rk_uraian').val(k.uraian || '');
        $('#rk_urutan').val(k.urutan ?? '');
        $mk.modal('show');
      }
      $('[data-rk-kelompok]').on('click', function () {
        const tipe = this.dataset.rkKelompok;
        if (tipe === 'paket' && !subtitle.length) return toastr.error('Tambah subtitle terlebih dahulu.', 'GAGAL');
        bukaKelompok({ tipe });
      });
      $('.rk-ubah-kelompok').on('click', function () { bukaKelompok(cfg.kelompok.find((k) => k.id === Number(this.dataset.id))); });
      $('#rk_kelompok_simpan').on('click', function () {
        const body = { tipe: kelompok.tipe, id_induk: kelompok.tipe === 'paket' ? $('#rk_induk').val() : null, uraian: $('#rk_uraian').val(), urutan: $('#rk_urutan').val() || null };
        simpan(this, kelompok.id ? `${cfg.url.kelompok}/${kelompok.id}` : cfg.url.kelompok, kelompok.id ? 'PUT' : 'POST', body);
      });

      // ---------------------------------------------------------- rincian
      const $mr = $('#rk_modal_rincian');
      const $komponen = $('#rk_komponen');
      let rincian = null;
      let harga = 0;
      let satuanKomponen = '';

      // kelompok yang boleh menampung rincian: paket, atau subtitle tanpa paket
      const wadah = cfg.kelompok.filter((k) => k.tipe === 'paket' || !cfg.kelompok.some((p) => p.id_induk === k.id))
        .map((k) => ({ id: k.id, text: k.tipe === 'paket' ? `[-] ${k.uraian} (${subtitle.find((s) => s.id === k.id_induk)?.uraian || ''})` : `[#] ${k.uraian}` }));

      $komponen.select2({
        width: '100%', dropdownParent: $mr, placeholder: 'Cari kode / nama komponen', minimumInputLength: 0,
        ajax: { url: cfg.url.komponen, delay: 300, data: (p) => ({ q: p.term || '', page: p.page || 1 }), processResults: (d) => d },
      });
      $komponen.on('select2:select', (e) => pakaiKomponen(e.params.data, true));
      function pakaiKomponen(d, baru) {
        harga = Number(d.harga || 0);
        satuanKomponen = d.satuan || '';
        const akunLama = $('#rk_akun').val();
        $('#rk_akun').html(opsi(d.akun || [], baru && (d.akun || []).length === 1 ? d.akun[0].id : akunLama));
        if (baru && !$('#rk_spesifikasi').val()) $('#rk_spesifikasi').val(d.spesifikasi || '');
        hitung();
      }

      function barisKoef(k = {}) {
        if ($('#rk_koef .rk-koef').length >= 4) return toastr.error('Koefisien paling banyak 4 baris.', 'GAGAL');
        const $r = $(`<div class="d-flex gap-2 mb-2 rk-koef">
          <input type="number" step="0.0001" min="0" class="form-control w-150px rk-vol" placeholder="Volume" value="${esc(k.volume ? Number(k.volume) : '')}">
          <div class="flex-grow-1"><select class="form-select rk-sat"></select></div>
          <button type="button" class="btn btn-icon btn-light-danger rk-koef-hapus"><i class="ki-outline ki-trash fs-5"></i></button></div>`);
        $('#rk_koef').append($r);
        const $s = $r.find('.rk-sat');
        if (k.id_satuan) $s.append(new Option(k.satuan_teks, k.id_satuan, true, true));
        $s.select2({ width: '100%', dropdownParent: $mr, placeholder: 'Satuan', ajax: { url: cfg.url.satuan, delay: 300, data: (p) => ({ q: p.term || '' }), processResults: (d) => d } });
        hitung();
      }
      $('#rk_koef_tambah').on('click', () => barisKoef());
      $('#rk_koef').on('click', '.rk-koef-hapus', function () { $(this).closest('.rk-koef').remove(); hitung(); });
      $('#rk_koef').on('input', '.rk-vol', hitung);
      $('#rk_koef').on('change', '.rk-sat', hitung);
      $('#rk_ppn').on('input', hitung);

      // pratinjau saja; nilai resmi dihitung server
      function hitung() {
        const koef = $('#rk_koef .rk-koef').map((i, r) => ({ v: Number($(r).find('.rk-vol').val() || 0), s: $(r).find('.rk-sat option:selected').text() })).get();
        const vol = koef.reduce((a, k) => a * k.v, koef.length ? 1 : 0);
        const ppn = Number($('#rk_ppn').val() || 0);
        $('#rk_rumus').text(`${koef.map((k) => `${k.v.toLocaleString('id-ID')} ${k.s}`).join(' × ') || '-'} × ${rp(harga)}${satuanKomponen ? ' / ' + satuanKomponen : ''}${ppn ? ` + PPN ${ppn}%` : ''}`);
        $('#rk_pratinjau').text(rp(Math.round(vol * harga * (100 + ppn)) / 100));
      }

      function bukaRincian(r) {
        if (!wadah.length) return toastr.error('Tambah subtitle (dan paket bila perlu) terlebih dahulu.', 'GAGAL');
        if (!cfg.dana.length) return toastr.error('Sub kegiatan belum memiliki sumber dana. Isi lewat menu Renja.', 'GAGAL');
        rincian = r;
        $('#rk_rincian_judul').text(r.id ? 'Ubah Rincian' : 'Tambah Rincian');
        $('#rk_kelompok').html(opsi(wadah, r.id_kelompok));
        $('#rk_dana').html(opsi(cfg.dana, r.id_sumberdana_subkeg));
        $komponen.empty();
        $('#rk_akun').empty();
        harga = 0; satuanKomponen = '';
        if (r.id) {
          $komponen.append(new Option(r.komponen_teks, r.id_standar_harga, true, true));
          $('#rk_akun').html(opsi([{ id: r.id_akun, text: r.akun_teks }], r.id_akun));
          harga = Number(r.harga); satuanKomponen = r.satuan;
        }
        $('#rk_spesifikasi').val(r.spesifikasi_komponen || '');
        $('#rk_ppn').val(r.ppn_persen ? Number(r.ppn_persen) : 0);
        $('#rk_koef').empty();
        (r.koefisien && r.koefisien.length ? r.koefisien : [{}]).forEach(barisKoef);
        hitung();
        $mr.modal('show');
      }
      $('#rk_tambah_rincian').on('click', () => bukaRincian({}));
      $('.rk-ubah-rincian').on('click', function () { bukaRincian(cfg.rincian[this.dataset.id]); });
      $('#rk_rincian_simpan').on('click', function () {
        const body = {
          id_kelompok: $('#rk_kelompok').val(), id_sumberdana_subkeg: $('#rk_dana').val(), id_standar_harga: $komponen.val(), id_akun: $('#rk_akun').val(),
          spesifikasi_komponen: $('#rk_spesifikasi').val() || null, ppn_persen: $('#rk_ppn').val() || 0,
          koefisien: $('#rk_koef .rk-koef').map((i, r) => ({ volume: $(r).find('.rk-vol').val(), id_satuan: $(r).find('.rk-sat').val() })).get(),
        };
        simpan(this, rincian.id ? `${cfg.url.rincian}/${rincian.id}` : cfg.url.rincian, rincian.id ? 'PUT' : 'POST', body);
      });

      // ---------------------------------------------------------- hapus & ajukan
      $('.rk-hapus').on('click', async function () {
        const r = await konfirmasi('Hapus?', `"${this.dataset.label}" akan dihapus.`, 'Ya, hapus');
        if (r.isConfirmed) simpan(this, this.dataset.url, 'DELETE');
      });
      $('#rk_ajukan').on('click', async function () {
        const r = await konfirmasi('Ajukan ke TAPD?', 'Setelah diajukan, rincian tidak dapat diubah kecuali dikembalikan (ditolak).', 'Ya, ajukan', 'success');
        if (r.isConfirmed) simpan(this, cfg.url.ajukan, 'POST');
      });
    })();
  </script>
@endpush
