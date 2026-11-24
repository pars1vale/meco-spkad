@extends('layouts.master')

@section('content')
  <div id="kt_app_toolbar" class="app-toolbar py-3 py-lg-6">
    <div id="kt_app_toolbar_container" class="app-container container-fluid d-flex align-items-stretch">
      <div class="app-toolbar-wrapper d-flex flex-stack flex-wrap gap-4 w-100">
        <div class="page-title d-flex flex-column justify-content-center gap-1 me-3">
          <h1 class="page-heading text-dark fw-bold fs-3 m-0">Edit Tahun Anggaran</h1>
          <ul class="breadcrumb breadcrumb-separatorless fw-semibold fs-7 my-0">
            <li class="breadcrumb-item text-muted">
              <a href="{{ route('rkpd.tahun-anggaran.index') }}" class="text-muted text-hover-primary">Tahun Anggaran</a>
            </li>
            <li class="breadcrumb-item">
              <span class="bullet bg-gray-400 w-5px h-2px"></span>
            </li>
            <li class="breadcrumb-item text-muted">Edit</li>
          </ul>
        </div>
      </div>
    </div>
  </div>

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">
      <div class="card">
        <div class="card-body">
          <form action="{{ route('rkpd.tahun-anggaran.update', $tahunAnggaran->id) }}" method="POST">
            @csrf
            @method('PUT')

            <!-- Tahun -->
            <div class="fv-row mb-7">
              <label class="required fs-6 fw-semibold mb-2">Tahun</label>
              <input type="number"
                     class="form-control form-control-solid @error('tahun') is-invalid @enderror"
                     name="tahun"
                     value="{{ old('tahun', $tahunAnggaran->tahun) }}"
                     min="1901" max="2155"
                     required />
              @error('tahun')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <!-- Status Aktif -->
            <div class="fv-row mb-7">
              <div class="form-check form-switch form-check-custom form-check-solid">
                <input class="form-check-input" type="checkbox" name="active" value="1" id="edit_active"
                       {{ old('active', $tahunAnggaran->active) ? 'checked' : '' }} />
                <label class="form-check-label fw-semibold ms-3" for="edit_active">Tahun aktif</label>
              </div>
              <div class="form-text">Jika diaktifkan, tahun aktif lainnya otomatis dinonaktifkan.</div>
            </div>

            <!-- Actions -->
            <div class="d-flex justify-content-end">
              <a href="{{ route('rkpd.tahun-anggaran.index') }}" class="btn btn-light me-3">Batal</a>
              <button type="submit" class="btn btn-primary">Update</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
@endsection