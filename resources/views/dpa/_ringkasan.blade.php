{{-- Ringkasan DPA per jadwal dikunci: cek DPA = APBD + jumlah status. Disisipkan di atas tabel Daftar DPA (DpaController::tampilan()). --}}
@php
  $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp

@if ($ringkasan->isEmpty())
  <div class="notice d-flex bg-light-warning rounded border-warning border border-dashed p-5 mb-6" id="dpa_tanpa_jadwal">
    <i class="ki-outline ki-information-5 fs-2tx text-warning me-4"></i>
    <div class="fs-6 text-gray-700">Belum ada jadwal APBD yang dikunci pada TA ini. DPA dibentuk setelah anggaran ditetapkan dan dikunci di menu
      <strong>Penganggaran → Penetapan Anggaran</strong>.</div>
  </div>
@else
  <div class="row g-6 mb-6">
    @foreach ($ringkasan as $r)
      @php
        $j = $r['jadwal'];
        $belum = array_sum(array_column($r['cek'], 'belum'));
        $selisih = collect($r['cek'])->contains(fn ($c) => bccomp($c['selisih'], '0', 2) !== 0);
        $jumlah = array_sum($r['status']);
        $sah = ($r['status']['disahkan_bud'] ?? 0) + ($r['status']['dikunci'] ?? 0);
      @endphp
      <div class="col-xxl-6">
        <div class="card h-100" data-dpa-jadwal="{{ $j->id }}">
          <div class="card-header min-h-50px">
            <h3 class="card-title fs-5 fw-bold">{{ $j->nama_jadwal }}
              @if ($j->is_dpa_aktif)<span class="badge badge-light-success ms-3">DPA aktif</span>@endif
            </h3>
            <div class="card-toolbar">
              @if ($jumlah === 0)
                <span class="badge badge-light-warning">DPA belum dibentuk</span>
              @elseif ($belum === 0 && ! $selisih)
                <span class="badge badge-light-success" data-cek="cocok">DPA = APBD</span>
              @else
                <span class="badge badge-light-danger" data-cek="selisih">DPA ≠ APBD</span>
              @endif
            </div>
          </div>
          <div class="card-body pt-2">
            <table class="table align-middle table-row-dashed fs-7 gy-2 mb-3">
              <thead><tr class="text-gray-500 fw-bold text-uppercase"><th>Jenis</th><th class="text-end">APBD</th><th class="text-end">DPA</th><th class="text-end">Selisih</th><th class="text-end">Belum ber-DPA</th></tr></thead>
              <tbody>
                @foreach ($jenis as $k => $label)
                  @php $c = $r['cek'][$k]; @endphp
                  <tr>
                    <td>{{ $label }}</td>
                    <td class="text-end">{{ $rp($c['apbd']) }}</td>
                    <td class="text-end">{{ $rp($c['dpa']) }}</td>
                    <td class="text-end {{ bccomp($c['selisih'], '0', 2) !== 0 ? 'text-danger fw-bold' : 'text-muted' }}">{{ $rp($c['selisih']) }}</td>
                    <td class="text-end {{ $c['belum'] ? 'text-danger fw-bold' : 'text-muted' }}">{{ $c['belum'] }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
            <div class="d-flex flex-wrap gap-2 fs-7">
              <span class="text-muted me-1">{{ $jumlah }} DPA, {{ $sah }} sah:</span>
              @foreach ($labelStatus as $k => $label)
                @if ($r['status'][$k] ?? 0)
                  <span class="badge badge-light">{{ $label }} {{ $r['status'][$k] }}</span>
                @endif
              @endforeach
            </div>
            @if ($belum && $bolehBentuk)
              <div class="text-muted fs-7 mt-2">Gunakan tombol <strong>Bentuk DPA</strong> di atas tabel untuk membentuk DPA yang belum ada.</div>
            @endif
          </div>
        </div>
      </div>
    @endforeach
  </div>
@endif
