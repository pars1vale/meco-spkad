{{-- Atur permission satu role. Dirender oleh App\Http\Controllers\Pengaturan\RoleController::permission(). --}}
@extends('layouts.master')

@section('content')
  <x-toolbar title="Permission: {{ $nama }}"
    :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'Pengaturan'], ['label' => 'Role & Permission', 'url' => route('pengaturan.role.index')], ['label' => $nama]]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">
      <form id="rp_form" data-url="{{ route('pengaturan.role.permission.simpan', $role->id) }}" onsubmit="return false">
        <div class="card mb-6">
          <div class="card-header border-0 pt-6">
            <div class="card-title flex-wrap">
              <div class="d-flex align-items-center position-relative my-1 me-5">
                <i class="ki-outline ki-magnifier fs-3 position-absolute ms-4"></i>
                <input type="text" id="rp_cari" class="form-control form-control-solid w-250px ps-12" placeholder="Cari permission">
              </div>
              <span class="badge badge-light-primary fs-6 my-1"><span id="rp_jumlah">{{ count($dimiliki) }}</span>&nbsp;dipilih</span>
            </div>
            <div class="card-toolbar">
              <a href="{{ route('pengaturan.role.index') }}" class="btn btn-light me-3">Kembali</a>
              <button type="button" class="btn btn-primary" id="rp_simpan">
                <span class="indicator-label">Simpan</span>
                <span class="indicator-progress">Menyimpan... <span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
              </button>
            </div>
          </div>
          @if ($sistem)
            <div class="card-body pt-0">
              <div class="notice d-flex bg-light-warning rounded border-warning border border-dashed p-4">
                <i class="ki-outline ki-information fs-2tx text-warning me-4"></i>
                <div class="fs-6 text-gray-700">
                  Ini role sistem. Perubahan berlaku segera, tetapi menjalankan ulang <code>RolePermissionSeeder</code>
                  mengembalikan permission-nya ke matriks di <code>docs/RENCANA_MENU_FITUR_ROLE.md</code> §6.
                </div>
              </div>
            </div>
          @endif
        </div>

        <div class="row g-6">
          @foreach ($kelompok as $grup => $daftar)
            <div class="col-md-6 col-xl-4" data-grup="{{ $grup }}">
              <div class="card h-100">
                <div class="card-header min-h-50px">
                  <label class="card-title form-check form-check-sm form-check-custom form-check-solid">
                    <input class="form-check-input rp-grup" type="checkbox" />
                    <span class="form-check-label fw-bold text-gray-800 fs-6">{{ $grup }}</span>
                  </label>
                </div>
                <div class="card-body py-4">
                  @foreach ($daftar as $p)
                    <label class="form-check form-check-sm form-check-custom form-check-solid mb-3" data-nama="{{ $p->name }}">
                      <input class="form-check-input rp-izin" type="checkbox" name="permissions[]" value="{{ $p->name }}"
                        @checked(in_array($p->name, $dimiliki, true)) />
                      <span class="form-check-label text-gray-700">{{ $p->name }}</span>
                    </label>
                  @endforeach
                </div>
              </div>
            </div>
          @endforeach
        </div>
      </form>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      const form = document.getElementById('rp_form');
      const izin = () => Array.from(form.querySelectorAll('.rp-izin'));

      function segarkan() {
        form.querySelectorAll('[data-grup]').forEach((g) => {
          const kotak = Array.from(g.querySelectorAll('.rp-izin'));
          const n = kotak.filter((k) => k.checked).length;
          const induk = g.querySelector('.rp-grup');
          induk.checked = n === kotak.length;
          induk.indeterminate = n > 0 && n < kotak.length;
        });
        document.getElementById('rp_jumlah').textContent = izin().filter((k) => k.checked).length;
      }

      form.addEventListener('change', (e) => {
        if (e.target.classList.contains('rp-grup')) {
          e.target.closest('[data-grup]').querySelectorAll('.rp-izin').forEach((k) => { k.checked = e.target.checked; });
        }
        segarkan();
      });

      document.getElementById('rp_cari').addEventListener('input', function () {
        const kata = this.value.trim().toLowerCase();
        form.querySelectorAll('[data-grup]').forEach((g) => {
          let tampil = 0;
          g.querySelectorAll('[data-nama]').forEach((l) => {
            const cocok = !kata || l.dataset.nama.includes(kata) || g.dataset.grup.includes(kata);
            l.classList.toggle('d-none', !cocok);
            tampil += cocok ? 1 : 0;
          });
          g.classList.toggle('d-none', tampil === 0);
        });
      });

      document.getElementById('rp_simpan').addEventListener('click', async function () {
        this.setAttribute('data-kt-indicator', 'on');
        this.disabled = true;
        try {
          const res = await fetch(form.dataset.url, {
            method: 'PUT',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({ permissions: izin().filter((k) => k.checked).map((k) => k.value) }),
          });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
        } finally {
          this.removeAttribute('data-kt-indicator');
          this.disabled = false;
        }
      });

      segarkan();
    })();
  </script>
@endpush
