{{-- F16 Kebijakan SPD. Dirender oleh App\Http\Controllers\Spd\KebijakanSpdController::index(). --}}
@extends('layouts.master')

@section('content')
  <x-toolbar title="Kebijakan SPD" :breadcrumbs="[['label' => 'Home', 'url' => route('home')], ['label' => 'SPD'], ['label' => 'Kebijakan SPD']]" />

  <div id="kt_app_content" class="app-content flex-column-fluid">
    <div id="kt_app_content_container" class="app-container container-fluid">
      <div class="row g-6">
        <div class="col-xl-5">
          <div class="card">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Pengaturan Kebijakan TA {{ $tahun }}</h3></div>
            <div class="card-body">
              <form id="ks_form" onsubmit="return false">
                <div class="mb-5">
                  <label class="form-label required">Periode SPD</label>
                  <select class="form-select form-select-solid" name="id_periode_spd" @disabled(! $bolehUbah || $terkunci)>
                    <option value="">- Pilih -</option>
                    @foreach ($periode as $id => $nama)
                      <option value="{{ $id }}" @selected($k?->id_periode_spd == $id)>{{ $nama }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="mb-5">
                  <label class="form-label required">Level penerbitan (level input rincian)</label>
                  <select class="form-select form-select-solid" name="id_penerbitan_spd" @disabled(! $bolehUbah || $terkunci)>
                    <option value="">- Pilih -</option>
                    @foreach ($penerbitan as $id => $nama)
                      <option value="{{ $id }}" @selected($k?->id_penerbitan_spd == $id)>{{ $nama }}</option>
                    @endforeach
                  </select>
                </div>
                @if ($terkunci)
                  <div class="notice bg-light-warning rounded border-warning border border-dashed p-4 mb-5 fs-7 text-gray-700" id="ks_terkunci">
                    Kebijakan terkunci karena TA ini sudah memiliki SPD. Batalkan semua SPD bila kebijakan harus diubah.
                  </div>
                @endif
                <div class="text-muted fs-7 mb-5">Jadwal acuan SPD selalu jadwal DPA aktif. Lampiran cetak SPD tetap dirinci sampai rekening (langkah 14c).</div>
                @if ($bolehUbah && ! $terkunci)
                  <button type="button" class="btn btn-primary" id="ks_simpan"><i class="ki-outline ki-check fs-3"></i> Simpan</button>
                @endif
              </form>
            </div>
          </div>
        </div>

        <div class="col-xl-7">
          <div class="card">
            <div class="card-header min-h-50px"><h3 class="card-title fs-5 fw-bold">Pratinjau Periode</h3></div>
            <div class="card-body pt-2">
              @if (! $k)
                <div class="text-muted">Kebijakan TA {{ $tahun }} belum diatur.</div>
              @else
                <table class="table align-middle table-row-dashed fs-6 gy-3 mb-0" id="ks_periode">
                  <thead><tr class="text-gray-500 fw-bold fs-7 text-uppercase"><th class="w-50px">Urut</th><th>Periode</th><th class="text-end">SPD sah</th></tr></thead>
                  <tbody>
                    @foreach ($daftar as $p)
                      <tr><td>{{ $p['urutan'] }}</td><td>{{ $p['teks'] }}</td><td class="text-end">{{ $sah[$p['urutan']] ?? 0 }}</td></tr>
                    @endforeach
                  </tbody>
                </table>
              @endif
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 5000 };
      $('#ks_simpan').on('click', async function () {
        const data = Object.fromEntries(new FormData(document.getElementById('ks_form')));
        this.disabled = true;
        try {
          const res = await fetch({{ Js::from(route('spd.kebijakan.simpan')) }}, {
            method: 'PUT', body: JSON.stringify(data),
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': {{ Js::from(csrf_token()) }} },
          });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(json.message || `Terjadi kesalahan (${res.status}).`);
          toastr.success(json.message, 'BERHASIL');
          setTimeout(() => window.location.reload(), 700);
        } catch (e) {
          toastr.error(e.message, 'GAGAL');
          this.disabled = false;
        }
      });
    })();
  </script>
@endpush
