{{-- Info di atas Daftar SPP (SppController::tampilan()). --}}
<div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-6 text-gray-700" id="spp_info">
  <div><span class="text-muted">Jadwal DPA aktif:</span>
    @if ($jadwal)
      <strong>{{ $jadwal->nama_jadwal }}</strong>
    @else
      <strong class="text-danger">belum ada</strong> <span class="fs-7">(SPP dibuat atas DPA aktif)</span>
    @endif
  </div>
  <div class="text-muted fs-7 align-self-center">
    Langkah: buat header (Tambah) → buka rincian → isi rincian dari DPA (TU/LS) & potongan pajak (LS) → ajukan ke PPK-SKPD.
    UP: nilai ≤ besaran UP · GU: mengikuti SPJ disahkan · TU/LS: dibatasi sisa pagu & sisa SPD.
  </div>
</div>
