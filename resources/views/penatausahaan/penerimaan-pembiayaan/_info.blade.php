{{-- Info di atas Daftar Penerimaan Pembiayaan (PenerimaanPembiayaanController::tampilan()). --}}
<div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-6 text-gray-700" id="penerimaan_pembiayaan_info">
  <div><span class="text-muted">Jadwal DPA aktif:</span>
    @if ($jadwal)
      <strong>{{ $jadwal->nama_jadwal }}</strong>
    @else
      <strong class="text-danger">belum ada</strong> <span class="fs-7">(penerimaan pembiayaan dicatat atas DPA pembiayaan aktif)</span>
    @endif
  </div>
  <div class="text-muted fs-7 align-self-center">
    Kuasa BUD mencatat dana yang sudah masuk RKUD per rekening penerimaan pembiayaan (6.1) beserta dokumen dasarnya, lalu mengajukan;
    BUD mengesahkan (= realisasi) atau mengembalikan. SiLPA dicatat di sini setelah angkanya final (LHP BPK / Perda pertanggungjawaban).
  </div>
</div>
