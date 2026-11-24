@php
  $isOld = count(old()) > 0;
  $jadwal = $jadwal ?? null;
  $chk = fn($key, $default = false) => $isOld ? (bool) old($key) : (bool) ($jadwal?->$key ?? $default);
@endphp

<div class="row">
  <div class="col-md-6 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Tahun Anggaran</label>
    <select name="id_tahun_anggaran" class="form-select form-select-solid @error('id_tahun_anggaran') is-invalid @enderror" required>
      <option value="">-- Pilih Tahun --</option>
      @foreach ($tahunList as $t)
        <option value="{{ $t->id }}" {{ old('id_tahun_anggaran', $jadwal?->id_tahun_anggaran ?? ($t->active ? $t->id : null)) == $t->id ? 'selected' : '' }}>
          {{ $t->tahun }}{{ $t->active ? ' (Aktif)' : '' }}
        </option>
      @endforeach
    </select>
    @error('id_tahun_anggaran') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="fs-6 fw-semibold mb-2">Periode RPJMD <span class="text-muted">(opsional)</span></label>
    <select name="id_periode" class="form-select form-select-solid @error('id_periode') is-invalid @enderror">
      <option value="">-- Tanpa Periode --</option>
      @foreach ($periodeList as $p)
        <option value="{{ $p->id }}" {{ old('id_periode', $jadwal?->id_periode) == $p->id ? 'selected' : '' }}>
          {{ $p->label }}
        </option>
      @endforeach
    </select>
    @error('id_periode') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Tahap</label>
    <select name="id_tahap" id="{{ $prefix }}_id_tahap" class="form-select form-select-solid @error('id_tahap') is-invalid @enderror" required>
      <option value="">-- Pilih Tahap --</option>
      @foreach ($tahapList as $t)
        <option value="{{ $t->id }}" {{ old('id_tahap', $jadwal?->id_tahap) == $t->id ? 'selected' : '' }}>
          [{{ $t->modul }}] {{ $t->nama_tahap }}
        </option>
      @endforeach
    </select>
    @error('id_tahap') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Sub Tahap</label>
    <select name="id_sub_tahap" id="{{ $prefix }}_id_sub_tahap" class="form-select form-select-solid @error('id_sub_tahap') is-invalid @enderror" required>
      <option value="">-- Pilih Sub Tahap --</option>
      @foreach ($subTahapList as $s)
        <option value="{{ $s->id }}" data-tahap="{{ $s->id_tahap }}"
          {{ old('id_sub_tahap', $jadwal?->id_sub_tahap) == $s->id ? 'selected' : '' }}>
          {{ $s->nama_sub_tahap }}
        </option>
      @endforeach
    </select>
    @error('id_sub_tahap') <div class="invalid-feedback">{{ $message }}</div> @enderror
    <div class="form-text">Pilihan menyesuaikan tahap yang dipilih.</div>
  </div>

  <div class="col-md-12 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Nama Jadwal</label>
    <input type="text" name="nama_jadwal" class="form-control form-control-solid @error('nama_jadwal') is-invalid @enderror"
      placeholder="Contoh: Jadwal Penyusunan Renja Awal" value="{{ old('nama_jadwal', $jadwal?->nama_jadwal) }}" maxlength="255" required />
    @error('nama_jadwal') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="fs-6 fw-semibold mb-2">Metode Penyusunan <span class="text-muted">(opsional)</span></label>
    <input type="text" name="metode_penyusunan" class="form-control form-control-solid @error('metode_penyusunan') is-invalid @enderror"
      value="{{ old('metode_penyusunan', $jadwal?->metode_penyusunan) }}" maxlength="255" />
    @error('metode_penyusunan') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="fs-6 fw-semibold mb-2">Jadwal Sumber <span class="text-muted">(opsional)</span></label>
    <select name="id_jadwal_sumber" class="form-select form-select-solid @error('id_jadwal_sumber') is-invalid @enderror">
      <option value="">-- Tanpa Sumber --</option>
      @foreach ($sumberList as $j)
        <option value="{{ $j->id }}" {{ old('id_jadwal_sumber', $jadwal?->id_jadwal_sumber) == $j->id ? 'selected' : '' }}>
          {{ $j->nama_jadwal }} ({{ $j->tahunAnggaran->tahun ?? '-' }})
        </option>
      @endforeach
    </select>
    @error('id_jadwal_sumber') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Waktu Mulai</label>
    <input type="datetime-local" name="waktu_mulai" class="form-control form-control-solid @error('waktu_mulai') is-invalid @enderror"
      value="{{ old('waktu_mulai', $jadwal?->waktu_mulai?->format('Y-m-d\TH:i')) }}" required />
    @error('waktu_mulai') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>

  <div class="col-md-6 fv-row mb-7">
    <label class="required fs-6 fw-semibold mb-2">Waktu Selesai</label>
    <input type="datetime-local" name="waktu_selesai" class="form-control form-control-solid @error('waktu_selesai') is-invalid @enderror"
      value="{{ old('waktu_selesai', $jadwal?->waktu_selesai?->format('Y-m-d\TH:i')) }}" required />
    @error('waktu_selesai') <div class="invalid-feedback">{{ $message }}</div> @enderror
  </div>
