{{-- Info di atas Daftar SPJ (SpjController::tampilan()). --}}
<div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-6 text-gray-700" id="spj_info">
  <div><span class="text-muted">Jadwal DPA aktif:</span>
    @if ($jadwal)
      <strong>{{ $jadwal->nama_jadwal }}</strong>
    @else
      <strong class="text-danger">belum ada</strong> <span class="fs-7">(SPJ dibuat atas DPA aktif)</span>
    @endif
  </div>
  <div class="text-muted fs-7 align-self-center">
    Langkah: buat header (Tambah: unit, jenis, periode) → buka rincian → isi bukti per rincian DPA → ajukan ke PPK-SKPD → disahkan.
    Bukti dibatasi sisa pagu dan kas bendahara (UP/GU: SP2D UP dikurangi SPJ yang belum diganti GU · TU: SP2D TU).
    SPJ UP/GU yang disahkan menjadi dasar SPP GU.
  </div>
</div>
