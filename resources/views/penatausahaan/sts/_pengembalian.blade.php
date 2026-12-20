{{-- Rincian STS pengembalian: sisa UP/TU (satu nilai) atau contra pos (per rincian DPA belanja). Bagian dari sts/rincian. --}}
@php($rpx = fn ($v) => number_format((float) $v, 2, ',', '.'))
<div class="card mb-6">
  <div class="card-header min-h-50px">
    <h3 class="card-title fs-5 fw-bold">{{ $m->jenis === 'CONTRA_POS' ? 'Rincian Belanja yang Dikembalikan' : 'Nilai Setoran Sisa' }}</h3>
    @if ($bolehUbah)
      <div class="card-toolbar gap-2">
        @if ($m->jenis === 'CONTRA_POS')
          <button type="button" class="btn btn-light-primary btn-sm" id="sts_tambah_dpa"><i class="ki-outline ki-plus fs-4"></i> Tambah dari DPA</button>
        @endif
        <button type="button" class="btn btn-primary btn-sm" id="sts_simpan_pengembalian"><i class="ki-outline ki-check fs-4"></i> Simpan rincian</button>
      </div>
    @endif
  </div>
  <div class="card-body pt-2">
    @if ($kasSisa)
      <div class="border border-dashed rounded p-4 mb-4" id="sts_kas" title="{{ $kasSisa['label'] }}">
        <div class="text-muted fs-7">Kas {{ $m->jenis === 'SISA_UP' ? 'UP' : 'TU' }} bendahara tersedia untuk disetor</div>
        <div class="fs-3 fw-bold {{ (float) $kasSisa['tersedia'] < (float) $m->total ? 'text-danger' : 'text-gray-900' }}">{{ $rpx($kasSisa['tersedia']) }}</div>
        <div class="text-muted fs-8">SP2D Rp {{ $rpx($kasSisa['kas']) }} − SPJ Rp {{ $rpx($kasSisa['terpakai']) }} − setoran sisa lain Rp {{ $rpx($kasSisa['disetor']) }}</div>
      </div>
      @php($r = $m->rincian->first())
      @if ($bolehUbah)
        <div class="row g-3" id="sts_sisa">
          <div class="col-md-8"><label class="form-label fs-7">Uraian</label>
            <input type="text" class="form-control form-control-sm" data-sisa="uraian" value="{{ $r?->uraian }}" placeholder="{{ \App\Services\Penatausahaan\StsService::JENIS[$m->jenis] }}"></div>
          <div class="col-md-4"><label class="form-label fs-7">Nilai setoran</label>
            <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end" data-sisa="nilai" value="{{ $r ? (string) $r->nilai : '' }}"></div>
        </div>
      @else
        <div class="fs-6">{{ $r?->uraian ?? '—' }}: <strong>{{ $rpx($r?->nilai ?? 0) }}</strong></div>
      @endif
    @else
      <div class="table-responsive">
        <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="sts_contra">
          <thead>
            <tr class="text-gray-500 fw-bold text-uppercase">
              <th class="min-w-250px">Sub Kegiatan · Rekening</th><th class="min-w-200px">Uraian</th>
              @if ($bolehUbah)<th class="text-end">Dapat dikembalikan</th>@endif
              <th class="text-end w-175px">Nilai</th>@if ($bolehUbah)<th class="w-50px"></th>@endif
            </tr>
          </thead>
          <tbody></tbody>
          <tfoot><tr class="fw-bold fs-6"><td colspan="{{ $bolehUbah ? 3 : 2 }}">Total</td><td class="text-end" data-total="contra"></td>@if ($bolehUbah)<td></td>@endif</tr></tfoot>
        </table>
      </div>
      @if ($bolehUbah)
        <div class="text-muted fs-8 mt-2">Σ pengembalian per rincian ≤ realisasi (LS + SPJ) dikurangi contra pos lain. Setelah STS diterima BUD, realisasi belanja berkurang.</div>
      @endif
    @endif
  </div>
</div>

@if ($bolehUbah && $m->jenis === 'CONTRA_POS')
  <x-pilih-rincian-dpa />
@endif

@if ($bolehUbah || $m->jenis === 'CONTRA_POS')
  @push('scripts')
    <script>
      (function () {
        const boleh = {{ Js::from($bolehUbah) }};
        const fmt = (v) => v === null || v === undefined ? '—' : new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let baris = {{ Js::from($contra) }};
        const tabel = document.querySelector('#sts_contra tbody');

        function render() {
          if (!tabel) return;
          tabel.innerHTML = baris.map((b, i) => `<tr data-i="${i}">
            <td><div class="text-gray-600">${esc(b.kode_sub_kegiatan || '')} ${esc(b.nama_sub_kegiatan || '')}</div><div class="fw-semibold">${esc(b.kode_akun)} ${esc(b.nama_akun)}</div></td>
            ${boleh ? `<td><input type="text" class="form-control form-control-sm sts-c" data-k="uraian" value="${esc(b.uraian)}"></td><td class="text-end">${fmt(b.batas_contra)}</td>
              <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end sts-c" data-k="nilai" value="${esc(b.nilai)}"></td>
              <td><button type="button" class="btn btn-icon btn-sm btn-light-danger sts-c-hapus"><i class="ki-outline ki-trash fs-5"></i></button></td>`
            : `<td>${esc(b.uraian)}</td><td class="text-end">${fmt(b.nilai)}</td>`}
          </tr>`).join('') || `<tr><td colspan="5" class="text-muted">Belum ada rincian.${boleh ? ' Klik "Tambah dari DPA".' : ''}</td></tr>`;
          hitung();
        }
        const hitung = () => { const el = document.querySelector('[data-total="contra"]'); if (el) el.textContent = fmt(baris.reduce((t, b) => t + (Number(b.nilai) || 0), 0)); };

        $(document).on('input change', '.sts-c', function () { baris[$(this).closest('tr').data('i')][this.dataset.k] = this.value; if (this.dataset.k === 'nilai') hitung(); });
        $(document).on('click', '.sts-c-hapus', function () { baris.splice($(this).closest('tr').data('i'), 1); render(); });
        $('#sts_tambah_dpa').on('click', () => PilihRincianDpa.buka({
          unit: {{ $m->id_unit }}, batas: 'realisasi', terpilih: baris.map((b) => b.id_dpa_rincian),
          pilih: (rows) => {
            rows.forEach((r) => baris.push({ id_dpa_rincian: r.id, kode_sub_kegiatan: r.kode_sub_kegiatan, nama_sub_kegiatan: r.nama_sub_kegiatan,
              kode_akun: r.kode_akun, nama_akun: r.nama_akun, uraian: r.uraian, batas_contra: r.realisasi, nilai: '' }));
            render();
          },
        }));

        $('#sts_simpan_pengembalian').on('click', async function () {
          this.disabled = true;
          const sisa = document.getElementById('sts_sisa');
          const body = sisa
            ? { baris: [{ uraian: sisa.querySelector('[data-sisa="uraian"]').value || null, nilai: sisa.querySelector('[data-sisa="nilai"]').value }] }
            : { baris: baris.map((b) => ({ id_dpa_rincian: b.id_dpa_rincian, uraian: b.uraian || null, nilai: b.nilai })) };
          try {
            const res = await StsHalaman.kirim({{ Js::from(route('penatausahaan.sts.pengembalian.simpan', $m->id)) }}, 'PUT', body);
            toastr.success(res.message, 'BERHASIL');
            setTimeout(() => window.location.reload(), 700);
          } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
        });

        render();
      })();
    </script>
  @endpush
@endif