</div>

<div class="separator separator-dashed my-5"></div>
<h5 class="fw-bold mb-5">Hak Akses pada Jadwal Ini</h5>

<div class="row">
  <div class="col-md-6 fv-row mb-5">
    <div class="form-check form-switch form-check-custom form-check-solid">
      <input class="form-check-input" type="checkbox" name="allow_sub_kegiatan" value="1" id="{{ $prefix }}_allow_sub_kegiatan"
        {{ $chk('allow_sub_kegiatan') ? 'checked' : '' }} />
      <label class="form-check-label fw-semibold ms-3" for="{{ $prefix }}_allow_sub_kegiatan">Izinkan Sub Kegiatan</label>
    </div>
    <div class="form-text">Aktif saat Renja, nonaktif saat RKA/Penatausahaan.</div>
  </div>

  <div class="col-md-6 fv-row mb-5">
    <div class="form-check form-switch form-check-custom form-check-solid">
      <input class="form-check-input" type="checkbox" name="allow_rincian_belanja" value="1" id="{{ $prefix }}_allow_rincian_belanja"
        {{ $chk('allow_rincian_belanja') ? 'checked' : '' }} />
      <label class="form-check-label fw-semibold ms-3" for="{{ $prefix }}_allow_rincian_belanja">Izinkan Rincian Belanja</label>
    </div>
    <div class="form-text">Nonaktif saat Rancangan Renja, aktif saat Rantir Renja/RKA.</div>
  </div>

  <div class="col-md-6 fv-row mb-5">
    <div class="form-check form-switch form-check-custom form-check-solid">
      <input class="form-check-input" type="checkbox" name="allow_rak" value="1" id="{{ $prefix }}_allow_rak"
        {{ $chk('allow_rak') ? 'checked' : '' }} />
      <label class="form-check-label fw-semibold ms-3" for="{{ $prefix }}_allow_rak">Izinkan RAK</label>
    </div>
    <div class="form-text">Aktif hanya saat finalisasi RKA menuju DPA.</div>
  </div>

  <div class="col-md-6 fv-row mb-5">
    <div class="form-check form-switch form-check-custom form-check-solid">
      <input class="form-check-input" type="checkbox" name="is_dpa_aktif" value="1" id="{{ $prefix }}_is_dpa_aktif"
        {{ $chk('is_dpa_aktif') ? 'checked' : '' }} />
      <label class="form-check-label fw-semibold ms-3" for="{{ $prefix }}_is_dpa_aktif">DPA Aktif</label>
    </div>
  </div>

  <div class="col-md-6 fv-row mb-5">
    <div class="form-check form-switch form-check-custom form-check-solid">
      <input class="form-check-input" type="checkbox" name="is_locked" value="1" id="{{ $prefix }}_is_locked"
        {{ $chk('is_locked') ? 'checked' : '' }} />
      <label class="form-check-label fw-semibold ms-3" for="{{ $prefix }}_is_locked">Kunci jadwal</label>
    </div>
    <div class="form-text">Jadwal terkunci tidak bisa diedit atau dihapus.</div>
  </div>
</div>

<script>
  (function() {
    const tahap = document.getElementById('{{ $prefix }}_id_tahap');
    const sub = document.getElementById('{{ $prefix }}_id_sub_tahap');
    if (!tahap || !sub) return;

    function filterSub(reset) {
      const idTahap = tahap.value;
      Array.from(sub.options).forEach(opt => {
        if (!opt.value) return;
        const cocok = idTahap && opt.dataset.tahap === idTahap;
        opt.hidden = !cocok;
        opt.disabled = !cocok;
      });
      const terpilih = sub.options[sub.selectedIndex];
      if (reset || (terpilih && terpilih.value && terpilih.disabled)) sub.value = '';
    }

    tahap.addEventListener('change', () => filterSub(true));
    filterSub(false);
  })();
</script>