{{-- Info di atas Daftar STS (StsController::tampilan()). --}}
<div class="notice bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-7 text-gray-700" id="sts_info">
  @if ($kelompok === 'pendapatan')
    Langkah: buat header (Tambah: unit, tanggal setor, RKUD tujuan) → buka rincian → pilih TBP terbit yang disetor → ajukan ke BUD.
    Kuasa BUD menerima STS setelah setoran tampak di rekening koran RKUD; saat itulah pendapatan diakui sebagai realisasi.
  @else
    Langkah: buat header (Tambah: unit, jenis, tanggal setor, RKUD tujuan) → buka rincian → isi nilai setoran → ajukan ke BUD.
    Sisa UP/TU mengurangi kas bendahara; contra pos mengurangi realisasi belanja rincian DPA setelah STS diterima BUD.
  @endif
</div>
