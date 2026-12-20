{{--
  Modal F03 "Pilih Rincian DPA" (langkah 12a). Pasang sekali di halaman, lalu buka dari JS:

    PilihRincianDpa.buka({
      unit: 12,                 // wajib: unit pengaju
      kecualiSpp: 5,            // opsional: SPP yang sedang diubah (tidak dihitung outstanding)
      kecualiSpj: null,
      batas: 'tersedia',        // 'tersedia' (SPP: min sisa pagu & sisa SPD) | 'sisa' (SPJ: sisa pagu)
      terpilih: [101, 102],     // id_dpa_rincian yang sudah ada di form (dicentang & tidak dapat dipilih ulang)
      pilih: (baris) => {...},  // callback: array baris terpilih (lihat SisaPaguService::rincian)
    });
--}}
<div class="modal fade" id="modal_pilih_rincian_dpa" tabindex="-1" aria-hidden="true"
  data-url="{{ route('penatausahaan.sisa-pagu.rincian') }}">
  <div class="modal-dialog modal-dialog-centered mw-1200px">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h2 class="fw-bold mb-1">Pilih Rincian DPA</h2>
          <div class="text-muted fs-7" data-prd="info">Memuat…</div>
        </div>
        <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal"><i class="ki-outline ki-cross fs-1"></i></div>
      </div>
      <div class="modal-body py-5">
        <div class="d-flex align-items-center mb-4">
          <div class="position-relative w-100 me-3">
            <i class="ki-outline ki-magnifier fs-3 position-absolute top-50 translate-middle-y ms-4"></i>
            <input type="text" class="form-control form-control-solid ps-12" data-prd="cari"
              placeholder="Cari sub kegiatan, kode/nama rekening, atau uraian…" />
          </div>
          <label class="form-check form-check-custom form-check-solid text-nowrap">
            <input class="form-check-input" type="checkbox" data-prd="hanya" checked />
            <span class="form-check-label">Hanya yang tersedia</span>
          </label>
        </div>
        <div class="alert alert-warning d-none" data-prd="pesan"></div>
        <div class="table-responsive mh-500px overflow-auto">
          <table class="table table-row-bordered align-middle fs-7 gy-2 mb-0">
            <thead class="position-sticky top-0 bg-white" style="z-index:1">
              <tr class="fw-bold text-gray-600 text-uppercase fs-8">
                <th class="w-30px"></th>
                <th class="min-w-300px">Rekening · Uraian</th>
                <th class="text-end">Pagu DPA</th>
                <th class="text-end">Realisasi</th>
                <th class="text-end">Outstanding</th>
                <th class="text-end">Sisa Pagu</th>
                <th class="text-end">Sisa SPD</th>
                <th class="text-end" data-prd="judul-batas">Tersedia</th>
              </tr>
            </thead>
            <tbody data-prd="isi"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer flex-stack">
        <div class="text-muted fs-7">
          <span data-prd="jumlah">0</span> rincian dipilih. Realisasi: LS = SP2D terbit, UP/GU/TU = SPJ disahkan.
          Outstanding: SPP LS belum SP2D & SPJ belum disahkan.
        </div>
        <div>
          <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" data-prd="pilih">Pilih</button>
        </div>
      </div>
    </div>
  </div>
</div>

@once
  @push('scripts')
    <script src="{{ asset('assets/js/shared/pilih-rincian-dpa.js') }}"></script>
  @endpush
@endonce
