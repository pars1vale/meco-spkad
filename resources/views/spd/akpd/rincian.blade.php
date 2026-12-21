{{-- Langkah 12i2/12i4/12i5: rincian & perbaikan AKPD (belanja / pendapatan / pembiayaan) satu SKPD. Dirender oleh App\Http\Controllers\Spd\AkpdController::rincian(). --}}
@extends('layouts.master')

@php
  use App\Services\Spd\AkpdService;
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $bulan = AkpdService::BULAN;
  $total = $belanja ? ['anggaran' => $sub->sum('anggaran'), 'rak' => $sub->sum('rak'), 'akpd' => $sub->sum('akpd')]
    : ['anggaran' => $rincian->sum('total_harga'), 'rak' => 0, 'akpd' => $rincian->sum(fn ($r) => array_sum(array_map('floatval', $r->akpd)))];
  $judulJenis = AkpdService::JENIS[$akpd->jenis] ?? $akpd->jenis;
  $pembiayaan = $akpd->jenis === AkpdService::PEMBIAYAAN;
@endphp

@push('styles')
  <style>
    #akpd_grid input.akpd-nilai { min-width: 115px; text-align: right; padding: .4rem .5rem; }
    #akpd_grid input.akpd-ubah { background: var(--bs-light-warning); }
    #akpd_grid td.akpd-kunci, #akpd_grid th.akpd-kunci { position: sticky; left: 0; background: var(--bs-body-bg); z-index: 1; }
    #akpd_grid tr.akpd-selisih td { color: var(--bs-danger); }
    #akpd_sub_wrap { max-height: 360px; overflow-y: auto; }
    #akpd_sub tr.akpd-aktif td { background: var(--bs-light-primary); }
  </style>
@endpush

