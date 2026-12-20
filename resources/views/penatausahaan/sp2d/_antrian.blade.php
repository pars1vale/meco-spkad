{{-- F07 Antrian SPM di atas Daftar SP2D (Sp2dController::tampilan()). $menunggu null = tidak berhak terima/tolak; $antrian null = tidak berhak menerbitkan. --}}
@php($rp = fn ($v) => number_format((float) $v, 2, ',', '.'))
@php($jenisTeks = \App\Services\Penatausahaan\SppService::JENIS)

<div class="notice bg-light-primary rounded border-primary border border-dashed p-5 mb-6 fs-7 text-gray-700" id="sp2d_info">
  Alur: PA/KPA mengirim SPM → <strong>BUD/Kuasa BUD menerima</strong> (atau menolak beralasan) →
  <strong>Kuasa BUD menerbitkan SP2D</strong> (RKUD sumber dana, nomor resmi; dibayar ke pihak ketiga untuk LS atau rekening bendahara untuk UP/GU/TU) →
  <strong>dicairkan</strong> (tanggal & no. referensi bank). SP2D yang dibatalkan mengembalikan nilainya ke sisa pagu dan SPM-nya ke antrian.
</div>

@if ($menunggu !== null)
  <div class="card mb-6" id="sp2d_menunggu">
    <div class="card-header min-h-50px">
      <h3 class="card-title fs-5 fw-bold">SPM menunggu BUD <span class="badge badge-light-info ms-2">{{ $menunggu->count() }}</span></h3>
    </div>
    <div class="card-body pt-2 table-responsive">
      @if ($menunggu->isEmpty())
        <div class="text-muted">Tidak ada SPM yang menunggu diterima BUD.</div>
      @else
        <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0">
          <thead>
            <tr class="text-gray-500 fw-bold text-uppercase">
              <th>Nomor SPM</th><th>Tanggal</th><th>Jenis</th><th>Unit</th><th>Uraian · Penerima</th>
              <th class="text-end">Bruto</th><th class="text-end">Netto</th><th class="w-175px"></th>
            </tr>
          </thead>
          <tbody>
            @foreach ($menunggu as $s)
              <tr>
                <td class="fw-semibold"><a href="{{ route('penatausahaan.spm.rincian', $s->id) }}">{{ $s->nomor_spm }}</a></td>
                <td>{{ $s->tanggal_spm->format('d-m-Y') }}</td>
                <td>{{ $jenisTeks[$s->jenis] ?? $s->jenis }}</td>
                <td>{{ $s->unit->kode_unit }} {{ $s->unit->nama_unit }}</td>
                <td>{{ $s->spp->uraian }}@if ($s->spp->pihakKetiga) · {{ $s->spp->pihakKetiga->nama }}@endif</td>
                <td class="text-end">{{ $rp($s->nilai_spm) }}</td>
                <td class="text-end">{{ $rp($s->nilai_bersih) }}</td>
                <td class="text-end text-nowrap">
                  <button type="button" class="btn btn-sm btn-light-success sp2d-spm" data-url="{{ route('penatausahaan.spm.aksi', [$s->id, 'terima']) }}"
                    data-nomor="{{ $s->nomor_spm }}" data-aksi="terima">Terima</button>
                  <button type="button" class="btn btn-sm btn-light-warning sp2d-spm" data-url="{{ route('penatausahaan.spm.aksi', [$s->id, 'tolak']) }}"
                    data-nomor="{{ $s->nomor_spm }}" data-aksi="tolak">Tolak</button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endif

