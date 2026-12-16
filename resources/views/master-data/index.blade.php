{{-- Halaman data master generik. Dirender oleh App\Http\Controllers\MasterData\MasterDataController::index(). --}}
@extends('layouts.master')

@section('content')
  <x-toolbar :title="$t['judul']"
    :breadcrumbs="array_merge([['label' => 'Home', 'url' => route('home')]], array_map(fn ($b) => ['label' => $b], $t['breadcrumb']))" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">
      @isset($t['sebelum'])
        @include($t['sebelum']['view'], $t['sebelum']['data'] ?? [])
      @endisset
      <div class="card">
        <div class="card-header border-0 pt-6">
          <div class="card-title flex-wrap">
            <div class="d-flex align-items-center position-relative my-1 me-3">
              <i class="ki-outline ki-magnifier fs-3 position-absolute ms-4"></i>
              <input type="text" id="md_cari" class="form-control form-control-solid w-250px ps-12" placeholder="Cari {{ $t['judul'] }}">
            </div>
            <form id="md_filter" class="d-flex flex-wrap align-items-center" onsubmit="return false">
              @foreach ($t['filter'] as $f)
                @include('master-data._field', ['f' => $f, 'awalan' => 'filter'])
              @endforeach
            </form>
          </div>

          <div class="card-toolbar">
            <div class="d-flex justify-content-end" id="md_toolbar_dasar">
              @foreach ($t['tombol'] ?? [] as $b)
                <button type="button" class="btn btn-light-primary me-3" data-md-tombol data-url="{{ $b['url'] }}"
                  data-label="{{ $b['label'] }}" data-konfirmasi="{{ $b['konfirmasi'] ?? '' }}" @if ($b['muat_ulang'] ?? false) data-muat-ulang="1" @endif>
                  <i class="ki-outline {{ $b['ikon'] ?? 'ki-setting-2' }} fs-2"></i> {{ $b['label'] }}
                </button>
              @endforeach
              @if ($izin['create'])
                <button type="button" class="btn btn-primary" id="md_tambah">
                  <i class="ki-outline ki-plus fs-2"></i> Tambah
                </button>
              @endif
            </div>
            <div class="d-flex justify-content-end align-items-center d-none" id="md_toolbar_pilih">
              <div class="fw-bold me-5"><span class="me-2" id="md_jumlah_pilih"></span>terpilih</div>
              <button type="button" class="btn btn-danger" id="md_hapus_banyak">Hapus yang terpilih</button>
            </div>
          </div>
        </div>

        <div class="card-body pt-0">
          <table id="md_tabel" class="table align-middle table-row-dashed fs-6 gy-4">
            <thead>
              <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0">
                @if ($izin['delete'])
                  <th class="w-10px pe-2">
                    <div class="form-check form-check-sm form-check-custom form-check-solid me-3">
                      <input class="form-check-input" type="checkbox" id="md_pilih_semua" />
                    </div>
                  </th>
                @endif
                @foreach ($t['kolom'] as $k)
                  <th @isset($k['lebar']) class="min-w-{{ $k['lebar'] }}" @endisset>{{ $k['judul'] }}</th>
                @endforeach
                @if ($izin['edit'] || $izin['delete'])
                  <th class="text-end min-w-100px">Aksi</th>
                @endif
              </tr>
            </thead>
            <tbody class="fw-semibold text-gray-700"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  @if ($izin['create'] || $izin['edit'])
    <div class="modal fade" id="md_modal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered {{ $t['ukuran_modal'] }}">
        <div class="modal-content">
          <form id="md_form" novalidate>
            <div class="modal-header">
              <h2 class="fw-bold" id="md_modal_judul">{{ $t['judul'] }}</h2>
              <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                <i class="ki-outline ki-cross fs-1"></i>
              </div>
            </div>
            <div class="modal-body py-8 px-lg-12">
              <div class="row">
                @foreach ($t['form'] as $f)
                  @include('master-data._field', ['f' => $f, 'awalan' => 'form'])
                @endforeach
              </div>
            </div>
            <div class="modal-footer flex-center">
              <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary" id="md_simpan">
                <span class="indicator-label">Simpan</span>
                <span class="indicator-progress">Menyimpan... <span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  @endif
@endsection

@push('scripts')
  <script>
    window.MasterData = {{ Js::from($js) }};
  </script>
  <script src="{{ asset('assets/js/shared/master-data.js') }}?v={{ filemtime(public_path('assets/js/shared/master-data.js')) }}"></script>
@endpush
