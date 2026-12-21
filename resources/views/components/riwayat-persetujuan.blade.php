{{--
  Riwayat persetujuan dokumen (approval_log). Pakai:
    <x-riwayat-persetujuan :logs="$m->approvalLogs" />
  Muat relasi approvalLogs.pegawai.pegawaiProfil terlebih dahulu. Penolakan ditandai merah beserta alasannya.
  Langkah yang melewati kontrol intern (bypass super-admin) diberi lencana merah "Kontrol dilewati admin".
--}}
@props(['logs', 'judul' => 'Riwayat Persetujuan'])

@php
  $langkah = ['ajukan' => 'Diajukan', 'verifikasi' => 'Diverifikasi TAPD', 'validasi' => 'Divalidasi', 'tolak' => 'Ditolak',
    'tetapkan' => 'Ditetapkan', 'kunci' => 'Dikunci', 'kembalikan' => 'Dikembalikan', 'batal' => 'Dibatalkan', 'sahkan' => 'Disahkan BUD', 'otorisasi' => 'Diotorisasi BUD'];
  $status = \App\Services\Penganggaran\RenjaService::STATUS + \App\Services\Dpa\DpaService::STATUS + \App\Services\Spd\SpdService::STATUS;
  $merah = ['tolak', 'kembalikan', 'batal'];
@endphp

<div {{ $attributes->merge(['class' => 'card mb-6']) }}>
  <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">{{ $judul }}</h3></div>
  <div class="card-body pt-2">
    @forelse ($logs as $log)
      <div class="d-flex border-bottom border-bottom-dashed py-3" data-riwayat="{{ $log->langkah }}">
        <div class="flex-grow-1">
          <div class="fw-bold {{ in_array($log->langkah, $merah, true) ? 'text-danger' : 'text-gray-800' }}">{{ $langkah[$log->langkah] ?? ucfirst($log->langkah) }}
            <span class="text-muted fw-normal fs-7">{{ $status[$log->status_dari] ?? ($log->status_dari ?? '-') }} → {{ $status[$log->status_ke] ?? $log->status_ke }}</span></div>
          <div class="text-muted fs-7">{{ $log->pegawai?->pegawaiProfil?->nama ?? ($log->id_user ? 'Akun '.$log->user?->username : '') }}</div>
          @if ($log->kontrol_dilewati)
            <div class="mt-1"><span class="badge badge-light-danger fs-8" data-bypass="{{ $log->kontrol_dilewati }}" title="Aksi super-admin dengan bypass kontrol (ADMIN_BYPASS_KONTROL)">Kontrol dilewati admin: {{ implode(', ', $log->daftarDilewati()) }}</span></div>
          @endif
          @if ($log->catatan)<div class="fs-7 text-gray-700 mt-1 text-break">{{ $log->catatan }}</div>@endif
        </div>
        <div class="text-muted fs-7 text-nowrap ms-3">{{ \Illuminate\Support\Carbon::parse($log->waktu)->format('d-m-Y H:i') }}</div>
      </div>
    @empty
      <div class="text-muted fs-6">Belum ada riwayat.</div>
    @endforelse
  </div>
</div>