@if ($antrian !== null)
  <div class="card mb-6" id="sp2d_antrian">
    <div class="card-header min-h-50px">
      <h3 class="card-title fs-5 fw-bold">SPM siap SP2D <span class="badge badge-light-primary ms-2">{{ $antrian->count() }}</span></h3>
    </div>
    <div class="card-body pt-2 table-responsive">
      @if ($antrian->isEmpty())
        <div class="text-muted">Tidak ada SPM diterima yang menunggu SP2D.</div>
      @else
        <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0">
          <thead>
            <tr class="text-gray-500 fw-bold text-uppercase">
              <th>Nomor SPM</th><th>Tanggal</th><th>Jenis</th><th>Unit</th><th>Dibayar ke</th>
              <th class="text-end">Bruto</th><th class="text-end">Netto</th><th class="w-175px"></th>
            </tr>
          </thead>
          <tbody>
            @foreach ($antrian as $s)
              <tr>
                <td class="fw-semibold"><a href="{{ route('penatausahaan.spm.rincian', $s->id) }}">{{ $s->nomor_spm }}</a></td>
                <td>{{ $s->tanggal_spm->format('d-m-Y') }}</td>
                <td>{{ $jenisTeks[$s->jenis] ?? $s->jenis }}</td>
                <td>{{ $s->unit->kode_unit }} {{ $s->unit->nama_unit }}</td>
                <td>{{ $s->spp->pihakKetiga?->nama ?? ($s->spp->rekeningSkpd ? 'Rek. bendahara '.$s->spp->rekeningSkpd->no_rekening : '—') }}</td>
                <td class="text-end">{{ $rp($s->nilai_spm) }}</td>
                <td class="text-end">{{ $rp($s->nilai_bersih) }}</td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-light-primary sp2d-terbitkan" data-spm="{{ $s->id }}" data-nomor="{{ $s->nomor_spm }}"
                    data-tanggal="{{ max($s->tanggal_spm->toDateString(), now()->toDateString()) }}">
                    <i class="ki-outline ki-send fs-4"></i> Terbitkan SP2D</button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endif

@if ($menunggu !== null || $antrian !== null)
  @push('scripts')
    <script>
      (function () {
        const csrf = {{ Js::from(csrf_token()) }};
        const rkud = {{ Js::from($rkud) }};
        const esc = (v) => $('<div>').text(v ?? '').html();
        const swal = { showCancelButton: true, cancelButtonText: 'Batal', buttonsStyling: false,
          customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-active-light', input: 'form-control' } };

        async function kirim(tombol, url, body, sesudah) {
          tombol.disabled = true;
          const res = await fetch(url, { method: 'POST', body: JSON.stringify(body),
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
          const json = await res.json().catch(() => ({}));
          if (!res.ok) {
            toastr.error(json.errors ? Object.values(json.errors)[0][0] : (json.message || `Terjadi kesalahan (${res.status}).`), 'GAGAL');
            tombol.disabled = false;
            return;
          }
          sesudah(json);
        }

        $(document).on('click', '.sp2d-spm', async function () {
          const d = this.dataset;
          const tolak = d.aksi === 'tolak';
          const r = await Swal.fire({ ...swal, icon: tolak ? 'warning' : 'question',
            title: (tolak ? 'Tolak' : 'Terima') + ' SPM?', html: `SPM <strong>${esc(d.nomor)}</strong>`,
            confirmButtonText: tolak ? 'Tolak' : 'Terima',
            input: tolak ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
            inputValidator: tolak ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined });
          if (r.isConfirmed) kirim(this, d.url, tolak ? { alasan: r.value } : {}, (j) => { toastr.success(j.message, 'BERHASIL'); setTimeout(() => location.reload(), 600); });
        });

        $(document).on('click', '.sp2d-terbitkan', async function () {
          const d = this.dataset;
          const opsi = Object.entries(rkud).map(([id, t]) => `<option value="${esc(id)}">${esc(t)}</option>`).join('');
          const r = await Swal.fire({ ...swal, icon: 'question', title: 'Terbitkan SP2D?', confirmButtonText: 'Terbitkan',
            html: `SP2D atas SPM <strong>${esc(d.nomor)}</strong>. Nomor resmi diberikan saat diterbitkan.`
              + `<div class="text-start mt-4"><label class="form-label required fs-7">Tanggal SP2D</label><input type="date" class="form-control form-control-sm" id="sp2d_tgl" value="${esc(d.tanggal)}"></div>`
              + `<div class="text-start mt-4"><label class="form-label required fs-7">RKUD (sumber dana)</label><select class="form-select form-select-sm" id="sp2d_rkud"><option value="">— pilih —</option>${opsi}</select></div>`,
            preConfirm: () => {
              const tanggal = $('#sp2d_tgl').val(); const idRkud = $('#sp2d_rkud').val();
              if (!tanggal || !idRkud) { Swal.showValidationMessage('Tanggal SP2D dan RKUD wajib diisi.'); return false; }
              return { id_spm: d.spm, tanggal_sp2d: tanggal, id_rkud: idRkud };
            } });
          if (r.isConfirmed) kirim(this, {{ Js::from(route('penatausahaan.sp2d.store')) }}, r.value,
            (j) => { window.location.href = {{ Js::from(route('penatausahaan.sp2d.rincian', 0)) }}.replace('/0/rincian', `/${j.id}/rincian`); });
        });
      })();
    </script>
  @endpush
@endif
