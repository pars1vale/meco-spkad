{{-- Kartu ringkas dashboard: $judul, $nilai, $warna, $ikon, $ket? --}}
<div class="card h-100">
  <div class="card-body d-flex align-items-center py-4 px-6">
    <div class="symbol symbol-50px me-4 flex-shrink-0">
      <span class="symbol-label bg-light-{{ $warna }}"><i class="ki-outline {{ $ikon }} fs-2x text-{{ $warna }}"></i></span>
    </div>
    <div class="d-flex flex-column">
      <span class="text-gray-500 fw-semibold fs-7 mb-1">{{ $judul }}</span>
      <span class="text-gray-800 fw-bold fs-6">{{ $nilai }}</span>
      @if (! empty($ket))<span class="text-gray-500 fw-semibold fs-8">{{ $ket }}</span>@endif
    </div>
  </div>
</div>
