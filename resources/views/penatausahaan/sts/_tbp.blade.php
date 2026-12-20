{{-- Rincian STS pendapatan: TBP yang disetor (+ pilih TBP siap setor saat boleh diubah). Bagian dari sts/rincian. --}}
<div class="card mb-6">
  <div class="card-header min-h-50px">
    <h3 class="card-title fs-5 fw-bold">TBP yang Disetor</h3>
    @if ($bolehUbah)
      <div class="card-toolbar"><button type="button" class="btn btn-primary btn-sm" id="sts_simpan_tbp"><i class="ki-outline ki-check fs-4"></i> Simpan pilihan TBP</button></div>
    @endif
  </div>
  <div class="card-body pt-2 table-responsive">
    <table class="table align-middle table-row-dashed fs-7 gy-2 mb-0" id="sts_tbp">
      <thead>
        <tr class="text-gray-500 fw-bold text-uppercase">
          @if ($bolehUbah)<th class="w-40px"></th>@endif
          <th>Nomor TBP</th><th>Tanggal</th><th>Penyetor</th><th>Cara</th><th>Rekening</th><th class="text-end">Nilai</th>
        </tr>
      </thead>
      <tbody>
        @php($terpilih = $tbpDisetor->pluck('tbp.id')->all())
        @php($daftar = $bolehUbah ? $tbpSiap : $tbpDisetor->pluck('tbp'))
        @forelse ($daftar as $t)
          @php($baris = $tbpDisetor->firstWhere('tbp.id', $t->id))
          <tr>
            @if ($bolehUbah)
              <td><input type="checkbox" class="form-check-input sts-tbp" value="{{ $t->id }}" data-nilai="{{ $t->total }}" @checked(in_array($t->id, $terpilih, true))></td>
            @endif
            <td>@can('tbp.view')<a href="{{ route('penatausahaan.tbp.rincian', $t->id) }}">{{ $t->nomor_tbp }}</a>@else{{ $t->nomor_tbp }}@endcan</td>
            <td>{{ $t->tanggal_tbp->format('d-m-Y') }}</td>
            <td>{{ $t->nama_penyetor }}</td>
            <td>{{ $caraTbp[$t->cara_bayar] ?? $t->cara_bayar }}</td>
            <td class="fs-8 text-gray-700">
              @if ($baris)
                @foreach ($baris['rincian'] as $r)<div>{{ $r->akun?->kode_akun }} {{ $r->akun?->nama_akun }}: {{ number_format((float) $r->nilai, 2, ',', '.') }}</div>@endforeach
              @else
                <span class="text-muted">{{ $t->uraian }}</span>
              @endif
            </td>
            <td class="text-end">{{ number_format((float) $t->total, 2, ',', '.') }}</td>
          </tr>
        @empty
          <tr><td colspan="7" class="text-muted">{{ $bolehUbah ? 'Tidak ada TBP terbit yang belum disetor untuk unit ini.' : 'Belum ada TBP.' }}</td></tr>
        @endforelse
      </tbody>
      @if ($bolehUbah)
        <tfoot><tr class="fw-bold fs-6"><td colspan="6">Total TBP dipilih</td><td class="text-end" data-total="tbp-pilih"></td></tr></tfoot>
      @endif
    </table>
    @if ($bolehUbah)
      <div class="text-muted fs-8 mt-2">Hanya TBP terbit unit ini yang belum masuk STS lain. TBP bertanggal setelah tanggal STS tidak dapat disimpan.</div>
    @endif
  </div>
</div>

@if ($bolehUbah)
  @push('scripts')
    <script>
      (function () {
        const fmt = (v) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
        const hitung = () => { document.querySelector('[data-total="tbp-pilih"]').textContent = fmt([...document.querySelectorAll('.sts-tbp:checked')].reduce((t, c) => t + Number(c.dataset.nilai), 0)); };
        $(document).on('change', '.sts-tbp', hitung);
        $('#sts_simpan_tbp').on('click', async function () {
          this.disabled = true;
          try {
            const res = await StsHalaman.kirim({{ Js::from(route('penatausahaan.sts.tbp.simpan', $m->id)) }}, 'PUT',
              { tbp: [...document.querySelectorAll('.sts-tbp:checked')].map((c) => Number(c.value)) });
            toastr.success(res.message, 'BERHASIL');
            setTimeout(() => window.location.reload(), 700);
          } catch (e) { toastr.error(e.message, 'GAGAL'); this.disabled = false; }
        });
        hitung();
      })();
    </script>
  @endpush
@endif
