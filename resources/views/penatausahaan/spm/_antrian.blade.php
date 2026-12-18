{{-- F05 Antrian SPP siap SPM, di atas Daftar SPM (SpmController::tampilan()). $antrian null = user tidak berhak menyiapkan SPM. --}}
@php($rp = fn ($v) => number_format((float) $v, 2, ',', '.'))

<div class="notice bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-7 text-gray-700" id="spm_info">
  Alur: SPP disetujui PPK-SKPD → <strong>PPK-SKPD menyiapkan SPM</strong> (nilai & potongan disalin dari SPP) →
  <strong>PA/KPA memeriksa, menandatangani & mengirim ke BUD</strong> (atau mengembalikan ke PPK-SKPD) → BUD menerima & menerbitkan SP2D.
  SPM yang dibatalkan mengembalikan SPP-nya ke antrian.
</div>

@if ($antrian !== null)
  <div class="card mb-6" id="spm_antrian">
    <div class="card-header min-h-50px">
      <h3 class="card-title fs-5 fw-bold">SPP siap SPM <span class="badge badge-light-primary ms-2">{{ $antrian->count() }}</span></h3>
    </div>
    <div class="card-body pt-2 table-responsive">
      @if ($antrian->isEmpty())
        <div class="text-muted">Tidak ada SPP disetujui yang menunggu SPM.</div>
      @else
        <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0">
          <thead>
            <tr class="text-gray-500 fw-bold text-uppercase">
              <th>Nomor SPP</th><th>Tanggal</th><th>Jenis</th><th>Unit</th><th>Uraian · Penerima</th>
              <th class="text-end">Nilai</th><th class="text-end">Potongan</th><th class="w-125px"></th>
            </tr>
          </thead>
          <tbody>
            @foreach ($antrian as $s)
              <tr>
                <td class="fw-semibold"><a href="{{ route('penatausahaan.spp.rincian', $s->id) }}">{{ $s->nomor_spp }}</a></td>
                <td>{{ $s->tanggal_spp->format('d-m-Y') }}</td>
                <td>{{ \App\Services\Penatausahaan\SppService::JENIS[$s->jenis] ?? $s->jenis }}</td>
                <td>{{ $s->unit->kode_unit }} {{ $s->unit->nama_unit }}</td>
                <td>{{ $s->uraian }}@if ($s->pihakKetiga) · {{ $s->pihakKetiga->nama }}@endif</td>
                <td class="text-end">{{ $rp($s->nilai_spp) }}</td>
                <td class="text-end">{{ $rp($s->total_potongan ?? 0) }}</td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-light-primary spm-siapkan" data-spp="{{ $s->id }}" data-nomor="{{ $s->nomor_spp }}"
                    data-tanggal="{{ max($s->tanggal_spp->toDateString(), now()->toDateString()) }}">
                    <i class="ki-outline ki-plus fs-4"></i> Siapkan SPM</button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>

  @push('scripts')
    <script>
      $(document).on('click', '.spm-siapkan', async function () {
        const d = this.dataset;
        const r = await Swal.fire({
          title: 'Siapkan SPM?', html: `SPM atas SPP <strong>${$('<div>').text(d.nomor).html()}</strong>. Tanggal SPM:`,
          input: 'date', inputValue: d.tanggal, inputValidator: (v) => (!v ? 'Tanggal SPM wajib diisi.' : undefined),
          showCancelButton: true, confirmButtonText: 'Siapkan', cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light' },
        });
        if (!r.isConfirmed) return;
        this.disabled = true;
        const res = await fetch({{ Js::from(route('penatausahaan.spm.store')) }}, {
          method: 'POST', body: JSON.stringify({ id_spp: d.spp, tanggal_spm: r.value }),
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': {{ Js::from(csrf_token()) }} },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
          toastr.error(json.errors ? Object.values(json.errors)[0][0] : (json.message || `Terjadi kesalahan (${res.status}).`), 'GAGAL');
          this.disabled = false;
          return;
        }
        window.location.href = {{ Js::from(route('penatausahaan.spm.rincian', 0)) }}.replace('/0/rincian', `/${json.id}/rincian`);
      });
    </script>
  @endpush
@endif
