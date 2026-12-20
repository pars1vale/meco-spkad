/**
 * Modal F03 "Pilih Rincian DPA" (langkah 12a). Markup: resources/views/components/pilih-rincian-dpa.blade.php.
 * Data: GET penatausahaan.sisa-pagu.rincian (SisaPaguService::rincian).
 */
window.PilihRincianDpa = (function () {
  'use strict';

  const el = document.getElementById('modal_pilih_rincian_dpa');
  if (!el) return { buka() { throw new Error('Komponen <x-pilih-rincian-dpa /> belum dipasang.'); } };

  const $ = (nama) => el.querySelector(`[data-prd="${nama}"]`);
  const modal = bootstrap.Modal.getOrCreateInstance(el);
  const rupiah = (v) => Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  let opsi = {};
  let data = [];
  let dipilih = new Set();
  let tunda = null;

  function batasBaris(r) {
    // batas: 'tersedia' (SPP: min sisa pagu & SPD) | 'sisa' (SPJ: sisa pagu) | 'realisasi' (contra pos: yang sudah terealisasi)
    return Number(opsi.batas === 'sisa' ? r.sisa : (opsi.batas === 'realisasi' ? r.realisasi : r.tersedia));
  }

  function render() {
    const hanya = $('hanya').checked;
    const sudah = new Set((opsi.terpilih || []).map(Number));
    let html = '';
    let grup = null;
    data.forEach((r) => {
      const habis = batasBaris(r) <= 0;
      if (hanya && habis && !sudah.has(r.id)) return;
      const g = `${r.kode_unit}|${r.kode_sub_kegiatan}`;
      if (g !== grup) {
        grup = g;
        html += `<tr class="bg-light"><td></td><td colspan="7" class="fw-bold text-gray-800">${esc(r.kode_sub_kegiatan)} ${esc(r.nama_sub_kegiatan)}</td></tr>`;
      }
      const kunci = sudah.has(r.id);
      const cek = kunci || dipilih.has(r.id);
      html += `<tr class="${habis && !kunci ? 'text-muted' : ''}">
        <td><div class="form-check form-check-sm form-check-custom form-check-solid">
          <input class="form-check-input" type="checkbox" value="${r.id}" ${cek ? 'checked' : ''} ${kunci || habis ? 'disabled' : ''} /></div></td>
        <td><div class="fw-semibold">${esc(r.kode_akun)} ${esc(r.nama_akun)}</div>
          <div>${esc(r.uraian)}${r.spesifikasi ? ` <span class="text-muted">· ${esc(r.spesifikasi)}</span>` : ''}</div>
          ${r.sumber_dana ? `<span class="badge badge-light fs-9">${esc(r.sumber_dana)}</span>` : ''}
          ${kunci ? '<span class="badge badge-light-primary fs-9 ms-1">sudah di form</span>' : ''}</td>
        <td class="text-end">${rupiah(r.pagu)}</td>
        <td class="text-end">${rupiah(r.realisasi)}</td>
        <td class="text-end">${rupiah(r.outstanding)}</td>
        <td class="text-end">${rupiah(r.sisa)}</td>
        <td class="text-end">${r.sisa_spd === null ? '—' : rupiah(r.sisa_spd)}</td>
        <td class="text-end fw-bold ${habis ? 'text-danger' : 'text-success'}">${rupiah(batasBaris(r))}</td>
      </tr>`;
    });
    $('isi').innerHTML = html || '<tr><td colspan="8" class="text-center text-muted py-10">Tidak ada rincian.</td></tr>';
    $('jumlah').textContent = dipilih.size;
  }

  async function muat() {
    const p = new URLSearchParams({ unit: opsi.unit, q: $('cari').value.trim() });
    if (opsi.kecualiSpp) p.set('kecuali_spp', opsi.kecualiSpp);
    if (opsi.kecualiSpj) p.set('kecuali_spj', opsi.kecualiSpj);
    $('isi').innerHTML = '<tr><td colspan="8" class="text-center text-muted py-10">Memuat…</td></tr>';
    try {
      const res = await fetch(`${el.dataset.url}?${p}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      const json = await res.json();
      if (!res.ok) throw new Error(json.message || 'Gagal memuat rincian DPA.');
      data = json.data || [];
      $('info').textContent = `Jadwal DPA aktif: ${json.jadwal || '—'} · Level SPD: ${json.level_spd || '—'}`;
      $('pesan').textContent = json.pesan || '';
      $('pesan').classList.toggle('d-none', !json.pesan);
      render();
    } catch (e) {
      data = [];
      $('pesan').textContent = e.message;
      $('pesan').classList.remove('d-none');
      render();
    }
  }

  $('isi').addEventListener('change', (e) => {
    if (e.target.type !== 'checkbox') return;
    const id = Number(e.target.value);
    e.target.checked ? dipilih.add(id) : dipilih.delete(id);
    $('jumlah').textContent = dipilih.size;
  });
  $('hanya').addEventListener('change', render);
  $('cari').addEventListener('input', () => {
    clearTimeout(tunda);
    tunda = setTimeout(muat, 350);
  });
  $('pilih').addEventListener('click', () => {
    const baris = data.filter((r) => dipilih.has(r.id));
    if (!baris.length) {
      toastr.warning('Centang minimal satu rincian.', 'PERHATIAN');
      return;
    }
    modal.hide();
    if (typeof opsi.pilih === 'function') opsi.pilih(baris);
  });

  return {
    buka(o) {
      if (!o || !o.unit) {
        toastr.warning('Pilih unit terlebih dahulu.', 'PERHATIAN');
        return;
      }
      opsi = { batas: 'tersedia', terpilih: [], ...o };
      $('judul-batas').textContent = { sisa: 'Sisa Pagu', realisasi: 'Dapat dikembalikan' }[opsi.batas] || 'Tersedia';
      dipilih = new Set();
      $('cari').value = '';
      $('hanya').checked = true;
      modal.show();
      muat();
    },
  };
})();
