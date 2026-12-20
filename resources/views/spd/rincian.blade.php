{{-- F19 Rincian SPD (isi saat draft) + aksi alur. Dirender oleh App\Http\Controllers\Spd\SpdController::rincian(). --}}
@extends('layouts.master')

@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
  $warna = ['draft' => 'secondary', 'diajukan' => 'info', 'diotorisasi_bud' => 'success', 'dikunci' => 'dark', 'dibatalkan' => 'danger'][$m->status] ?? 'secondary';
  $t = $tabel['total'];
@endphp

@section('content')
  <x-toolbar title="Rincian SPD"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'SPD'], ['label' => 'Daftar SPD', 'url' => route('spd.index')], ['label' => 'Rincian']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">

      <div class="card mb-6">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="flex-grow-1 mw-800px">
              <div class="text-primary fw-semibold fs-7 mb-1">Surat Penyediaan Dana</div>
              <h3 class="fw-bold text-gray-900 mb-2" id="spd_nomor">{{ $m->nomor_spd ?: 'Draft — nomor diberikan saat otorisasi' }}</h3>
              <div class="fs-6 text-gray-700">{{ $m->unit->kode_unit }} – {{ $m->unit->nama_unit }}</div>
              <div class="fs-7 text-muted mt-1">
                {{ $periode }} · Bulan terbit {{ $bulan[$m->bulan_terbit] }} · Jadwal {{ $m->jadwal->nama_jadwal }} · Rincian per {{ strtolower($labelLevel) }}
              </div>
              <div class="fs-7 text-muted">Dibuat {{ $m->tanggal_dibuat->format('d-m-Y') }}
                @if ($m->tanggal_otorisasi) · Diotorisasi {{ $m->tanggal_otorisasi->format('d-m-Y') }} oleh <span id="spd_ttd">{{ $m->ttd_nama }}</span> ({{ $m->ttd_jabatan }}) @endif
              </div>
            </div>
            <div class="text-end">
              <span class="badge badge-light-{{ $warna }} fs-6 mb-4" id="spd_status">{{ $status }}</span>
              <div class="d-flex flex-wrap justify-content-end gap-2">
                <a href="{{ $kembali }}" class="btn btn-light btn-sm">Kembali</a>
                @foreach ($aksi as $nama => $a)
                  <button type="button" class="btn btn-{{ $a['warna'] }} btn-sm spd-aksi" id="spd_{{ $nama }}" data-url="{{ $a['url'] }}"
                    data-label="{{ $a['label'] }}" data-konfirmasi="{{ $a['konfirmasi'] }}" data-alasan="{{ ($a['alasan'] ?? false) ? 1 : 0 }}">
                    <i class="ki-outline {{ $a['ikon'] }} fs-4"></i> {{ $a['label'] }}</button>
                @endforeach
              </div>
            </div>
          </div>

          <div class="row g-4 mt-4">
            @foreach ([['Anggaran DPA', $t['anggaran'], 'anggaran'], ['Akumulasi SPD lain', $t['akumulasi'], 'akumulasi'], ['SPD periode ini', $t['nilai'], 'nilai'], ['Sisa anggaran', $t['sisa'], 'sisa']] as [$l, $v, $k])
              <div class="col-sm-6 col-xl-3">
                <div class="border border-dashed rounded p-4">
                  <div class="text-muted fs-7">{{ $l }}</div>
                  <div class="fs-3 fw-bold text-gray-900" data-total="{{ $k }}">{{ $rp($v) }}</div>
                </div>
              </div>
            @endforeach
          </div>

          @if ($masalah)
            <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spd_masalah">
              <div class="fw-bold mb-1">Belum dapat {{ $m->status === 'draft' ? 'diajukan' : 'diotorisasi' }}:</div>
              <ul class="mb-0">@foreach ($masalah as $p)<li>{{ $p }}</li>@endforeach</ul>
            </div>
          @elseif (in_array($m->status, ['draft', 'diajukan'], true))
            <div class="notice bg-light-success rounded border-success border border-dashed p-4 mt-4 fs-6 text-gray-700" id="spd_lolos">
              ✔ Jadwal DPA aktif · ✔ SPD kumulatif ≤ anggaran kas ({{ $tabel['sumber'] }}) kumulatif · ✔ Tidak melebihi anggaran · ✔ Satu SPD per periode
            </div>
          @endif
        </div>
      </div>

      <div class="row g-6">
        <div class="col-xl-9">
          <div class="card mb-6">
            <div class="card-header min-h-50px">
              <h3 class="card-title fs-5 fw-bold">Rincian per {{ $labelLevel }}</h3>
              @if ($bolehUbah)
                <div class="card-toolbar gap-2">
                  <button type="button" class="btn btn-light-primary btn-sm" id="spd_isi"><i class="ki-outline ki-arrow-down fs-4"></i> Isi sampai batas {{ $tabel['sumber'] }}</button>
                  <button type="button" class="btn btn-light btn-sm" id="spd_kosong">Kosongkan</button>
                  <button type="button" class="btn btn-primary btn-sm" id="spd_simpan"><i class="ki-outline ki-check fs-4"></i> Simpan rincian</button>
                </div>
              @endif
            </div>
            <div class="card-body pt-2 table-responsive">
              <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="spd_tabel">
                <thead>
                  <tr class="text-gray-500 fw-bold text-uppercase">
                    <th>Kode · Nama</th><th class="text-end">Anggaran</th><th class="text-end">Akumulasi SPD lain</th>
                    <th class="text-end">Batas ({{ $tabel['sumber'] }} kumulatif − akumulasi)</th><th class="text-end w-175px">SPD periode ini</th><th class="text-end">Sisa</th>
                  </tr>
                </thead>
                <tbody>
                  @php $grupLalu = []; @endphp
                  @forelse ($tabel['baris'] as $kunci => $b)
                    @foreach ($b['grup'] ?? [] as $i => $g)
                      @if (($grupLalu[$i] ?? null) !== $g)
                        <tr class="bg-light"><td colspan="6" class="fw-bold" style="padding-left: {{ 0.75 + $i }}rem">{{ $g }}</td></tr>
                        @php $grupLalu = array_slice($grupLalu, 0, $i); $grupLalu[$i] = $g; @endphp
                      @endif
                    @endforeach
                    <tr data-kunci="{{ $kunci }}" @class(['text-danger' => $b['hilang'] ?? false])>
                      <td style="padding-left: {{ 0.75 + count($b['grup'] ?? []) }}rem"><span class="text-gray-600">{{ $b['kode'] }}</span> {{ $b['nama'] }}</td>
                      <td class="text-end" data-anggaran="{{ $b['anggaran'] }}">{{ $rp($b['anggaran']) }}</td>
                      <td class="text-end" data-akumulasi="{{ $b['akumulasi'] }}">{{ $rp($b['akumulasi']) }}</td>
                      <td class="text-end" data-batas="{{ $b['batas'] }}">{{ $rp($b['batas']) }}</td>
                      <td class="text-end">
                        @if ($bolehUbah && ! ($b['hilang'] ?? false))
                          <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end spd-nilai" name="nilai[{{ $kunci }}]"
                            value="{{ bccomp($b['nilai'], '0', 2) ? $b['nilai'] : '' }}">
                        @else
                          {{ $rp($b['nilai']) }}
                        @endif
                      </td>
                      <td class="text-end" data-sisa>{{ $rp($b['sisa']) }}</td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="text-muted">SKPD ini tidak memiliki DPA belanja yang disahkan pada jadwal SPD.</td></tr>
                  @endforelse
                </tbody>
                <tfoot>
                  <tr class="fw-bold fs-6">
                    <td>Total</td><td class="text-end">{{ $rp($t['anggaran']) }}</td><td class="text-end">{{ $rp($t['akumulasi']) }}</td>
                    <td class="text-end">{{ $rp($t['batas']) }}</td><td class="text-end" data-total="nilai">{{ $rp($t['nilai']) }}</td><td class="text-end" data-total="sisa">{{ $rp($t['sisa']) }}</td>
                  </tr>
                </tfoot>
              </table>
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
      const fmt = (v) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v);
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 6000 };

      async function kirim(url, method, body) {
        const res = await fetch(url, {
          method, body: JSON.stringify(body),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
        return json;
      }

      // hitung ulang sisa & total di browser (angka akhir tetap dihitung server)
      function hitung() {
        let total = 0, sisa = 0;
        document.querySelectorAll('#spd_tabel tr[data-kunci]').forEach((tr) => {
          const input = tr.querySelector('.spd-nilai');
          if (!input) return;
          const nilai = parseFloat(input.value) || 0;
          const s = parseFloat(tr.querySelector('[data-anggaran]').dataset.anggaran) - parseFloat(tr.querySelector('[data-akumulasi]').dataset.akumulasi) - nilai;
          tr.querySelector('[data-sisa]').textContent = fmt(s);
          input.classList.toggle('is-invalid', nilai > parseFloat(tr.querySelector('[data-batas]').dataset.batas) + 0.004);
          total += nilai; sisa += s;
        });
        document.querySelectorAll('[data-total="nilai"]').forEach((el) => { el.textContent = fmt(total); });
        document.querySelectorAll('[data-total="sisa"]').forEach((el) => { el.textContent = fmt(sisa); });
      }
      $(document).on('input', '.spd-nilai', hitung);

      $('#spd_isi').on('click', function () {
        document.querySelectorAll('#spd_tabel tr[data-kunci]').forEach((tr) => {
          const input = tr.querySelector('.spd-nilai');
          const batas = parseFloat(tr.querySelector('[data-batas]').dataset.batas);
          if (input) input.value = batas > 0 ? batas.toFixed(2) : '';
        });
        hitung();
      });
      $('#spd_kosong').on('click', function () { $('.spd-nilai').val(''); hitung(); });

      $('#spd_simpan').on('click', async function () {
        const nilai = {};
        document.querySelectorAll('.spd-nilai').forEach((i) => { nilai[i.name.slice(6, -1)] = i.value; });
        this.disabled = true;
        try {
          const res = await kirim({{ Js::from(route('spd.rincian.simpan', $m->id)) }}, 'PUT', { nilai });
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          this.disabled = false;
        }
      });

      $('.spd-aksi').on('click', async function () {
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
        $('.spd-aksi').prop('disabled', true);
        try {
          const res = await kirim(d.url, 'POST', alasan ? { alasan: r.value } : {});
          toastr.success(res.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          $('.spd-aksi').prop('disabled', false);
        }
      });
    })();
  </script>
@endpush
