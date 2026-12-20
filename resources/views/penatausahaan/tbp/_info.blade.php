{{-- Info di atas Daftar TBP (TbpController::tampilan()). --}}
<div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-6 text-gray-700" id="tbp_info">
  <div><span class="text-muted">Jadwal DPA aktif:</span>
    @if ($jadwal)
      <strong>{{ $jadwal->nama_jadwal }}</strong>
    @else
      <strong class="text-danger">belum ada</strong> <span class="fs-7">(TBP dicatat atas DPA pendapatan aktif)</span>
    @endif
  </div>
  <div class="text-muted fs-7 align-self-center">
    Langkah: buat header (Tambah: unit, tanggal diterima, penyetor) → buka rincian → isi nilai per rekening pendapatan DPA → terbitkan.
    TBP terbit lalu disetor ke RKUD lewat STS; realisasi pendapatan diakui saat STS diterima BUD.
  </div>
</div>