@section('content')
  <x-toolbar title="Rincian AKPD"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'SPD'], ['label' => 'AKPD', 'url' => route('spd.akpd.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div>
              <h3 class="fw-bold text-gray-900 mb-2">AKPD {{ $judulJenis }} – {{ $akpd->unit->nama_unit }}</h3>
              <div class="fs-7 text-muted">{{ $akpd->unit->kode_unit }} · Jadwal: {{ $akpd->jadwal->nama_jadwal }} · TA {{ $akpd->tahun_anggaran }}</div>
              @if ($akpd->alasan)<div class="fs-7 text-muted mt-1">Alasan terakhir: {{ $akpd->alasan }}</div>@endif
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ AkpdService::WARNA[$akpd->status] }} fs-6 mb-4" id="akpd_status">{{ AkpdService::STATUS[$akpd->status] }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2" id="akpd_aksi">
                @foreach ($aksi as $k => $a)
                  <button type="button" class="btn btn-sm btn-{{ $a['warna'] }} akpd-aksi" data-aksi="{{ $k }}" data-url="{{ $a['url'] }}" data-label="{{ $a['label'] }}"
                          data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ $a['alasan'] ? 1 : 0 }}">{{ $a['label'] }}</button>
                @endforeach
                <a href="{{ route('spd.akpd.index', $belanja ? [] : ['jenis' => $akpd->jenis]) }}" class="btn btn-light btn-sm">Kembali</a>
              </div>
            </div>
          </div>

          @if ($akpd->status === 'divalidasi')
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-5 fs-6 text-gray-700" id="akpd_dipakai_spd">
              @if ($belanja)AKPD ini sudah divalidasi BUD dan menjadi <b>batas anggaran kas SPD</b> SKPD ini.@elseif ($pembiayaan)AKPD pembiayaan ini sudah divalidasi BUD dan menjadi <b>batas anggaran kas baris pengeluaran pembiayaan SPD</b> SKPD ini.@else AKPD pendapatan ini sudah divalidasi BUD.@endif
            </div>
          @endif
          <div class="d-flex flex-wrap gap-8 mt-5 fs-6">
            <div><div class="text-muted fs-7">Anggaran DPA</div><div class="fw-bold">{{ $rp($total['anggaran']) }}</div></div>
            @if ($belanja)<div><div class="text-muted fs-7">RAK penetapan</div><div class="fw-bold">{{ $rp($total['rak']) }}</div></div>@endif
            <div><div class="text-muted fs-7">AKPD</div><div class="fw-bold">{{ $rp($total['akpd']) }}</div></div>
            <div><div class="text-muted fs-7">Selisih anggaran − AKPD</div>
              <div class="fw-bold {{ bccomp((string) $total['anggaran'], (string) $total['akpd'], 2) === 0 ? 'text-success' : 'text-danger' }}">{{ $rp($total['anggaran'] - $total['akpd']) }}</div></div>
          </div>

          @if ($masalah['jumlah_rincian'] || $masalah['spd'])
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-5 fs-6 text-gray-700" id="akpd_masalah">
              @if ($masalah['jumlah_rincian'])
                <div class="fw-bold mb-1">{{ $masalah['jumlah_rincian'] }} rincian belum sesuai (Σ AKPD harus sama dengan anggaran DPA):</div>
                <ul class="mb-2">@foreach (array_slice($masalah['rincian'], 0, 5) as $x)<li>{{ $x }}</li>@endforeach</ul>
                @if ($masalah['jumlah_rincian'] > 5)<div class="text-muted fs-7 mb-2">dan {{ $masalah['jumlah_rincian'] - 5 }} lainnya.</div>@endif
              @endif
              @if ($masalah['spd'])
                <div class="fw-bold mb-1">AKPD lebih kecil dari SPD yang sudah terbit:</div>
                <ul class="mb-0">@foreach ($masalah['spd'] as $x)<li>{{ $x }}</li>@endforeach</ul>
              @endif
            </div>
          @else
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-5 fs-6 text-gray-700">Seluruh rincian sudah sesuai anggaran DPA{{ $belanja || $pembiayaan ? ' dan tidak lebih kecil dari SPD yang terbit' : '' }}.</div>
          @endif
          @if (! $boleh)
            <div class="notice bg-light-info rounded border-info border border-dashed p-4 mt-4 fs-6 text-gray-700" id="akpd_baca">
              AKPD hanya dapat diubah oleh Kuasa BUD / BUD selama berstatus <b>Dibuka</b>.
            </div>
          @endif
        </div>
      </div>

      <div class="card mb-6">
        <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Posisi per Bulan (SKPD)</h3></div>
        <div class="card-body pt-2">
          <div class="table-responsive">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="akpd_bulanan">
              <thead>
                <tr class="text-gray-500 fw-bold text-uppercase">
                  <th class="min-w-150px"></th>
                  @foreach ($bulan as $s)<th class="text-end">{{ $s }}</th>@endforeach
                </tr>
              </thead>
              <tbody>
                @if ($pembiayaan)
                  @php
                    $baris = fn (string $label, string $k, string $kelas = '') => '<tr class="'.$kelas.'" data-baris="'.$k.'"><td>'.e($label).'</td>'
                      .collect($bulanan)->map(fn ($x) => '<td class="text-end">'.e($rp($x[$k])).'</td>')->implode('').'</tr>';
                    $judul = fn (string $t) => '<tr class="bg-light"><td colspan="13" class="fw-bold">'.e($t).'</td></tr>';
                  @endphp
                  {!! $judul('Anggaran kas (AKPD)') !!}
                  {!! $baris('Penerimaan (6.1)', 'akpd_terima') !!}
                  {!! $baris('Pengeluaran (6.2)', 'akpd_keluar') !!}
                  {!! $baris('Netto', 'akpd', 'fw-semibold') !!}
                  {!! $baris('Netto kumulatif', 'kumulatif') !!}
                  {!! $baris('Pengeluaran kumulatif', 'akpd_keluar_kumulatif') !!}
                  <tr data-baris="spd"><td>SPD pembiayaan terbit kumulatif</td>@foreach ($bulanan as $x)
                    <td class="text-end {{ $x['spd'] !== null && bccomp($x['spd'], $x['akpd_keluar_kumulatif'], 2) > 0 ? 'text-danger fw-bold' : '' }}">{{ $x['spd'] === null ? '' : $rp($x['spd']) }}</td>@endforeach</tr>
                  {!! $judul('Realisasi') !!}
                  {!! $baris('Penerimaan (disahkan BUD)', 'realisasi_terima') !!}
                  {!! $baris('Pengeluaran (SP2D)', 'realisasi_keluar') !!}
                  {!! $baris('Netto', 'realisasi', 'fw-semibold') !!}
                  {!! $baris('Netto kumulatif', 'realisasi_kumulatif') !!}
                @else
                @if ($belanja)<tr><td>RAK penetapan</td>@foreach ($bulanan as $x)<td class="text-end">{{ $rp($x['rak']) }}</td>@endforeach</tr>@endif
                <tr class="fw-semibold"><td>AKPD</td>@foreach ($bulanan as $x)<td class="text-end">{{ $rp($x['akpd']) }}</td>@endforeach</tr>
                <tr><td>AKPD kumulatif</td>@foreach ($bulanan as $x)<td class="text-end">{{ $rp($x['kumulatif']) }}</td>@endforeach</tr>
                @if ($belanja)
                  <tr><td>SPD terbit kumulatif</td>@foreach ($bulanan as $x)
                    <td class="text-end {{ $x['spd'] !== null && bccomp($x['spd'], $x['kumulatif'], 2) > 0 ? 'text-danger fw-bold' : '' }}">{{ $x['spd'] === null ? '' : $rp($x['spd']) }}</td>@endforeach</tr>
                @else
                  <tr><td>Realisasi (STS diterima)</td>@foreach ($bulanan as $x)<td class="text-end">{{ $rp($x['realisasi']) }}</td>@endforeach</tr>
                  <tr><td>Realisasi kumulatif</td>@foreach ($bulanan as $x)<td class="text-end">{{ $rp($x['realisasi_kumulatif']) }}</td>@endforeach</tr>
                @endif
                @endif
              </tbody>
            </table>
          </div>
          <div class="text-muted fs-8 mt-2">@if ($belanja)SPD terbit = diajukan, diotorisasi atau dikunci; ditampilkan pada bulan akhir periodenya.@elseif ($pembiayaan)Netto = penerimaan − pengeluaran. Realisasi penerimaan = penerimaan pembiayaan disahkan BUD (tanggal terima); realisasi pengeluaran = SP2D LS Pembiayaan terbit/cair (tanggal SP2D). SPD terbit ditampilkan pada bulan akhir periodenya; merah bila melebihi AKPD pengeluaran kumulatif.@else Realisasi = STS pendapatan yang diterima BUD, menurut bulan tanggal terima.@endif</div>
        </div>
      </div>

      @if ($belanja)
      <div class="card mb-6">
        <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Sub Kegiatan ({{ $sub->count() }})</h3></div>
        <div class="card-body pt-2">
          <div class="table-responsive" id="akpd_sub_wrap">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="akpd_sub">
              <thead>
                <tr class="text-gray-500 fw-bold text-uppercase">
                  <th class="min-w-300px">Sub Kegiatan</th>
                  <th class="text-end">Anggaran</th>
                  <th class="text-end">RAK</th>
                  <th class="text-end">AKPD</th>
                  <th class="text-end">Rincian belum sesuai</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($sub as $s)
                  <tr class="{{ $aktif && $aktif->id === $s->id ? 'akpd-aktif' : '' }}" data-sub="{{ $s->id }}">
                    <td><span class="text-muted">{{ $s->kode_lengkap }}</span> {{ $s->nama_sub_kegiatan }}
                      @if ($s->sub_unit)<div class="text-muted fs-8">{{ $s->nama_unit }}</div>@endif</td>
                    <td class="text-end">{{ $rp($s->anggaran) }}</td>
                    <td class="text-end">{{ $rp($s->rak) }}</td>
                    <td class="text-end">{{ $rp($s->akpd) }}</td>
                    <td class="text-end">@if ((int) $s->selisih)<span class="badge badge-light-danger">{{ $s->selisih }} / {{ $s->jumlah }}</span>@else<span class="badge badge-light-success">sesuai</span>@endif</td>
                    <td class="text-end"><a href="{{ route('spd.akpd.rincian', ['id' => $akpd->id, 'sub' => $s->id]) }}" class="btn btn-sm btn-light-primary py-1">{{ $boleh ? 'Perbaiki' : 'Lihat' }}</a></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </div>

      @endif

      @if ($aktif || ! $belanja)
        <div class="card mb-6">
          <div class="card-header min-h-60px">
            <h3 class="card-title fs-5 fw-bold d-block">Rencana Kas per Bulan<span class="text-muted fw-normal fs-7 ms-2">{{ $belanja ? $aktif->kode_lengkap.' '.$aktif->nama_sub_kegiatan : 'Rekening '.strtolower($judulJenis) }}</span></h3>
            @if ($boleh && $rincian->isNotEmpty())
              <div class="card-toolbar gap-2">
                @if ($belanja)<button type="button" class="btn btn-light btn-sm" id="akpd_ke_rak"><i class="ki-outline ki-arrows-circle fs-4"></i> Isi dari RAK</button>@endif
                <button type="button" class="btn btn-light-primary btn-sm" id="akpd_bagi_semua"><i class="ki-outline ki-abstract-26 fs-4"></i> Bagi rata {{ $belanja ? 'sub kegiatan' : 'semua' }}</button>
                <button type="button" class="btn btn-primary btn-sm" id="akpd_simpan"><i class="ki-outline ki-check fs-4"></i> Simpan</button>
              </div>
            @endif
          </div>
          <div class="card-body pt-2">
            <div class="table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="akpd_grid">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th class="akpd-kunci min-w-250px">Rincian</th>
                    <th class="text-end min-w-125px">Anggaran</th>
                    @foreach ($bulan as $s)<th class="text-end">{{ $s }}</th>@endforeach
                    <th class="text-end min-w-125px">Σ AKPD</th>
                    <th class="text-end min-w-100px">Selisih</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($rincian as $r)
                    @php $jumlah = array_sum(array_map('floatval', $r->akpd)); @endphp
                    <tr data-id="{{ $r->id }}" data-total="{{ $r->total_harga }}" data-rak="{{ json_encode($r->rak) }}">
                      <td class="akpd-kunci">
                        <div class="text-gray-800 fw-semibold">{{ $r->uraian }}</div>
                        <div class="text-muted">{{ $r->kode_akun }} {{ $r->nama_akun }}</div>
                        @if ($r->sub_unit)<div class="text-muted fs-8">{{ $r->nama_unit }}</div>@endif
                        @if ($boleh)<a href="#" class="fs-8 akpd-bagi-baris">bagi rata baris ini</a>@endif
                      </td>
                      <td class="text-end fw-semibold">{{ $rp($r->total_harga) }}</td>
                      @foreach ($bulan as $b => $s)
                        @php $v = $r->akpd[$b] ?? null; $asal = $r->rak[$b] ?? null; @endphp
                        <td class="text-end">
                          @if ($boleh)
                            <input type="number" step="0.01" min="0" class="form-control form-control-sm akpd-nilai" data-bulan="{{ $b }}"
                                   value="{{ $v !== null ? (float) $v : '' }}" @if ($belanja) title="RAK penetapan: {{ $asal !== null ? $rp($asal) : '0' }}" @endif>
                          @else
                            <span @if ($belanja) title="RAK penetapan: {{ $asal !== null ? $rp($asal) : '0' }}" @endif class="{{ $belanja && bccomp((string) ($v ?? 0), (string) ($asal ?? 0), 2) !== 0 ? 'text-warning fw-bold' : '' }}">{{ $v !== null ? $rp($v) : '-' }}</span>
                          @endif
                        </td>
                      @endforeach
                      <td class="text-end fw-semibold akpd-jumlah">{{ $rp($jumlah) }}</td>
                      <td class="text-end akpd-sisa">{{ $rp($r->total_harga - $jumlah) }}</td>
                    </tr>
                  @endforeach
                </tbody>
                <tfoot>
                  <tr class="fw-bold fs-6">
                    <td class="akpd-kunci">Total</td>
                    <td class="text-end">{{ $rp($rincian->sum('total_harga')) }}</td>
                    @foreach ($bulan as $b => $s)<td class="text-end akpd-total-bulan" data-bulan="{{ $b }}">{{ $rp($rincian->sum(fn ($r) => (float) ($r->akpd[$b] ?? 0))) }}</td>@endforeach
                    <td class="text-end" id="akpd_total"></td>
                    <td class="text-end" id="akpd_selisih"></td>
                  </tr>
                </tfoot>
              </table>
            </div>
            @if ($belanja)<div class="text-muted fs-8 mt-2">Arahkan kursor ke nilai bulan untuk melihat RAK penetapan; sel yang berbeda dari RAK ditandai kuning.</div>@endif
          </div>
        </div>
      @endif
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    // aksi alur (kunci, buka ulang, validasi, batal validasi): tersedia juga saat grid hanya-baca
    (function () {
      const csrf = {{ Js::from(csrf_token()) }};
      $('.akpd-aksi').on('click', async function () {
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
        $('.akpd-aksi').prop('disabled', true);
        try {
          const res = await fetch(d.url, { method: 'POST', body: JSON.stringify(alasan ? { alasan: r.value } : {}),
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error((json.errors ? Object.values(json.errors)[0][0] : null) || json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 900);
        } catch (e) { toastr.error(e.message, 'GAGAL'); $('.akpd-aksi').prop('disabled', false); }
      });
    })();

    (function () {
      const cfg = {{ Js::from($js) }};
      const $t = $('#akpd_grid');
      if (!$t.length || !$t.find('.akpd-nilai').length) return;
      const rp = (sen) => (sen / 100).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const sen = (v) => Math.round(Number(v || 0) * 100);
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 8000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, { method, body: JSON.stringify(body || {}), headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          const galat = Object.values(json.errors || {}).flat();
          throw new Error(galat.length ? galat.join(' ') : (json.message || `Terjadi kesalahan (${res.status}).`));
        }
        return json;
      }

      function hitung() {
        const bulan = Array(13).fill(0);
        let semua = 0; let selisih = 0;
        $t.find('tbody tr').each(function () {
          const rak = JSON.parse(this.dataset.rak || '{}');
          let jml = 0;
          $(this).find('.akpd-nilai').each(function () {
            const v = sen(this.value); jml += v; bulan[this.dataset.bulan] += v;
            if (cfg.belanja) $(this).toggleClass('akpd-ubah', v !== sen(rak[this.dataset.bulan]));
          });
          const sisa = sen(this.dataset.total) - jml;
          semua += jml; selisih += Math.abs(sisa);
          $(this).find('.akpd-jumlah').text(rp(jml));
          $(this).find('.akpd-sisa').text(rp(sisa));
          $(this).toggleClass('akpd-selisih', sisa !== 0);
        });
        $t.find('.akpd-total-bulan').each(function () { $(this).text(rp(bulan[this.dataset.bulan])); });
        $('#akpd_total').text(rp(semua));
        $('#akpd_selisih').text(selisih ? 'belum sesuai' : 'sesuai').toggleClass('text-danger', !!selisih).toggleClass('text-success', !selisih);
      }
      $t.on('input', '.akpd-nilai', hitung);
      hitung();

      // bagi rata satu baris lewat server (bulan pelaksanaan sub kegiatan), lalu muat ulang
      $t.on('click', '.akpd-bagi-baris', async function (e) {
        e.preventDefault();
        try {
          const res = await kirim(cfg.url.bagi_rata, 'POST', { sub: cfg.sub, ids: [Number($(this).closest('tr').data('id'))] });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (err) { toastr.error(err.message, 'GAGAL'); }
      });

      $('#akpd_ke_rak').on('click', function () {
        $t.find('tbody tr').each(function () {
          const rak = JSON.parse(this.dataset.rak || '{}');
          $(this).find('.akpd-nilai').each(function () { const v = rak[this.dataset.bulan]; this.value = v ? Number(v).toFixed(2) : ''; });
        });
        hitung();
        toastr.info('Nilai diisi dari RAK penetapan. Tekan Simpan untuk menyimpan.');
      });

      $('#akpd_simpan').on('click', async function () {
        const nilai = {};
        $t.find('tbody tr').each(function () {
          const baris = {};
          $(this).find('.akpd-nilai').each(function () { baris[this.dataset.bulan] = this.value === '' ? 0 : this.value; });
          nilai[this.dataset.id] = baris;
        });
        this.disabled = true;
        try {
          const res = await kirim(cfg.url.simpan, 'PUT', { nilai });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
      });

      $('#akpd_bagi_semua').on('click', async function () {
        const r = await Swal.fire({
          title: cfg.belanja ? 'Bagi rata sub kegiatan?' : 'Bagi rata semua rekening?',
          text: cfg.belanja ? 'AKPD seluruh rincian sub kegiatan ini ditimpa dengan pembagian rata ke bulan pelaksanaan.' : {{ Js::from('AKPD seluruh rekening '.strtolower($judulJenis).' ditimpa dengan pembagian rata Januari–Desember.') }}, icon: 'warning',
          showCancelButton: true, confirmButtonText: 'Ya, bagi rata', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' },
        });
        if (!r.isConfirmed) return;
        this.disabled = true;
        try {
          const res = await kirim(cfg.url.bagi_rata, 'POST', { sub: cfg.sub });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
      });
    })();
  </script>
@endpush
