{{-- Info jadwal DPA aktif & kebijakan SPD di atas Daftar SPD (SpdController::tampilan()). --}}
<div class="notice d-flex flex-wrap gap-6 bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-6 text-gray-700" id="spd_info">
  <div><span class="text-muted">Jadwal DPA aktif:</span>
    @if ($jadwal)
      <strong>{{ $jadwal->nama_jadwal }}</strong>
    @else
      <strong class="text-danger">belum ada</strong> <span class="fs-7">(tetapkan di Penjadwalan → Jadwal setelah DPA disahkan)</span>
    @endif
  </div>
  <div><span class="text-muted">Kebijakan SPD:</span>
    @if ($kebijakan)
      <strong>per {{ strtolower($kebijakan->periodeSpd->nama_periode_spd) }}</strong>, rincian diisi per <strong>{{ strtolower($level) }}</strong>
    @else
      <strong class="text-danger">belum diatur</strong> <span class="fs-7">(menu SPD → Kebijakan SPD)</span>
    @endif
  </div>
  <div class="text-muted fs-7 align-self-center">Batas: SPD kumulatif ≤ anggaran kas kumulatif s.d. akhir periode ≤ anggaran DPA. Anggaran kas = AKPD tervalidasi BUD, atau RAK penetapan bila AKPD SKPD belum divalidasi.</div>
</div>
