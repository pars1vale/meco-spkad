@extends('layouts.master')

@section('content')
  <div id="kt_app_toolbar" class="app-toolbar py-3 py-lg-6">
    <div id="kt_app_toolbar_container" class="app-container container-fluid d-flex align-items-stretch">
      <div class="app-toolbar-wrapper d-flex flex-stack flex-wrap gap-4 w-100">
        <div class="page-title d-flex flex-column justify-content-center gap-1 me-3">
          <h1 class="page-heading text-dark fw-bold fs-3 m-0">Edit Tahap</h1>
          <ul class="breadcrumb breadcrumb-separatorless fw-semibold fs-7 my-0">
            <li class="breadcrumb-item text-muted">
              <a href="{{ route('rkpd.tahap.index') }}" class="text-muted text-hover-primary">Tahap</a>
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
          <form action="{{ route('rkpd.tahap.update', $tahap->id) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="fv-row mb-7">
              <label class="required fs-6 fw-semibold mb-2">Nama Tahap</label>
              <input type="text"
                     class="form-control form-control-solid @error('nama_tahap') is-invalid @enderror"
                     name="nama_tahap"
                     value="{{ old('nama_tahap', $tahap->nama_tahap) }}"
                     maxlength="255" required />
              @error('nama_tahap')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div class="fv-row mb-7">
              <label class="required fs-6 fw-semibold mb-2">Modul</label>
              <select name="modul" class="form-select form-select-solid @error('modul') is-invalid @enderror" required>
                @foreach ($modulList as $modul)
                  <option value="{{ $modul }}" {{ old('modul', $tahap->modul) == $modul ? 'selected' : '' }}>{{ $modul }}</option>
                @endforeach
              </select>
              @error('modul')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div class="fv-row mb-7">
              <label class="required fs-6 fw-semibold mb-2">Urutan</label>
              <input type="number"
                     class="form-control form-control-solid @error('urutan') is-invalid @enderror"
                     name="urutan"
                     value="{{ old('urutan', $tahap->urutan) }}"
                     min="0" required />
              @error('urutan')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div class="d-flex justify-content-end">
              <a href="{{ route('rkpd.tahap.index') }}" class="btn btn-light me-3">Batal</a>
              <button type="submit" class="btn btn-primary">Update</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
@endsection