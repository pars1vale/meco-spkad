/**
 * Halaman data master generik (resources/views/master-data/index.blade.php).
 * Konfigurasi dari window.MasterData: judul, kolom, form, izin, url, csrf.
 * Semua simpan/hapus lewat AJAX JSON; galat validasi 422 ditampilkan di bawah field.
 */
(function () {
  'use strict';

  const cfg = window.MasterData;
  const $tabel = $('#md_tabel');
  const $form = $('#md_form');
  const modalEl = document.getElementById('md_modal');
  const modal = modalEl ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
  let idUbah = null;
  let dt;

  toastr.options = { closeButton: true, progressBar: true, positionClass: 'toastr-top-right', timeOut: 5000 };

  const esc = (v) => (v === null || v === undefined ? '' : String(v))
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

  const format = {
    aktif: (v) => (Number(v) ? '<span class="badge badge-light-success">Aktif</span>' : '<span class="badge badge-light-danger">Nonaktif</span>'),
    ya: (v) => (Number(v) ? '<span class="badge badge-light-primary">Ya</span>' : ''),
    uang: (v) => (v === null || v === '' ? '' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })),
    angka: (v) => (v === null || v === '' ? '' : Number(v).toLocaleString('id-ID')),
    kode: (v) => `<span class="fw-bold text-gray-800">${esc(v)}</span>`,
  };

  async function kirim(url, method, body) {
    const headers = { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' };
    let isi;
    if (body instanceof FormData) {
      // PHP hanya mengurai multipart pada POST: PUT dikirim sebagai POST + _method
      if (method !== 'POST') { body.append('_method', method); method = 'POST'; }
      isi = body;
    } else if (body) {
      headers['Content-Type'] = 'application/json';
      isi = JSON.stringify(body);
    }
    const res = await fetch(url, { method, headers, body: isi });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
      const err = new Error(json.message || `Terjadi kesalahan (${res.status}).`);
      err.status = res.status;
      err.errors = json.errors || {};
      throw err;
    }
    return json;
  }

  // ------------------------------------------------------------ select2
  function initSelect($ctx) {
    $ctx.find('select[data-md-select]').each(function () {
      const $s = $(this);
      const diModal = $s.closest('#md_modal').length > 0;
      const opsi = {
        placeholder: $s.data('placeholder'),
        allowClear: true,
        width: '100%',
        dropdownParent: diModal ? $('#md_modal') : $(document.body),
      };
      const sumber = $s.data('sumber');
      if (sumber) {
        const param = $s.data('param') || {};
        const tetap = $s.data('filter-tetap') || {};
        opsi.minimumInputLength = 0;
        opsi.ajax = {
          url: sumber,
          delay: 300,
          data: (p) => {
            const filter = { ...tetap };
            Object.entries(param).forEach(([kunci, field]) => {
              const nilai = (diModal ? $form : $('#md_filter')).find(`[name="${diModal ? field : `filter[${field}]`}"]`).val();
              if (nilai) filter[kunci] = nilai;
            });
            return { q: p.term || '', filter };
          },
          processResults: (data) => data,
        };
      }
      $s.select2(opsi);
    });
  }

  // ------------------------------------------------------------ tabel
  function initTabel() {
    const kolom = [];
    if (cfg.izin.delete) {
      kolom.push({
        data: 'id', orderable: false, className: 'text-center',
        render: (id) => `<div class="form-check form-check-sm form-check-custom form-check-solid"><input class="form-check-input md-pilih" type="checkbox" value="${esc(id)}" /></div>`,
      });
    }
    cfg.kolom.forEach((k) => {
      kolom.push({
        data: k.data,
        orderable: !!k.urut,
        render: (v) => (k.format && format[k.format] ? format[k.format](v) : esc(v)),
        className: ['uang', 'angka'].includes(k.format) ? 'text-end' : '',
      });
    });
    const adaAksi = Object.keys(cfg.aksi || {}).length > 0;
    if (cfg.izin.edit || cfg.izin.delete || adaAksi) {
      kolom.push({
        data: 'id', orderable: false, className: 'text-end text-nowrap',
        render: (id, t, row) => Object.entries(row._aksi || {}).map(([nama, url]) => {
          const a = cfg.aksi[nama] || { label: nama, ikon: 'ki-setting-2' };
          return `<button type="button" class="btn btn-icon btn-bg-light btn-active-color-${esc(a.warna || 'primary')} btn-sm me-1 md-aksi" data-aksi="${esc(nama)}" data-url="${esc(url)}" data-label="${esc(row._label)}" title="${esc(a.label)}"><i class="ki-outline ${esc(a.ikon || 'ki-setting-2')} fs-2"></i></button>`;
        }).join('')
          + (cfg.izin.edit && row._boleh?.edit !== false ? `<button type="button" class="btn btn-icon btn-bg-light btn-active-color-primary btn-sm me-1 md-ubah" data-id="${esc(id)}" title="Ubah"><i class="ki-outline ki-pencil fs-2"></i></button>` : '')
          + (cfg.izin.delete && row._boleh?.delete !== false ? `<button type="button" class="btn btn-icon btn-bg-light btn-active-color-danger btn-sm md-hapus" data-id="${esc(id)}" data-label="${esc(row._label)}" title="Hapus"><i class="ki-outline ki-trash fs-2"></i></button>` : ''),
      });
    }

    const urutAwal = kolom.findIndex((c, i) => i > 0 && c.orderable !== false);

    dt = $tabel.DataTable({
      processing: true,
      serverSide: true,
      searchDelay: 400,
      order: urutAwal >= 0 ? [[urutAwal, 'asc']] : [],
      ajax: {
        url: cfg.url.data,
        data: (d) => {
          d.filter = {};
          $('#md_filter').serializeArray().forEach(({ name, value }) => {
            const m = name.match(/^filter\[(.+)\]$/);
            if (m) d.filter[m[1]] = value;
          });
        },
        error: (xhr) => toastr.error(xhr.responseJSON?.message || 'Gagal memuat data.', 'GAGAL'),
      },
      columns: kolom,
      dom: "<'row'<'col-sm-12'tr>><'row mt-4'<'col-sm-12 col-md-5 d-flex align-items-center'li><'col-sm-12 col-md-7 d-flex align-items-center justify-content-end'p>>",
      language: {
        processing: '<span class="spinner-border spinner-border-sm align-middle me-2"></span> Memuat...',
        lengthMenu: '_MENU_',
        info: '_START_–_END_ dari _TOTAL_ data',
        infoEmpty: 'Tidak ada data',
        infoFiltered: '(disaring dari _MAX_)',
        zeroRecords: 'Data tidak ditemukan',
        emptyTable: 'Belum ada data',
        paginate: { previous: '<i class="ki-outline ki-arrow-left fs-4"></i>', next: '<i class="ki-outline ki-arrow-right fs-4"></i>' },
      },
    });

    dt.on('draw', () => { $('#md_pilih_semua').prop('checked', false); perbaruiToolbar(); });
    $('#md_cari').on('keyup', function () { dt.search(this.value).draw(); });
    $('#md_filter').on('change', 'input, select', () => dt.ajax.reload());
  }

  function terpilih() {
    return $tabel.find('.md-pilih:checked').map((i, el) => el.value).get();
  }

  function perbaruiToolbar() {
    const n = terpilih().length;
    $('#md_jumlah_pilih').text(n);
    $('#md_toolbar_dasar').toggleClass('d-none', n > 0);
    $('#md_toolbar_pilih').toggleClass('d-none', n === 0);
  }

  // ------------------------------------------------------------ form
  function bersihkanGalat() {
    $form.find('.is-invalid').removeClass('is-invalid');
    $form.find('[data-galat]').text('').hide();
  }

  function tampilkanGalat(errors) {
    Object.entries(errors).forEach(([nama, pesan]) => {
      const kunci = nama.split('.')[0];
      $form.find(`[name="${kunci}"]`).not('[type=hidden]').addClass('is-invalid');
      $form.find(`[data-galat="${kunci}"]`).text(pesan[0]).show();
    });
  }

  function isiField(f, nilai, teks) {
    const $el = $form.find(`[name="${f.nama}"]`).not('[type=hidden]');
    $form.find(`[data-field="${f.nama}"]`).toggleClass('d-none', f.hanya_saat_ubah && idUbah === null);
    if (f.tipe === 'file') {
      $el.val('');
      $form.find(`[data-berkas="${f.nama}"]`).text(teks ? `Berkas saat ini: ${teks}. Pilih berkas baru untuk mengganti.` : '');
    } else if (f.tipe === 'switch') {
      $el.prop('checked', Number(nilai) === 1 || nilai === true);
    } else if (f.tipe === 'select-ajax-multi') {
      $el.empty();
      (Array.isArray(nilai) ? nilai : []).forEach((id) => $el.append(new Option((teks || {})[id] || id, id, true, true)));
      $el.trigger('change');
    } else if (f.tipe === 'select-ajax') {
      $el.empty().append('<option value=""></option>');
      if (nilai !== null && nilai !== '' && nilai !== undefined) $el.append(new Option(teks || nilai, nilai, true, true));
      $el.trigger('change');
    } else if (f.tipe === 'select') {
      $el.val(nilai === null || nilai === undefined ? '' : String(nilai)).trigger('change');
    } else {
      $el.val(nilai === null || nilai === undefined ? '' : nilai);
    }
    $el.prop('disabled', idUbah !== null && f.kunci_saat_ubah);
  }

  // field bertampil_bila: tampil hanya bila field acuannya bernilai salah satu dari daftar
  function aturTampil() {
    cfg.form.forEach((f) => {
      if (!f.tampil_bila) return;
      const cocok = Object.entries(f.tampil_bila).every(([acuan, daftar]) => {
        const v = $form.find(`[name="${acuan}"]`).not('[type=hidden]').val();
        return daftar.map(String).includes(String(v ?? ''));
      });
      $form.find(`[data-field="${f.nama}"]`).toggleClass('d-none', !cocok).attr('data-tersembunyi', cocok ? null : '1');
    });
  }

  function bukaModal(judul, data = {}, teks = {}) {
    bersihkanGalat();
    $('#md_modal_judul').text(judul);
    cfg.form.forEach((f) => {
      const $el = $form.find(`[name="${f.nama}"]`).not('[type=hidden]');
      const nilai = f.nama in data ? data[f.nama] : $el.data('bawaan');
      isiField(f, nilai, teks[f.nama]);
    });
    aturTampil();
    modal.show();
  }

  function dataForm() {
    const data = {};
    const adaFile = cfg.form.some((f) => f.tipe === 'file');
    cfg.form.forEach((f) => {
      const $el = $form.find(`[name="${f.nama}"]`).not('[type=hidden]');
      if ($el.prop('disabled') || (f.hanya_saat_ubah && idUbah === null)) return;
      if ($form.find(`[data-field="${f.nama}"]`).attr('data-tersembunyi')) return;
      if (f.tipe === 'file') {
        if ($el[0].files.length) data[f.nama] = $el[0].files[0];
        return;
      }
      if (f.tipe === 'switch') data[f.nama] = $el.is(':checked') ? 1 : 0;
      else if (f.tipe === 'select-ajax-multi') data[f.nama] = $el.val() || [];
      else {
        const v = $el.val();
        data[f.nama] = v === '' ? null : v;
      }
    });
    if (!adaFile) return data;
    const fd = new FormData();
    Object.entries(data).forEach(([k, v]) => {
      if (Array.isArray(v)) v.forEach((x) => fd.append(`${k}[]`, x));
      else if (v !== null && v !== undefined) fd.append(k, v);
    });
    return fd;
  }

  function initForm() {
    if (!modal) return;
    initSelect($form);
    $form.on('change', 'select, input', aturTampil);

    $('#md_tambah').on('click', () => { idUbah = null; bukaModal(`Tambah ${cfg.judul}`); });

    $tabel.on('click', '.md-ubah', async function () {
      try {
        const res = await kirim(`${cfg.url.dasar}/${this.dataset.id}`, 'GET');
        idUbah = this.dataset.id;
        bukaModal(`Ubah ${cfg.judul}`, res.data, res.teks);
      } catch (e) {
        toastr.error(e.message, 'GAGAL');
      }
    });

    $form.on('submit', async (e) => {
      e.preventDefault();
      bersihkanGalat();
      const tombol = document.getElementById('md_simpan');
      tombol.setAttribute('data-kt-indicator', 'on');
      tombol.disabled = true;
      try {
        const res = idUbah === null
          ? await kirim(cfg.url.dasar, 'POST', dataForm())
          : await kirim(`${cfg.url.dasar}/${idUbah}`, 'PUT', dataForm());
        modal.hide();
        toastr.success(res.message, 'BERHASIL');
        dt.ajax.reload(null, false);
      } catch (err) {
        if (err.status === 422 && Object.keys(err.errors).length) tampilkanGalat(err.errors);
        toastr.error(err.message, 'GAGAL');
      } finally {
        tombol.removeAttribute('data-kt-indicator');
        tombol.disabled = false;
      }
    });
  }

  // ------------------------------------------------------------ aksi baris
  function initAksi() {
    $tabel.on('click', '.md-aksi', async function () {
      const a = cfg.aksi[this.dataset.aksi] || {};
      const url = this.dataset.url;
      if (a.tautan) { window.location.href = url; return; }
      // isian: field tambahan wajib (mis. tanggal cair & no. referensi bank), dikirim sebagai body
      const isian = (a.isian || []).map((f, i) => `<div class="text-start mt-4"><label class="form-label required fs-7">${esc(f.label)}</label>`
        + `<input type="${f.tipe === 'date' ? 'date' : 'text'}" class="form-control form-control-sm" data-md-isian="${esc(f.nama)}" id="md_isian_${i}" value="${esc(f.bawaan || '')}"></div>`).join('');
      const r = await Swal.fire({
        title: a.label, html: `${esc(a.konfirmasi || 'Lanjutkan?')}<br><strong>${esc(this.dataset.label)}</strong>${isian}`,
        icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal',
        input: a.alasan ? 'textarea' : undefined, inputPlaceholder: 'Alasan (wajib)',
        inputValidator: a.alasan ? (v) => (!v || !v.trim() ? 'Alasan wajib diisi.' : undefined) : undefined,
        preConfirm: isian ? () => {
          const data = {};
          for (const el of Swal.getHtmlContainer().querySelectorAll('[data-md-isian]')) {
            if (!el.value.trim()) { Swal.showValidationMessage(`${el.previousElementSibling.textContent} wajib diisi.`); return false; }
            data[el.dataset.mdIsian] = el.value.trim();
          }
          return data;
        } : undefined,
        buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary', input: 'form-control' },
      });
      if (!r.isConfirmed) return;
      try {
        const body = isian ? r.value : (a.alasan ? { alasan: r.value } : {});
        const res = await kirim(url, 'POST', body);
        toastr.success(res.message, 'BERHASIL');
        dt.ajax.reload(null, false);
      } catch (e) {
        toastr.error(e.message, 'GAGAL');
      }
    });
  }

  // ------------------------------------------------------------ tombol toolbar (aksi tingkat halaman)
  function initTombol() {
    $('[data-md-tombol]').on('click', async function () {
      const r = await Swal.fire({
        title: this.dataset.label, html: esc(this.dataset.konfirmasi || 'Lanjutkan?'), icon: 'question',
        showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', buttonsStyling: false,
        customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-secondary' },
      });
      if (!r.isConfirmed) return;
      try {
        const res = await kirim(this.dataset.url, 'POST', {});
        toastr.success(res.message, 'BERHASIL');
        if (this.dataset.muatUlang) { setTimeout(() => window.location.reload(), 700); return; }
        dt.ajax.reload(null, false);
      } catch (e) {
        toastr.error(e.message, 'GAGAL');
      }
    });
  }

  // ------------------------------------------------------------ hapus
  function konfirmasi(html) {
    return Swal.fire({
      title: 'Hapus data?', html, icon: 'warning', showCancelButton: true,
      confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal', buttonsStyling: false,
      customClass: { confirmButton: 'btn btn-danger', cancelButton: 'btn btn-secondary' },
    }).then((r) => r.isConfirmed);
  }

  function initHapus() {
    if (!cfg.izin.delete) return;

    $tabel.on('change', '.md-pilih', perbaruiToolbar);
    $('#md_pilih_semua').on('change', function () {
      $tabel.find('.md-pilih').prop('checked', this.checked);
      perbaruiToolbar();
    });

    $tabel.on('click', '.md-hapus', async function () {
      if (!(await konfirmasi(`<strong>${esc(this.dataset.label)}</strong> akan dihapus.`))) return;
      try {
        const res = await kirim(`${cfg.url.dasar}/${this.dataset.id}`, 'DELETE');
        toastr.success(res.message, 'BERHASIL');
        dt.ajax.reload(null, false);
      } catch (e) {
        toastr.error(e.message, 'GAGAL');
      }
    });

    $('#md_hapus_banyak').on('click', async () => {
      const ids = terpilih();
      if (!ids.length || !(await konfirmasi(`<strong>${ids.length}</strong> data terpilih akan dihapus.`))) return;
      try {
        const res = await kirim(cfg.url.hapus_banyak, 'POST', { ids });
        toastr.success(res.message, 'BERHASIL');
        dt.ajax.reload(null, false);
      } catch (e) {
        toastr.error(e.message, 'GAGAL');
      }
    });
  }

  $(function () {
    $('#md_filter [data-bawaan]').each(function () {
      if (this.dataset.bawaan !== '') $(this).val(this.dataset.bawaan);
    });
    initSelect($('#md_filter'));
    initTabel();
    initForm();
    initAksi();
    initTombol();
    initHapus();
  });
})();
