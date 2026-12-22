# Rencana Menu, Fitur, Role & Permission — Meco SPKAD Terpadu

> Integrasi modul **Penganggaran** (perbaikan) dan **Penatausahaan** (baru) di atas satu database
> sesuai `ERD_Terpadu_v2_dengan_SPD.drawio`. Kode form F00–F21 mengikuti
> `Prototype_Form_Penatausahaan_v2.drawio`.
>
> Status dokumen: **draf untuk konfirmasi** · 14-12-2026

---

## 1. Prinsip

| Prinsip | Penerapan |
|---|---|
| **Alur** | Renja → RKA → Penetapan → DPA/RAK → SPD → SPP → SPM → SP2D (+ SPJ) |
| **Arah dependensi satu arah** | Penatausahaan hanya **membaca** `unit`, `akun`, `dpa_rincian`, `spd`, rekening, bank. Penatausahaan **tidak menulis** ke tabel penganggaran. |
| **Gerbang jadwal** | Flag `jadwal.allow_*` hanya menggerbang input penganggaran. SPP/SPM/SP2D digerbang oleh `jadwal.is_dpa_aktif` + status DPA (`disahkan_bud`/`dikunci`) + SPD tersedia. |
| **Role ≠ Jabatan** | **Role (Spatie)** = apa yang boleh dilakukan di aplikasi. **Jabatan** (`unit_pejabat`) = siapa yang menandatangani dokumen (PA, KPA, PPK-SKPD, Bendahara, BUD, …). Keduanya terpisah. |
| **Permission vs cakupan data** | Permission menentukan **aksi**. Cakupan **unit** ditentukan dari `users → pegawai_profil → pegawai.id_unit` (tahun berjalan). Role tingkat SKPD hanya melihat unitnya sendiri dan sub unitnya. Role tingkat Pemda punya permission `data.semua-unit`. |
| **Pemisahan tugas** | Pembuat dokumen tidak boleh menjadi verifikator dokumen yang sama (dicek di Service, bukan hanya lewat role). |
| **Penomoran** | Nomor resmi diberikan sesuai tabel `penomoran` (F17) di dalam `DB::transaction` + `lockForUpdate`. Nomor urut tanpa celah dan tidak dipakai ulang. |
| **Jejak** | Setiap perubahan status ditulis ke `approval_log`. Penandatangan disimpan sebagai snapshot di `dokumen_penandatangan` saat cetak/terbit. |

### Pola MVC yang dipakai

```
routes/dashboard/<modul>.php      → route group + middleware('permission:...')
app/Http/Controllers/<Modul>/     → controller tipis: terima request, panggil service, kembalikan view/redirect
app/Http/Requests/<Modul>/        → FormRequest: validasi input & authorize()
app/Services/<Modul>/             → aturan bisnis, transaksi DB, transisi status, penomoran, approval_log
app/Models/<Modul>/               → Eloquent: relasi, casts (encrypted, decimal), scope (tahun, unit)
resources/views/<modul>/          → Blade (layout Metronic yang sudah ada)
```

Transisi status semua dokumen melewati **satu** service (`DokumenWorkflowService`). Service ini memvalidasi status asal → status tujuan, mengecek permission dan pemisahan tugas, lalu menulis `approval_log`.

---

## 2. Daftar Role

| Kode role (Spatie) | Nama | Tingkat | Tugas utama |
|---|---|---|---|
| `super-admin` | Super Admin | Sistem | Semua akses (lewat `Gate::before`). Hanya untuk tim IT. Bila `ADMIN_BYPASS_KONTROL=true` (bawaan mati, tidak pernah aktif di `APP_ENV=production`), juga boleh melewati kontrol intern alur dokumen: tanpa pegawai aktif, tanpa pemisahan tugas, dan otorisasi SPD/penerbitan SP2D walau tidak menjabat BUD/Kuasa BUD (penandatangan diambil dari pejabat BUD/Kuasa BUD aktif yang tercatat). Setiap langkah yang melewati kontrol dicatat di `approval_log.kontrol_dilewati` (+ `id_user`) dan diberi lencana merah "Kontrol dilewati admin" di riwayat persetujuan. |
| `admin-anggaran` | Admin Anggaran (BKAD) | Pemda | Master referensi, standar harga, perangkat daerah, pegawai, jadwal, generate DPA |
| `tapd` | Tim Anggaran (TAPD) | Pemda | Pagu indikatif, verifikasi Renja/RKA/DPA, buka-tutup jadwal, penetapan anggaran |
| `bud` | PPKD / BUD (Kepala BKAD) | Pemda | Kebijakan SPD, penomoran, pengesahan DPA, otorisasi SPD, set DPA aktif |
| `kuasa-bud` | Kuasa BUD | Pemda | Terima/tolak SPM, terbitkan, cairkan & batalkan SP2D, otorisasi SPD |
| `penyusun-spd` | Penyusun SPD (BKAD) | Pemda | Menyusun dan mengajukan SPD |
| `pa-kpa` | PA / KPA (Kepala SKPD) | SKPD | Mengajukan Renja/RKA/DPA, memverifikasi & menandatangani SPM lalu mengirim ke BUD, menetapkan pejabat unit |
| `ppk-skpd` | PPK-SKPD | SKPD | Verifikasi SPP, menyiapkan SPM, pengesahan SPJ, mengelola kontrak. PPK dan PPK-SKPD dijabat **satu orang** (satu jabatan `PPK_SKPD`) |
| `operator-skpd` | Operator / Penyusun Anggaran SKPD | SKPD | Input Renja, RKA belanja, RAK, RKA pendapatan & pembiayaan |
| `bendahara-pengeluaran` | Bendahara Pengeluaran | SKPD | SPP, SPJ, pihak ketiga, kontrak, STS pengembalian (sisa UP/TU, contra pos) |
| `bendahara-penerimaan` | Bendahara Penerimaan | SKPD | TBP (bukti penerimaan pendapatan) dan STS penyetoran ke RKUD (langkah 12g) |
| `pptk` | PPTK | SKPD | Mengelola pihak ketiga, melihat kontrak & SPP terkait kegiatannya |
| `pimpinan` | Pimpinan / Pemantau | Pemda | Hanya-baca: dashboard, monitoring, laporan |

**Role lama** (`kepala bidang`, `sekretaris`, `staff`) **dibuang, tidak dipetakan** (keputusan opsi A). Role lama hanya mengatur menu User & Role. Seeder membuat 12 role baru dan satu akun `admin` (role `super-admin`). Akun `god`, `spv`, `superadmin` tidak dibuat ulang. Akun pengguna asli dibuat lewat Manajemen User setelah data pegawai tersedia.

---

## 3. Struktur Menu (Sidebar)

```
1. Dashboard
   ├─ Dashboard Anggaran
   └─ Dashboard Penatausahaan (F00)
2. Penganggaran
   ├─ Renja / Sub Kegiatan
   ├─ RKA Belanja
   ├─ Anggaran Kas (RAK)
   ├─ RKA Pendapatan
   ├─ RKA Pembiayaan
   ├─ Verifikasi TAPD
   ├─ Penetapan Anggaran
   └─ Rekap & Cetak RKA
3. DPA
   └─ Daftar DPA
4. SPD
   ├─ Anggaran Kas Pemda / AKPD (F16b)
   ├─ Kebijakan SPD (F16)
   ├─ Daftar SPD (F18–F19)
   └─ Otorisasi SPD (F20)
5. Penatausahaan Pengeluaran
   ├─ SPP (F01–F04)
   ├─ SPM (F05–F06)
   ├─ SP2D (F07–F08c)
   └─ SPJ (F09–F11)
6. Data Penatausahaan
   ├─ Pihak Ketiga (F12)
   ├─ Kontrak (F13)
   ├─ Rekening SKPD
   ├─ Besaran UP
   └─ Bank & RKUD
7. Monitoring & Laporan
   ├─ Monitoring Sisa Pagu (F15)
   ├─ Laporan Anggaran
   └─ Laporan Penatausahaan
8. Penjadwalan
   ├─ Jadwal
   ├─ Perpanjangan per Unit
   ├─ Dokumen Penetapan
   ├─ Tahap · Sub Tahap
   └─ Periode RPJMD
9. Referensi
   ├─ Urusan · Bidang Urusan · Program · Kegiatan · Sub Kegiatan
   ├─ Akun / Rekening
   ├─ Sumber Dana
   ├─ Satuan
   ├─ Wilayah
   ├─ Label Prioritas
   ├─ Label SPM · Mapping Sub Kegiatan – SPM
   ├─ Label Kemiskinan Ekstrem · Mapping Sub Kegiatan – Kemiskinan
   └─ Pangkat Golongan · Jabatan
10. Standar Harga
   ├─ Kelompok Standar Harga
   └─ Standar Harga (SSH/HSPK/ASB/SBU) + rekening belanja
11. Pengaturan
   ├─ Perangkat Daerah
   ├─ Pegawai
   ├─ Pejabat Pengelola Keuangan
   ├─ Penomoran Dokumen (F17)
   ├─ Manajemen User
   └─ Role & Permission
```

Menu yang tidak punya satu pun permission yang dimiliki user **disembunyikan** (`@canany` di `sidebar.blade.php`).

### Pemetaan menu lama → baru

| Menu lama | Menjadi |
|---|---|
| RKPD › Tahap Penjadwalan, Sub Tahap, Jadwal RKPD | Penjadwalan › Tahap & Sub Tahap, Jadwal (satu tabel `jadwal` untuk semua modul) |
| RKPD › Renja | Penganggaran › Renja / Sub Kegiatan |
| Dokumen Anggaran › RKA SKPD, RKA Rekap Belanja | Penganggaran › Rekap & Cetak RKA |
| Dokumen Anggaran › RKA Pendapatan, menu Pendapatan | Penganggaran › RKA Pendapatan |
| Dokumen Anggaran › RKA Pembiayaan, Pembiayaan › Penerimaan/Pengeluaran | Penganggaran › RKA Pembiayaan (penerimaan/pengeluaran dibedakan dari akun 6.1 / 6.2) |
| Pengaturan › Profil › Perangkat Daerah | Pengaturan › Perangkat Daerah |
| Pengaturan › User › Penyelia Keuangan | Pengaturan › Pejabat Pengelola Keuangan |
| Pengaturan › User › Manage User, Role | Pengaturan › Manajemen User, Role & Permission |
| Referensi › Mapping SPM / Kemiskinan (sebelumnya 404) | Diimplementasikan |

---

## 4. Rincian Menu & Fitur

Kolom **Permission** menyebut permission yang menggerbang fitur tersebut. Daftar lengkap ada di §6.

### 4.1 Dashboard

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| Dashboard Anggaran | `sub_keg_bl`, `rka_*`, `dpa` | Kartu pagu vs rincian per SKPD; progres status Renja/RKA per jadwal; jumlah dokumen menunggu verifikasi | `dashboard.view` |
| Dashboard Penatausahaan (F00) | `spp`, `spm`, `sp2d`, `spj` | Kartu: SPP menunggu verifikasi, SPM menunggu BUD, SP2D terbit bulan ini, SPJ belum di-GU-kan; daftar **"Tugas saya"** sesuai permission | `penatausahaan.view` |

Header global (sudah ada, diperluas): pilih **Tahun Anggaran**, tampilkan unit pengguna dan jadwal aktif / DPA aktif.

### 4.2 Penganggaran

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| **Renja / Sub Kegiatan** | `sub_keg_bl`, `sub_keg_bl_indikator`, `_lokasi`, `_sumberdana`, `_label` | Daftar sub kegiatan per unit & jadwal; tambah sub kegiatan (pilih nomenklatur yang `berlaku` di tahun itu); indikator capaian/keluaran/hasil; lokasi (wilayah); sumber dana + nominal (**Σ nominal = pagu**); label prioritas; waktu pelaksanaan; prakiraan maju n+1/n+2; pagu indikatif (input TAPD); salin dari jadwal sebelumnya (`id_sub_keg_bl_asal`) | `renja.view` · `.create` · `.edit` · `.delete` · `.set-pagu` · `.ajukan` |
| **RKA Belanja** | `rka_kelompok`, `rka_rincian`, `rka_koefisien` | Kelompok paket/subtitle; rincian komponen dari standar harga (hanya akun yang terpetakan di `standar_harga_rek_belanja`, akun daun belanja); koefisien maks. 4 baris → `volume_total`; PPN; `total_harga` dihitung server; sumber dana per rincian; batas **Σ rincian ≤ pagu indikatif**; `pagu_rincian` di-cache; garis versi `id_rincian_akar` | `rka-belanja.view` · `.create` · `.edit` · `.delete` · `.ajukan` |
| **Anggaran Kas (RAK)** | `rak_rincian` | Isi nilai per bulan (1–12) per rincian; bagi rata otomatis; validasi **Σ RAK = total_harga**; hanya saat `jadwal.allow_rak` | `rak.view` · `rak.edit` |
| **RKA Pendapatan** | `rka_pendapatan` | CRUD per unit & jadwal; akun jenis pendapatan; sumber dana opsional; ajukan | `rka-pendapatan.view` · `.create` · `.edit` · `.delete` · `.ajukan` |
| **RKA Pembiayaan** | `rka_pembiayaan` | Sama seperti pendapatan; filter penerimaan (6.1) / pengeluaran (6.2) | `rka-pembiayaan.view` · `.create` · `.edit` · `.delete` · `.ajukan` |
| **Verifikasi TAPD** | `sub_keg_bl`, `rka_*`, `approval_log` | Kotak masuk dokumen berstatus `diajukan`; setujui / tolak (alasan wajib); riwayat persetujuan | `renja.verifikasi` · `rka-belanja.verifikasi` · `rka-pendapatan.verifikasi` · `rka-pembiayaan.verifikasi` |
| **Penetapan Anggaran** | `sub_keg_bl`, `jadwal`, `dokumen_penetapan` | Tetapkan & kunci seluruh dokumen satu jadwal setelah Perda/Perkada; cek wajib: Σ rincian = pagu, Σ sumber dana = pagu, Σ RAK = rincian | `penetapan.tetapkan` |
| **Rekap & Cetak RKA** | semua `rka_*` | Rekap belanja per SKPD/program/kegiatan/sub kegiatan/akun/sumber dana; cetak RKA-SKPD, RKA rincian, RKA pendapatan & pembiayaan (PDF, dompdf) | `rka.cetak` |

### 4.3 DPA

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| **Daftar DPA** | `dpa`, `dpa_rincian` | Generate DPA dari jadwal yang sudah ditetapkan (snapshot rincian, menyalin `id_rincian_akar` & `id_sumberdana_subkeg`); per jenis belanja/pendapatan/pembiayaan; ajukan → verifikasi TAPD → sahkan BUD → kunci; snapshot TTD; cetak DPA; cek **DPA = APBD** | `dpa.view` · `.generate` · `.ajukan` · `.verifikasi` · `.sahkan` · `.kunci` · `.cetak` |

### 4.4 SPD

| Kode | Menu | Tabel | Fitur | Permission |
|---|---|---|---|---|
| F16 | **Kebijakan SPD** | `kebijakan_spd`, `periode_spd`, `penerbitan_spd` | Pilih periode (bulan/triwulan/semester) & level penerbitan per tahun; terkunci setelah SPD pertama disahkan | `kebijakan-spd.view` · `.edit` |
| F16b | **Anggaran Kas Pemerintah Daerah (AKPD)** belanja & pendapatan | `akpd`, `akpd_rincian` | Rencana kas belanja tiap SKPD pada jadwal DPA aktif, mengikuti SIPD-RI. **Hanya Kuasa BUD / BUD (dan super-admin)** yang membuka, mengubah dan mengunci; SKPD tidak mengisi. Dibuka **per SKPD**: nilai RAK hasil penetapan disalin ke AKPD per rincian DPA belanja per bulan (RAK penetapan tetap utuh sebagai arsip); RAK yang lebih/kurang diperbaiki di AKPD (Σ per rincian = anggaran DPA, kumulatif tidak boleh di bawah SPD yang sudah terbit); dikunci Kuasa BUD lalu divalidasi BUD. SPD memakai AKPD tervalidasi sebagai batas anggaran kas (SKPD tanpa AKPD tervalidasi tetap memakai RAK). AKPD pendapatan (12i4): nilai awal dibagi rata Januari–Desember, posisi per bulan dibandingkan dengan realisasi STS; AKPD pembiayaan menyusul | `akpd.view` · `.buka` · `.edit` · `.kunci` · `.validasi` |
| F18 | **Daftar SPD** | `spd` | Filter bulan/periode/jadwal/status/unit | `spd.view` |
| F19 | **Form SPD** | `spd`, `spd_rincian` | Pilih unit & periode (sesuai `kebijakan_spd`); rincian sesuai level penerbitan; satu SPD aktif per unit per periode (contoh Yahukimo: bulanan + per-SKPD = 12 SPD/SKPD/tahun, berlanjut di jadwal pergeseran/perubahan); header SPD tidak menunjuk satu DPA, hubungan ke DPA lewat rincian; batas **Σ SPD kumulatif ≤ Σ anggaran kas kumulatif** (AKPD tervalidasi F16b, atau RAK bila belum; dihitung per unit-sub kegiatan-akun lintas versi jadwal); simpan draft; ajukan | `spd.create` · `.edit` · `.ajukan` |
| F20 | **Otorisasi SPD** | `spd`, `penomoran`, `approval_log` | Setujui (nomor resmi diberikan) / tolak; batalkan | `spd.otorisasi` · `spd.batal` |
| F21 | **Cetak SPD** | `spd`, `spd_rincian`, `dokumen_penandatangan` | Surat + lampiran sampai level rekening; snapshot penandatangan | `spd.cetak` |

### 4.5 Penatausahaan Pengeluaran

| Kode | Menu | Tabel | Fitur | Permission |
|---|---|---|---|---|
| F01 | **Daftar SPP** | `spp` | Filter jenis/status/bulan; unit dibatasi sesuai role | `spp.view` |
| F02 | **Form SPP** | `spp`, `spp_rincian`, `spp_potongan` | Jenis UP / GU / TU / LS-Gaji / LS-Barjas / LS-Lainnya; acuan SPD; UP: rekening SKPD + besaran UP; GU/TU: SPJ acuan; LS: pihak ketiga (wajib) + kontrak; potongan pajak (kode billing); Σ rincian = nilai SPP | `spp.create` · `.edit` · `.delete` · `.ajukan` |
| F03 | **Pilih Rincian DPA** (modal) | `dpa_rincian` + sisa pagu | Hanya DPA aktif; tampilkan pagu, realisasi, outstanding, sisa; tolak bila melebihi sisa pagu | `spp.create` |
| F04 | **Verifikasi SPP** | `spp`, `approval_log` | Setujui / tolak (alasan wajib); verifikator ≠ pembuat | `spp.verifikasi` |
| — | Batal SPP | `spp` | Batalkan SPP yang belum menjadi SPM | `spp.batal` |
| F05 | **Daftar SPM + SPP siap SPM** | `spm`, `spp` | Antrian SPP `disetujui` tanpa SPM (1 SPP = 1 SPM); PPK-SKPD membuat SPM dari antrian ini | `spm.view` · `spm.create` |
| F06 | **Form SPM** | `spm`, `dokumen_penandatangan` | **PPK-SKPD menyiapkan**: nilai disalin dari SPP, potongan & nilai bersih. **PA/KPA memverifikasi & menandatangani**, lalu mengirim ke BUD (atau mengembalikan ke PPK-SKPD dengan alasan); batal | `spm.create` · `spm.edit` (PPK-SKPD) · `spm.kirim-bud` · `spm.kembalikan` (PA/KPA) · `spm.batal` |
| F07 | **Antrian SPM & Daftar SP2D** | `spm`, `sp2d` | SPM `diajukan_ke_bud` dari semua SKPD; terima / tolak SPM | `sp2d.view` · `spm.terima-bud` |
| F08 | **Penerbitan SP2D** | `sp2d`, `rkud`, `dokumen_penandatangan` | Pilih RKUD; tujuan bayar = pihak ketiga (LS) / rekening SKPD (UP/GU/TU); nomor resmi | `sp2d.terbitkan` |
| F08b | **Pencairan SP2D** | `sp2d` | Tanggal cair + no. referensi bank (wajib) | `sp2d.cairkan` |
| F08c | **Pembatalan SP2D** | `sp2d` | Alasan batal wajib; nilai kembali ke sisa pagu | `sp2d.batal` |
| F09 | **Daftar SPJ** | `spj` | Filter jenis/status/periode | `spj.view` |
| F10 | **Form SPJ** | `spj`, `spj_rincian` | Bukti per rincian DPA (tanggal, nomor, pihak ketiga); Σ rincian = total SPJ; ajukan | `spj.create` · `.edit` · `.ajukan` |
| F11 | **Pengesahan SPJ** | `spj`, `approval_log` | Sahkan / tolak; SPJ yang sah menjadi dasar GU/TU dan diakui sebagai realisasi | `spj.sahkan` |
| F14 | **Cetak dokumen** (modal) | `dokumen_penandatangan` | Cetak SPP/SPM/SP2D/SPJ dengan snapshot penandatangan dari `unit_pejabat` | `spp.cetak` · `spm.cetak` · `sp2d.cetak` · `spj.cetak` |
| — | Riwayat Persetujuan (komponen) | `approval_log` | Timeline status, tertanam di F04/F06/F08/F11, DPA, SPD, RKA | ikut permission `*.view` dokumen |

### 4.5b Penatausahaan Penerimaan (langkah 12g)

Dasar: Permendagri 77/2020. Pendapatan diterima Bendahara Penerimaan SKPD, dicatat dengan **TBP**, lalu disetor ke RKUD dengan **STS**. Realisasi pendapatan diakui saat STS **diterima BUD/Kuasa BUD** (cocok dengan rekening koran/nota kredit). STS juga dipakai Bendahara Pengeluaran untuk mengembalikan **sisa UP/TU** dan **pengembalian belanja (contra pos)**.

| Kode | Menu | Tabel | Fitur | Permission |
|---|---|---|---|---|
| P01 | **TBP** (Tanda Bukti Pembayaran) | `tbp`, `tbp_rincian` | Per unit; tanggal, penyetor, cara terima (tunai/bank), uraian; rincian per rekening pendapatan dari **DPA pendapatan sah** unit; terbitkan (nomor F17) \| batal beralasan selama belum masuk STS | `tbp.view` · `.create` · `.edit` · `.terbitkan` · `.batal` |
| P02 | **STS Pendapatan** | `sts`, `sts_rincian` | Kumpulkan TBP terbit yang belum disetor; Σ per rekening pendapatan; rekening RKUD tujuan; ajukan (nomor F17) | `sts.view` · `.create` · `.edit` · `.ajukan` |
| P03 | **Penerimaan Kas (BUD)** | `sts` | Antrian STS diajukan semua SKPD; **terima** (tanggal terima ≤ hari ini, no. referensi bank) → realisasi \| tolak beralasan | `sts.terima` |
| P04 | **STS Pengembalian** | `sts`, `sts_rincian` | Bendahara pengeluaran: sisa UP, sisa TU (mengurangi kas bendahara), **contra pos** per rincian DPA belanja (mengurangi realisasi belanja) | `sts-pengembalian.create` · `.edit` · `.ajukan` |
| P05 | **Monitoring Realisasi Pendapatan** | `dpa_rincian`, `sts_rincian` | Anggaran DPA pendapatan vs realisasi (STS diterima), TBP belum disetor, STS menunggu BUD, % capaian; per rekening / SKPD; per tanggal | `monitoring-pendapatan.view` |

### 4.5c Penatausahaan Pembiayaan (langkah 12h)

Dasar: Permendagri 77/2020. Pembiayaan dijalankan PPKD/BUD pada unit SKPKD (unit pemilik **DPA pembiayaan**, biasanya BPKAD). Keputusan 21-12-2026:
**penerimaan** pembiayaan (6.1) dicatat Kuasa BUD dan disahkan BUD; **SiLPA** dicatat manual sebagai penerimaan pembiayaan setelah angkanya final (LHP BPK / Perda pertanggungjawaban);
**pengeluaran** pembiayaan (6.2) lewat **SPP → SPM → SP2D LS** unit SKPKD (jenis SPP baru `LS_PEMBIAYAAN`) memakai alur pengeluaran yang ada, dibatasi sisa pagu DPA pembiayaan & SPD;
setiap transaksi pembiayaan **wajib mencantumkan dokumen dasar** (jenis, nomor, tanggal; tanpa unggah berkas).

| Kode | Menu | Tabel | Fitur | Permission |
|---|---|---|---|---|
| PB01 | **Penerimaan Pembiayaan** | `penerimaan_pembiayaan` | Per rekening 6.1 dari **DPA pembiayaan sah** unit SKPKD: tanggal terima, nilai, RKUD penerima, no. referensi bank, uraian, dokumen dasar; ajukan (Kuasa BUD, nomor F17) → **sahkan** BUD (= realisasi) \| tolak beralasan → perbaiki; batal beralasan | `penerimaan-pembiayaan.view` · `.create` · `.edit` · `.ajukan` · `.sahkan` |
| PB02 | **SPP/SPM/SP2D LS Pembiayaan** | `spp`, `spp_rincian`, `spm`, `sp2d` | Jenis SPP `LS_PEMBIAYAAN` pada unit pemilik DPA pembiayaan: rincian dari rekening 6.2, penerima pihak ketiga, dokumen dasar wajib, tanpa kontrak; dibatasi sisa pagu pembiayaan & SPD; SPM & SP2D seperti LS lainnya | permission SPP/SPM/SP2D yang ada |
| PB03 | **Monitoring Realisasi Pembiayaan** | `dpa_rincian`, `penerimaan_pembiayaan`, `sp2d` | Anggaran vs realisasi penerimaan (disahkan) & pengeluaran (SP2D terbit/cair) per rekening, pembiayaan netto; per tanggal | `monitoring-pembiayaan.view` |

### 4.6 Data Penatausahaan

| Kode | Menu | Tabel | Fitur | Permission |
|---|---|---|---|---|
| F12 | **Pihak Ketiga** | `pihak_ketiga` | CRUD rekanan/pegawai/bendahara; bentuk perorangan / badan usaha, kategori PNS / non-PNS; badan usaha: nama badan + nama PIC + telepon; NPWP & NIK terenkripsi (ditampilkan dengan masking); rekening bank | `pihak-ketiga.view` · `.create` · `.edit` · `.delete` |
| F13 | **Kontrak** | `kontrak` | Dikelola **PPK-SKPD**; CRUD per unit & sub kegiatan; nomor unik per unit-tahun; nilai kontrak vs realisasi SPP LS | `kontrak.view` · `.create` · `.edit` · `.delete` |
| — | **Rekening SKPD** | `rekening_skpd` | Rekening bendahara per unit per tahun; aktif/nonaktif | `rekening-skpd.view` · `.edit` |
| — | **Besaran UP** | `besaran_up` | Besaran UP & UP-KKPD per unit per tahun | `besaran-up.view` · `.edit` |
| — | **Bank & RKUD** | `bank`, `jenis_rkud`, `rkud` | Master bank, jenis RKUD, rekening kas umum daerah | `kas-daerah.view` · `.edit` |

### 4.7 Monitoring & Laporan

| Kode | Menu | Sumber | Fitur | Permission |
|---|---|---|---|---|
| F15 | **Monitoring Sisa Pagu** | `dpa_rincian`, `spp`, `sp2d`, `spj`, `spd` | Per sub kegiatan / rekening / sumber dana; pagu DPA, realisasi (**LS = SP2D terbit; UP/GU/TU = SPJ disahkan**), outstanding (SPP berjalan), sisa pagu, % serapan, posisi SPD; per tanggal | `monitoring-pagu.view` |
| — | **Laporan Anggaran** | `rka_*`, `dpa*` | Rekap APBD per SKPD/urusan/program/sumber dana/label; perbandingan antar jadwal (murni vs perubahan) | `laporan-anggaran.view` |
| — | **Laporan Penatausahaan** | `spp`…`sp2d`, `spj` | Register SPP/SPM/SP2D/SPJ; realisasi per SKPD & sumber dana; rekap potongan pajak | `laporan-penatausahaan.view` |

### 4.8 Penjadwalan

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| **Tahap & Sub Tahap** | `tahap`, `sub_tahap` | CRUD tahap per modul (RKPD/RENJA/ANGGARAN/PENATAUSAHAAN), urutan, default `allow_*` | `jadwal.create` · `.edit` · `.delete` |
| **Periode RPJMD** | `periode_rpjmd` | CRUD periode 5 tahunan | `jadwal.create` · `.edit` |
| **Jadwal** | `jadwal`, `jadwal_unit` | Buat jadwal (salin dari jadwal sumber); atur waktu & flag `allow_*`; buka / tutup / kunci; perpanjangan per unit (alasan wajib); tandai **DPA aktif** (hanya satu per tahun) | `jadwal.view` · `.create` · `.edit` · `.delete` · `.ubah-status` · `.perpanjangan-unit` · `.set-dpa-aktif` |
| **Dokumen Penetapan** | `dokumen_penetapan` | Unggah Perda APBD / Perkada penjabaran / perubahan per jadwal | `dokumen-penetapan.view` · `.edit` |

### 4.9 Referensi & Standar Harga

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| Urusan … Sub Kegiatan | `urusan` … `sub_kegiatan` | CRUD hierarkis; masa berlaku (`berlaku_dari`/`berlaku_sampai`); aktif/nonaktif; impor Excel | `referensi.*` |
| Akun / Rekening | `akun` | Pohon akun per tahun; flag jenis belanja; impor | `referensi.*` |
| Sumber Dana, Satuan, Wilayah, Label Prioritas | masing-masing | CRUD; wilayah hierarkis | `referensi.*` |
| Mapping SPM / Kemiskinan | `spm_label`, `kemiskinan_label`, `mapping_*` | Label per tahun + pemetaan ke sub kegiatan | `referensi.*` |
| Pangkat Golongan, Jabatan | `pangkat_golongan`, `jabatan` | CRUD (kode jabatan dikunci untuk 10 kode sistem) | `referensi.*` |
| Kelompok Standar Harga | `kelompok_standar_harga` | CRUD | `standar-harga.*` |
| Standar Harga | `standar_harga`, `standar_harga_rek_belanja` | CRUD SSH/HSPK/ASB/SBU per tahun; mapping ke akun belanja; TKDN/PDN; impor | `standar-harga.*` |

`referensi.*` = `.view` · `.create` · `.edit` · `.delete` · `.import`; begitu juga `standar-harga.*`.

### 4.10 Pengaturan

| Menu | Tabel | Fitur | Permission |
|---|---|---|---|
| Perangkat Daerah | `unit`, `unit_bidang_urusan` | SKPD & sub unit per tahun; bidang urusan (maks. 3) | `unit.view` · `.create` · `.edit` · `.delete` |
| Pegawai | `pegawai_profil`, `pegawai` | Profil (NIK/NPWP terenkripsi), penempatan unit per tahun, atasan | `pegawai.view` · `.create` · `.edit` · `.delete` |
| Pejabat Pengelola Keuangan | `unit_pejabat` | Tetapkan PA/KPA/PPK-SKPD/PPTK/Bendahara per unit + masa berlaku; BUD/Kuasa BUD/PPKD di unit BKAD; sumber penandatangan dokumen | `pejabat.view` · `pejabat.edit` |
| Penomoran Dokumen (F17) | `penomoran` | Format nomor, cakupan global/unit, reset tahunan/bulanan, saat nomor diberikan; nomor terakhir hanya-baca | `penomoran.view` · `penomoran.edit` |
| Manajemen User | `users` | CRUD user, tautkan ke pegawai, aktif/nonaktif, reset password, assign role | `user.view` · `.create` · `.edit` · `.delete` |
| Role & Permission | Spatie | CRUD role & assign permission; role sistem terkunci (nama & hapus) | `role.view` · `.create` · `.edit` · `.delete` |

---

## 5. Alur Status & Permission Transisi

Semua transisi melewati `DokumenWorkflowService` dan dicatat di `approval_log`.

| Dokumen | Dari → Ke | Aksi | Permission |
|---|---|---|---|
| **sub_keg_bl / RKA** | draft → diajukan | Ajukan | `renja.ajukan` / `rka-belanja.ajukan` |
| | diajukan → verifikasi_tapd → divalidasi | Verifikasi | `renja.verifikasi` / `rka-belanja.verifikasi` |
| | diajukan / verifikasi_tapd → ditolak → draft | Tolak (alasan) | idem |
| | divalidasi → ditetapkan → dikunci | Penetapan | `penetapan.tetapkan` |
| **dpa** | draft → diajukan → verifikasi_tapd | Ajukan / verifikasi | `dpa.ajukan` / `dpa.verifikasi` |
| | verifikasi_tapd → disahkan_bud → dikunci | Sahkan / kunci | `dpa.sahkan` / `dpa.kunci` |
| **akpd** | (belum ada) → dibuka (RAK disalin) | Buka | `akpd.buka` |
| | dibuka → dikunci; dikunci → dibuka (alasan) | Kunci / buka ulang | `akpd.kunci` / `akpd.buka` |
| | dikunci → divalidasi; divalidasi → dibuka (alasan) | Validasi / batal validasi | `akpd.validasi` |
| **spd** | draft → diajukan | Ajukan | `spd.ajukan` |
| | diajukan → diotorisasi_bud (nomor resmi) → dikunci | Otorisasi | `spd.otorisasi` |
| | * → dibatalkan | Batal | `spd.batal` |
| **spp** | draft → diajukan | Ajukan | `spp.ajukan` |
| | diajukan → diverifikasi_ppk → disetujui | Verifikasi | `spp.verifikasi` |
| | diajukan → ditolak | Tolak (alasan) | `spp.verifikasi` |
| | draft / diajukan / disetujui (belum SPM) → dibatalkan | Batal | `spp.batal` |
| **spm** | (baru) → draft | Siapkan SPM (PPK-SKPD) | `spm.create` · `spm.edit` |
| | draft → diajukan_ke_bud | Verifikasi, tanda tangan & kirim (PA/KPA) | `spm.kirim-bud` |
| | draft → draft (catatan di approval_log) | Kembalikan ke PPK-SKPD (alasan wajib) | `spm.kembalikan` |
| | diajukan_ke_bud → diterima_bud / ditolak; diterima_bud (tanpa SP2D aktif) → ditolak | Terima / tolak | `spm.terima-bud` |
| | draft / ditolak → dibatalkan | Batal | `spm.batal` |
| **sp2d** | (baru) → diterbitkan (nomor resmi) | Terbitkan | `sp2d.terbitkan` |
| | diterbitkan → dicairkan | Cairkan | `sp2d.cairkan` |
| | diterbitkan → dibatalkan (SPM kembali ke antrian siap SP2D) | Batal (alasan) | `sp2d.batal` |
| **spj** | draft → diajukan | Ajukan | `spj.ajukan` |
| | diajukan → disahkan_ppk / ditolak | Sahkan / tolak | `spj.sahkan` |

---

## 6. Matriks Role × Permission

`super-admin` mendapat semua akses melalui `Gate::before`, jadi tidak dicantumkan.
Singkatan: **ADM** admin-anggaran · **TAPD** tapd · **BUD** bud · **KB** kuasa-bud · **PS** penyusun-spd · **PA** pa-kpa · **PPK** ppk-skpd · **OPR** operator-skpd · **BP** bendahara-pengeluaran · **PT** pptk · **PIM** pimpinan

| Permission | ADM | TAPD | BUD | KB | PS | PA | PPK | OPR | BP | PT | PIM |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| **Cakupan** | | | | | | | | | | | |
| `data.semua-unit` | ✓ | ✓ | ✓ | ✓ | ✓ | | | | | | ✓ |
| **Dashboard** | | | | | | | | | | | |
| `dashboard.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `penatausahaan.view` | | | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ | ✓ |
| **Penganggaran** | | | | | | | | | | | |
| `renja.view` | ✓ | ✓ | ✓ | | | ✓ | ✓ | ✓ | | ✓ | ✓ |
| `renja.create` · `.edit` · `.delete` | | | | | | | | ✓ | | | |
| `renja.set-pagu` | | ✓ | | | | | | | | | |
| `renja.ajukan` | | | | | | ✓ | | | | | |
| `renja.verifikasi` | | ✓ | | | | | | | | | |
| `rka-belanja.view` | ✓ | ✓ | ✓ | | | ✓ | ✓ | ✓ | | ✓ | ✓ |
| `rka-belanja.create` · `.edit` · `.delete` | | | | | | | | ✓ | | | |
| `rka-belanja.ajukan` | | | | | | ✓ | | | | | |
| `rka-belanja.verifikasi` | | ✓ | | | | | | | | | |
| `rak.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `rak.edit` | | | | | | | | ✓ | | | |
| `rka-pendapatan.view` | ✓ | ✓ | ✓ | | | ✓ | ✓ | ✓ | | | ✓ |
| `rka-pendapatan.create` · `.edit` · `.delete` | | | | | | | | ✓ | | | |
| `rka-pendapatan.ajukan` | | | | | | ✓ | | | | | |
| `rka-pendapatan.verifikasi` | | ✓ | | | | | | | | | |
| `rka-pembiayaan.view` | ✓ | ✓ | ✓ | | | ✓ | ✓ | ✓ | | | ✓ |
| `rka-pembiayaan.create` · `.edit` · `.delete` | | | | | | | | ✓ | | | |
| `rka-pembiayaan.ajukan` | | | | | | ✓ | | | | | |
| `rka-pembiayaan.verifikasi` | | ✓ | | | | | | | | | |
| `penetapan.tetapkan` | | ✓ | | | | | | | | | |
| `rka.cetak` | ✓ | ✓ | ✓ | | | ✓ | ✓ | ✓ | | ✓ | ✓ |
| **DPA** | | | | | | | | | | | |
| `dpa.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `dpa.generate` | ✓ | | | | | | | | | | |
| `dpa.ajukan` | | | | | | ✓ | | | | | |
| `dpa.verifikasi` | | ✓ | | | | | | | | | |
| `dpa.sahkan` · `dpa.kunci` | | | ✓ | | | | | | | | |
| `dpa.cetak` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| **SPD** | | | | | | | | | | | |
| `akpd.view` | | | ✓ | ✓ | ✓ | | | | | | ✓ |
| `akpd.buka` · `.edit` · `.kunci` | | | ✓ | ✓ | | | | | | | |
| `akpd.validasi` | | | ✓ | | | | | | | | |
| `kebijakan-spd.view` | | | ✓ | ✓ | ✓ | | | | | | ✓ |
| `kebijakan-spd.edit` | | | ✓ | | | | | | | | |
| `spd.view` | | | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ | ✓ |
| `spd.create` · `.edit` · `.ajukan` | | | | | ✓ | | | | | | |
| `spd.otorisasi` | | | ✓ | ✓ | | | | | | | |
| `spd.batal` | | | ✓ | | | | | | | | |
| `spd.cetak` | | | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | | |
| **SPP** | | | | | | | | | | | |
| `spp.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | ✓ | ✓ |
| `spp.create` · `.edit` · `.delete` · `.ajukan` | | | | | | | | | ✓ | | |
| `spp.verifikasi` | | | | | | | ✓ | | | | |
| `spp.batal` | | | | | | ✓ | | | ✓ | | |
| `spp.cetak` | | | | ✓ | | ✓ | ✓ | | ✓ | ✓ | |
| **SPM** | | | | | | | | | | | |
| `spm.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | ✓ |
| `spm.create` · `.edit` | | | | | | | ✓ | | | | |
| `spm.kirim-bud` · `.kembalikan` | | | | | | ✓ | | | | | |
| `spm.batal` | | | | | | ✓ | ✓ | | | | |
| `spm.terima-bud` | | | ✓ | ✓ | | | | | | | |
| `spm.cetak` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | |
| **SP2D** | | | | | | | | | | | |
| `sp2d.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | ✓ |
| `sp2d.terbitkan` · `.cairkan` | | | | ✓ | | | | | | | |
| `sp2d.batal` | | | ✓ | ✓ | | | | | | | |
| `sp2d.cetak` | | | ✓ | ✓ | | ✓ | | | ✓ | | |
| **SPJ** | | | | | | | | | | | |
| `spj.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | ✓ |
| `spj.create` · `.edit` · `.ajukan` | | | | | | | | | ✓ | | |
| `spj.sahkan` | | | | | | | ✓ | | | | |
| `spj.cetak` | | | | | | ✓ | ✓ | | ✓ | | |
| **Data Penatausahaan** | | | | | | | | | | | |
| `pihak-ketiga.view` | | | | ✓ | | ✓ | ✓ | | ✓ | ✓ | |
| `pihak-ketiga.create` · `.edit` | | | | | | | | | ✓ | ✓ | |
| `pihak-ketiga.delete` | | | | | | | | | | | |
| `kontrak.view` | | | | ✓ | | ✓ | ✓ | | ✓ | ✓ | |
| `kontrak.create` · `.edit` | | | | | | | ✓ | | | | |
| `kontrak.delete` | | | | | | | | | | | |
| `rekening-skpd.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | |
| `rekening-skpd.edit` | | | ✓ | | | | | | | | |
| `besaran-up.view` | | | ✓ | ✓ | | ✓ | ✓ | | ✓ | | |
| `besaran-up.edit` | | | ✓ | | | | | | | | |
| `kas-daerah.view` | | | ✓ | ✓ | | | | | | | |
| `kas-daerah.edit` | | | ✓ | | | | | | | | |
| **Monitoring & Laporan** | | | | | | | | | | | |
| `monitoring-pagu.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `laporan-anggaran.view` | ✓ | ✓ | ✓ | | | ✓ | | ✓ | | | ✓ |
| `laporan-penatausahaan.view` | | | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | | ✓ |
| **Penjadwalan** | | | | | | | | | | | |
| `jadwal.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `jadwal.create` · `.edit` · `.delete` | ✓ | | | | | | | | | | |
| `jadwal.ubah-status` · `.perpanjangan-unit` | ✓ | ✓ | | | | | | | | | |
| `jadwal.set-dpa-aktif` | | | ✓ | | | | | | | | |
| `dokumen-penetapan.view` | ✓ | ✓ | ✓ | | | ✓ | | | | | ✓ |
| `dokumen-penetapan.edit` | ✓ | | | | | | | | | | |
| **Referensi & Standar Harga** | | | | | | | | | | | |
| `referensi.view` · `standar-harga.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `referensi.create` · `.edit` · `.delete` · `.import` | ✓ | | | | | | | | | | |
| `standar-harga.create` · `.edit` · `.delete` · `.import` | ✓ | | | | | | | | | | |
| **Pengaturan** | | | | | | | | | | | |
| `unit.view` | ✓ | ✓ | ✓ | | | | | | | | ✓ |
| `unit.create` · `.edit` · `.delete` | ✓ | | | | | | | | | | |
| `pegawai.view` | ✓ | | | | | ✓ | | | | | |
| `pegawai.create` · `.edit` | ✓ | | | | | | | | | | |
| `pegawai.delete` | | | | | | | | | | | |
| `pejabat.view` | ✓ | | ✓ | | | ✓ | | | | | |
| `pejabat.edit` | ✓ | | | | | ✓ | | | | | |
| `penomoran.view` · `.edit` | | | ✓ | | | | | | | | |
| `user.view` | ✓ | | | | | | | | | | |
| `user.create` · `.edit` · `.delete` | | | | | | | | | | | |
| `role.view` · `.create` · `.edit` · `.delete` | | | | | | | | | | | |

Baris tanpa centang (`pihak-ketiga.delete`, `kontrak.delete`, `pegawai.delete`, `user.*`, `role.*`) **hanya untuk super-admin**.

**Total 131 permission.** Semuanya akan dibuat oleh seeder `RolePermissionSeeder` (ditulis ulang) dengan `firstOrCreate`, jadi aman dijalankan berulang.

---

## 7. Keputusan yang Masih Terbuka

| # | Pertanyaan | Sementara mengikuti |
|---|---|---|
| 1 | ✅ **Diputuskan:** periode & penerbitan SPD mengikuti `periode_spd` / `penerbitan_spd` (contoh Yahukimo: bulanan, per-SKPD → 12 SPD/SKPD/tahun). Kolom `spd.id_dpa` **dihapus**; hubungan ke DPA lewat `spd_rincian`. | — |
| 2 | ✅ **Diputuskan:** `approval_log.id_pegawai` tetap NOT NULL. Setiap akun yang menyetujui dokumen wajib ditautkan ke pegawai. | — |
| 3 | ✅ **Diputuskan:** PPK-SKPD menyiapkan SPM; PA/KPA memverifikasi, menandatangani & mengirim ke BUD. | — |
| 4 | ✅ **Diputuskan:** F13 Kontrak dikelola PPK-SKPD. PPK dan PPK-SKPD = satu orang, satu jabatan `PPK_SKPD`. | — |
| 5 | ✅ **Diputuskan:** opsi A, mulai bersih (lihat §2). | — |
| 6 | Aturan pengakuan realisasi (#13 di ERD) dan view `v_realisasi_rincian`. | LS = SP2D terbit; UP/GU/TU = SPJ disahkan (sesuai catatan prototipe) |

---

## 8. Urutan Implementasi (usulan)

| Langkah | Isi |
|---|---|
| 1 ✅ | Migrasi skema (selesai, `database/migrations/2026_12_14_1000xx_*`) |
| 2 ✅ | Dokumen ini |
| 3 ✅ | Model Eloquent untuk semua tabel baru + perbaikan `User` (relasi, casts, scope tahun/unit) |
| 4 ✅ | Seeder: role & permission (§6), jabatan (9 kode), 6 tahap standar (RKPD, Renja, Murni, Pergeseran, Perubahan, Penatausahaan; dapat diubah lewat menu), periode & penerbitan SPD, pangkat golongan, satuan, kelompok standar harga. Format penomoran **tidak** di-seed: diatur per tahun lewat menu F17 |
| 5 ✅ | ETL data lama → tabel baru: `php artisan etl:legacy` (hanya TA 2026; jadwal "APBD Murni 2026 (impor SIPD)" dikunci; kepala SKPD → PA; `rka_kelompok` 2 tingkat). Membaca koneksi `legacy` (`db_spkad_lama`) |
| 6 ✅ | Fondasi: `DokumenWorkflowService` (aturan di `config/dokumen_workflow.php`), `PenomoranService` (baris template F17 + counter per unit/bulan), Gate `akses-unit` + scope `aksesUnit()`, sidebar dari `config/menu.php` (tampil bila punya permission **dan** route sudah ada). Diuji di `tests/Feature/Fondasi` |
| 7 | Refactor ke tabel baru, dipecah: |
| 7a ✅ | **Referensi** (16 halaman) memakai pola data master bersama: `MasterDataController` + `MasterDataService` + view `master-data/index` + `public/assets/js/shared/master-data.js`, route `Route::masterData()`. Nomenklatur dengan masa berlaku (default: berlaku di TA aktif), akun 6 level per TA, label & mapping SPM/kemiskinan, jabatan sistem terkunci. Diuji di `tests/Feature/Referensi` + uji browser headless |
| 7b ✅ | **Standar Harga**: kelompok (lintas tahun) dan item SSH/HSPK/ASB/SBU per TA. Kode diawali kode kelompok, otomatis bila dikosongkan (`<kelompok>.<urut 5 digit>`). Rekening belanja (akun belanja level 6) dipilih langsung di form (multi-select). Diuji di `tests/Feature/StandarHarga` + browser |
| 7c ✅ | **Penjadwalan**: tahap, sub tahap, periode RPJMD (5 tahun, tidak beririsan), jadwal (draft → aktif ↔ ditutup → dikunci; **satu jadwal aktif per TA**; izin input awal dari bawaan tahap; DPA aktif satu per TA hanya untuk jadwal dikunci), perpanjangan per unit (alasan wajib), dokumen penetapan (unggah PDF privat + unduh). `JadwalService::bolehInput()` = gerbang input untuk langkah 8. Kerangka master data: aksi baris, field tanggal/waktu/berkas, peta permission per aksi. Diuji di `tests/Feature/Penjadwalan` + browser |
| 7d ✅ | **Pengaturan**: perangkat daerah (hierarki satu tingkat SKPD → sub unit, bidang urusan maks. 3; route `pengaturan.perangkat-daerah.pilihan` = pilihan unit untuk semua form, dibatasi cakupan unit), pegawai (profil lintas tahun + penempatan per TA; NIP yang sudah ada memakai profil yang sama; NIK/NPWP terenkripsi & disamarkan bagi yang tidak berhak ubah), pejabat (hanya jabatan sistem; pegawai aktif di SKPD yang sama; PA hanya di SKPD; satu pejabat aktif per unit/periode untuk PA, KPA, PPK-SKPD, bendahara; PPKD & BUD satu se-pemda; PA/PPKD/BUD/Kuasa BUD hanya ditetapkan user `data.semua-unit`; `PejabatService::penandatangan()` = sumber penandatangan untuk langkah 12), penomoran F17 (template per jenis per TA; per unit wajib `{KODE_UNIT}`, bulanan wajib `{BULAN}`/`{BULAN_ROMAWI}`; cakupan & reset terkunci setelah ada nomor terbit), manajemen user (role tanpa `data.semua-unit` wajib tertaut pegawai; satu akun per pegawai; tidak bisa menonaktifkan/menghapus diri sendiri; minimal satu super-admin aktif), role & permission (role sistem tidak bisa diganti nama/dihapus; halaman centang permission per kelompok). Login: username **atau NIP pegawai**, akun nonaktif ditolak dan sesinya diputus; registrasi mandiri ditiadakan. Diuji di `tests/Feature/Pengaturan` + browser |
| 8 | Penganggaran, dipecah (setiap sub memakai gerbang `JadwalService::bolehInput()` dan `DokumenWorkflowService`): |
| 8a ✅ | **Renja / Sub Kegiatan** (`penganggaran.renja`): baris baru masuk jadwal **aktif** TA; unit dalam cakupan akses; sub kegiatan berlaku & aktif di TA; satu baris per jadwal-unit-sub kegiatan (baris terhapus dipulihkan); unit & sub kegiatan terkunci setelah dibuat; isi diubah hanya saat draft/ditolak dan gerbang `allow_sub_kegiatan` terbuka (sumber dana juga saat `allow_rincian_belanja`). Halaman detail: pagu indikatif (TAPD, saat jadwal aktif, ≥ pagu rincian), sumber dana (id baris dipertahankan karena dirujuk rincian/DPA), indikator kinerja, riwayat persetujuan. Ajukan (PA/KPA) mensyaratkan pagu > 0, indikator, waktu pelaksanaan, Σ sumber dana = pagu acuan (pagu rincian bila ada, selainnya pagu indikatif). Tombol toolbar "Salin dari jadwal sumber" menyalin sub kegiatan + indikator/lokasi/label/sumber dana (rincian disalin di 8b). Kode Renja lama (`Rkpd\RenjaController`, tabel lama) dihapus. Diuji di `tests/Feature/Penganggaran` + browser |
| 8b ✅ | **RKA Belanja** (`penganggaran.rka-belanja`): daftar baca saja atas baris Renja (pagu indikatif, total rincian, sisa) + halaman rincian per sub kegiatan. Kelompok 2 tingkat subtitle [#] > paket [-] (subtitle berpaket tidak menampung rincian langsung; kelompok berisi tidak dapat dihapus). Rincian dari standar harga aktif TA dokumen, akun belanja level 6 yang terpetakan (`standar_harga_rek_belanja`); harga satuan = snapshot (tidak berubah saat standar harga diubah, kecuali komponen diganti); koefisien 1–4 → `volume_total` = Π volume; `total_harga` = volume × harga × (100 + PPN)/100 dibulatkan 2 desimal, dihitung server (pratinjau di browser); sumber dana rincian harus milik dokumen; `pagu_rincian` di-cache dan **Σ rincian ≤ pagu indikatif**; `id_rincian_akar` = id sendiri. Diubah hanya saat draft/ditolak dan gerbang `allow_rincian_belanja` terbuka. Ajukan kini juga mensyaratkan tiap sumber dana = Σ rincian yang memakainya. Salin dari jadwal sumber membawa kelompok, rincian, koefisien (`id_rincian_asal`, `id_rincian_akar` dipertahankan). Kerangka data master: opsi `baca_saja`. Kode rincian lama (`Rkpd\RincianBelanjaController`, view `rkpd/renja`) dihapus. Diuji di `tests/Feature/Penganggaran` + browser |
| 8c ✅ | **Anggaran Kas (RAK)** (`penganggaran.rak`): daftar baca saja (total rincian, Σ RAK, selisih) + grid isi per sub kegiatan (rincian × 12 bulan, Σ & selisih langsung di browser). Simpan: setiap rincian yang dikirim wajib **Σ RAK = total_harga**, nilai ≥ 0, bulan 1–12; bulan bernilai 0 tidak disimpan. Bagi rata (per baris di browser atau semua di server) ke bulan pelaksanaan sub kegiatan (selainnya Januari–Desember), dihitung dalam sen dengan sisa ke bulan terakhir. Diubah hanya saat gerbang `allow_rak` terbuka dan dokumen belum ditetapkan/dikunci (boleh dilengkapi selama verifikasi, karena RAK tidak mengubah nilai rincian). Rincian yang berubah/dihapus setelah RAK diisi tampil sebagai selisih; `RakService::masalah()` dipakai cek penetapan 8f. Layout: `@stack('styles')`. Diuji di `tests/Feature/Penganggaran` + browser |
| 8d ✅ | **RKA Pendapatan & Pembiayaan** (`penganggaran.rka-pendapatan`, `penganggaran.rka-pembiayaan`): data master per baris (unit, akun level 6, uraian, nilai > 0, sumber dana opsional, keterangan) dengan dasar bersama `RkaNonBelanjaService`. Baris baru masuk jadwal aktif; unit dalam cakupan & terkunci setelah dibuat; diubah/dihapus hanya saat draft/ditolak dan gerbang `allow_rincian_belanja` terbuka (tahap input rincian berlaku untuk belanja, pendapatan, pembiayaan). Pendapatan: akun jenis pendapatan; pembiayaan: hanya akun 6.1 (penerimaan) / 6.2 (pengeluaran), satu daftar dengan kolom & filter jenis. Ajukan (PA/KPA) per baris atau tombol "Ajukan semua draft" (baris yang gagal dilewati, alasan pertama ditampilkan); workflow per baris tercatat di approval_log. Kode lama menu Pendapatan & Pembiayaan (`data_pendapatan`, `data_pembiayaan`) dihapus. Diuji di `tests/Feature/Penganggaran` + browser |
| 8e ✅ | **Verifikasi TAPD** (`penganggaran.verifikasi`): kotak masuk gabungan (UNION `sub_keg_bl`, `rka_pendapatan`, `rka_pembiayaan` lewat model baca-saja `AntrianVerifikasi`) atas dokumen non-draft TA aktif dalam cakupan unit, hanya jenis yang boleh diverifikasi user (`renja`/`rka-belanja`/`rka-pendapatan`/`rka-pembiayaan.verifikasi`). Filter jenis, jadwal, unit, status (bawaan "menunggu" = diajukan + diverifikasi), urut bawaan waktu diajukan. Aksi per baris & di halaman periksa: verifikasi (diajukan → verifikasi_tapd), validasi (→ divalidasi), tolak beralasan (→ ditolak; pengusul memperbaiki dan mengajukan ulang). Pemisahan tugas oleh `DokumenWorkflowService`; tambahan: jadwal belum dikunci. Halaman periksa: sub kegiatan (pagu, sumber dana, indikator, rincian per akun, tautan ke detail Renja/rincian RKA/RAK) atau baris pendapatan/pembiayaan. Komponen `<x-riwayat-persetujuan>` (dipakai juga di detail Renja); daftar pendapatan/pembiayaan menampilkan alasan tolak terakhir. Diuji di `tests/Feature/Penganggaran` + browser |
| 8f ✅ | **Penetapan Anggaran** (`penganggaran.penetapan`, permission `penetapan.tetapkan`): halaman per jadwal TA (bukan draft) berisi 5 langkah (jadwal ditutup → pemeriksaan tanpa masalah → dokumen ditetapkan → dokumen penetapan dicatat → dikunci), ringkasan APBD (pendapatan, belanja, surplus/defisit, pembiayaan netto, SiLPA), status dokumen per jenis, daftar masalah & peringatan per dokumen. Pemeriksaan (agregat SQL): semua dokumen harus divalidasi; tahap modul ANGGARAN: ada rincian, Σ rincian aktif = pagu rincian tersimpan, ≤ pagu indikatif, Σ sumber dana = Σ rincian, tiap sumber dana = Σ rincian yang memakainya, Σ RAK = total tiap rincian; tahap lain (Renja): pagu indikatif > 0 dan Σ sumber dana = pagu indikatif. Σ rincian < pagu indikatif hanya peringatan (sisa pagu). **Tetapkan**: jadwal harus Ditutup, tanpa masalah → semua divalidasi → ditetapkan (RAK ikut terkunci). **Kunci**: semua dokumen ditetapkan + minimal satu dokumen penetapan (Perda/Perkada) → dokumen dikunci lalu jadwal dikunci (siap dijadikan DPA aktif). Satu transaksi; tiap dokumen tercatat di approval_log. Kunci jadwal dari menu Penjadwalan ditolak bila masih ada dokumen anggaran belum dikunci. Diuji di `tests/Feature/Penganggaran` + browser |
| 8g ⏭ | **Dipindah ke langkah 14a** (Rekap & Cetak Renja/RKA). Langkah 8 selesai di 8f; lanjut ke langkah 9 |
| 9 ✅ | **Daftar DPA** (`dpa.index`): **Bentuk DPA** (`dpa.generate`) per jadwal TA yang **dikunci** dan bertahap modul ANGGARAN: satu DPA belanja per sub kegiatan dikunci (rincian aktif disalin sebagai snapshot beserta `id_rincian_asal`, `id_rincian_akar`, `id_sumberdana_subkeg`), satu DPA pendapatan & satu DPA pembiayaan per unit (satu rincian per baris RKA). Dokumen yang sudah ber-DPA dilewati sehingga pembentukan dapat diulang tanpa duplikasi. `dpa.id_unit` = unit dokumen sumber (SKPD atau sub unit) agar cakupan akses & PA/KPA sub unit berlaku. Nomor mengikuti acuan BPKAD `DPA/A.1/<kode SKPD>/<versi>/<tahun>` (`DPPA` untuk tahap PERUBAHAN; versi = urutan jadwal anggaran dikunci di TA). Alur: ajukan (PA/KPA) → verifikasi (TAPD) → sahkan (BUD, snapshot penandatangan **PPKD** aktif ke `ttd_*`, wajib sudah ditetapkan) → kunci (BUD); TAPD dapat mengembalikan ke draft dengan alasan. Aksi per baris & aksi massal per jadwal (ajukan/verifikasi/sahkan/kunci semua; yang gagal dilewati). Panel ringkasan per jadwal: **cek DPA = APBD** per jenis (nilai anggaran dikunci vs Σ DPA, jumlah dokumen belum ber-DPA) + jumlah per status. Halaman detail: rincian per akun (koefisien, harga, PPN, sumber dana), anggaran kas per bulan dari RAK, pengesah, riwayat persetujuan. **Jadikan DPA aktif** (menu Penjadwalan) kini mensyaratkan DPA jadwal sudah dibentuk dan semuanya disahkan BUD/dikunci. Kerangka data master: opsi `sebelum` (partial di atas tabel) dan `muat_ulang` pada tombol toolbar. Cetakan DPA di langkah 14b. Diuji di `tests/Feature/Dpa` |
| 10 ✅ | **SPD** (F16, F18–F20; Cetak SPD F21 di langkah 14c). **Kebijakan SPD** (`spd.kebijakan`, BUD): periode Bulan/Triwulan/Semester + level penerbitan (SKPD/program/kegiatan/sub kegiatan/rekening) per TA, pratinjau periode & jumlah SPD sah; terkunci selama TA punya SPD yang tidak dibatalkan. **Daftar SPD** (`spd.index`, penyusun SPD): header per **SKPD** (unit tanpa induk; rincian mencakup sub unitnya) per periode, pada jadwal **DPA aktif**; SKPD wajib punya DPA belanja sah; **satu SPD aktif per SKPD-periode-jadwal** (jadwal pergeseran/perubahan boleh menambah SPD pada periode yang sama); header & rincian diubah hanya saat draft, unit terkunci. **Rincian** (`spd.rincian`) diisi pada level kebijakan dari DPA belanja sah: anggaran, akumulasi SPD lain, batas, SPD periode ini, sisa; tombol "Isi sampai batas RAK". Batas per baris: **akumulasi SPD lain (bukan dibatalkan) + SPD ini ≤ RAK kumulatif s.d. akhir periode ≤ anggaran DPA**; kunci baris memakai nomenklatur (unit, sub kegiatan, akun / program / kegiatan) sehingga akumulasi berlanjut lintas versi jadwal. **Alur**: ajukan (penyusun) → otorisasi (BUD/Kuasa BUD: pelaku wajib pejabat BUD/KUASA_BUD aktif, penandatangan = pelaku, nomor resmi F17 diberikan) → kunci; kembalikan ke draft & batal wajib alasan. Ajukan/otorisasi dicek ulang (jadwal masih DPA aktif, rincian terisi, batas, satu SPD per periode); format penomoran SPD TA wajib sudah diatur. **Otorisasi SPD** (`spd.otorisasi`): daftar bawaan status diajukan. Data demo hasil ETL belum punya RAK, jadi batas SPD = 0 sampai RAK diisi. Diuji di `tests/Feature/Spd` (fixture DPA bersama `tests/Feature/Dpa/DpaTestCase`) |
| 11 ✅ | Data penatausahaan (`routes/dashboard/penatausahaan.php`, semua memakai kerangka data master). Diuji di `tests/Feature/Penatausahaan`: |
| 11a ✅ | **Bank & RKUD** (`penatausahaan.kas-daerah.bank` / `.jenis-rkud` / `.rkud`, izin `kas-daerah.view` / `.edit`): tiga menu terpisah. Kode bank & jenis unik (huruf besar), nomor RKUD unik (spasi dibuang); yang masih dirujuk tidak dapat dihapus. Route `penatausahaan.kas-daerah.bank.pilihan` = pilihan bank untuk form rekening SKPD & pihak ketiga (izin salah satu menu pemakainya) |
| 11b ✅ | **Rekening SKPD** (`penatausahaan.rekening-skpd`, ubah `rekening-skpd.edit`): per unit per TA, cakupan unit, unit terkunci setelah dibuat; nomor unik per TA; **satu rekening aktif per unit-TA** (dipakai SPP UP/GU/TU); rekening yang sudah dipakai SPP/SPM hanya boleh diubah statusnya; tombol "Salin dari TA lalu" (rekening aktif TA lalu → unit berkode sama yang belum punya rekening). **Besaran UP** (`penatausahaan.besaran-up`): satu baris per unit-TA; UP > 0; bagian UP-KKPD ≤ UP (kolom UP tunai/bank = selisihnya); bila sudah ada SPP UP (bukan dibatalkan) besaran tidak boleh di bawah Σ SPP UP dan baris tidak dapat dihapus |
| 11c ✅ | **Pihak Ketiga (F12)** (`penatausahaan.pihak-ketiga`): lintas tahun & unit; jenis rekanan/pegawai/bendahara/lainnya; NPWP 15/16 digit terenkripsi, disamarkan di daftar dan di form bagi yang tidak berhak ubah; rekening bank lengkap atau kosong semua, pasangan bank-nomor unik; hanya yang aktif ditawarkan di kontrak/SPP; yang sudah dipakai kontrak/SPP/SP2D tidak dapat dihapus (soft delete). **Tambahan:** bentuk perorangan (nama + kategori PNS/non-PNS) atau badan usaha (nama perusahaan/jasa/usaha/lainnya + nama PIC + telepon wajib; selalu non-PNS; kolom `nama` = nama badan sebagai nama tampilan dokumen); nama badan & PIC hanya terisi untuk badan usaha (dijaga CHECK `ck_pihak_ketiga_bentuk`); telepon & NIK (16 digit, terenkripsi, tersamar) opsional; filter bentuk & kategori |
| 11d ✅ | **Kontrak (F13)** (`penatausahaan.kontrak`, PPK-SKPD): per unit & sub kegiatan pada TA, cakupan unit; sub kegiatan dipilih dari DPA belanja **sah** unit pada jadwal **DPA aktif** (route `penatausahaan.kontrak.sub-kegiatan`, menampilkan anggaran DPA); kunci = nomenklatur sub kegiatan sehingga berlaku lintas versi jadwal. Nomor unik per unit-TA (termasuk yang dihapus); **Σ nilai kontrak aktif/selesai per unit-sub kegiatan ≤ anggaran DPA** (kontrak putus tidak dihitung); tanggal mulai ≤ selesai; pihak ketiga aktif. Setelah dirujuk SPP (bukan dibatalkan): unit, sub kegiatan & pihak ketiga terkunci, nilai ≥ Σ SPP, tidak dapat dihapus. Daftar menampilkan realisasi (Σ bruto SP2D terbit/cair) & sisa, terisi setelah langkah 12 |
| 12 | SPP → SPM → SP2D → SPJ, dipecah: |
| 12a ✅ | **Sisa pagu & pilih rincian DPA (F03)**: `SisaPaguService` atas rincian DPA belanja **sah** pada jadwal DPA aktif, pemakaian dihitung per `id_rincian_akar` (lintas versi jadwal). **Pagu** = `dpa_rincian.total_harga`; **realisasi** = LS: Σ `spp_rincian` SPP LS yang SP2D-nya terbit/cair + UP/GU/TU: Σ `spj_rincian` SPJ disahkan; **outstanding** = SPP LS bukan dibatalkan yang belum ber-SP2D terbit/cair + SPJ belum disahkan; **sisa** = pagu − realisasi − outstanding. SPP UP/GU/TU tidak mengurangi pagu (terserap lewat SPJ). **Posisi SPD** per SKPD induk pada level kebijakan: SPD kumulatif sah (diotorisasi/dikunci) − pemakaian seluruh rincian SKPD dengan kunci yang sama; **tersedia** = max(0, min(sisa pagu, sisa SPD)). Opsi posisi per tanggal (F15), kecualikan SPP/SPJ yang sedang diubah, cari, semua sub unit. `periksa()` / `pastikan()` = validasi beban SPP (pagu + SPD) dan SPJ (pagu saja, `cek_spd` false). Endpoint `penatausahaan.sisa-pagu.rincian` (izin `spp.create/edit`, `spj.create/edit`, atau `monitoring-pagu.view`; unit dalam cakupan) + komponen modal `<x-pilih-rincian-dpa />` & `public/assets/js/shared/pilih-rincian-dpa.js` (`PilihRincianDpa.buka({unit, kecualiSpp, batas, terpilih, pilih})`), dipasang di form SPP/SPJ pada 12b/12e. Diuji di `tests/Feature/Penatausahaan/SisaPaguTest` |
| 12b ✅ | **SPP (F01–F04)** (`penatausahaan.spp`, bendahara pengeluaran; `penatausahaan.spp.verifikasi`, PPK-SKPD, bawaan "menunggu"). **Header** (modal): unit dalam cakupan, jadwal DPA aktif, tanggal dalam TA, **SPD acuan** = SPD sah SKPD induk yang diotorisasi paling lambat tanggal SPP; unit & jenis terkunci setelah dibuat. **Per jenis**: UP tanpa rincian, Σ SPP UP ≤ besaran UP; GU = SPJ UP/GU disahkan yang belum dipakai SPP GU lain (nilai & rincian disalin dari SPJ, pagu tidak diperiksa ulang); TU & LS: rincian dipilih lewat modal F03, dibatasi **sisa pagu & sisa SPD** (`SisaPaguService`); UP/GU/TU dibayar ke rekening bendahara aktif; LS wajib pihak ketiga aktif; LS barang/jasa boleh merujuk kontrak aktif unit (pihak ketiga = pihak ketiga kontrak, rincian hanya sub kegiatan kontrak, Σ SPP kontrak ≤ nilai kontrak); **potongan pajak** khusus LS (akun utang PFK `2.1.01…` level 6, kode billing, Σ potongan < nilai SPP); nilai SPP = Σ rincian (selain UP). **Halaman rincian** (`penatausahaan.spp.rincian`): bruto/potongan/bersih, rincian, potongan, daftar masalah, riwayat persetujuan. **Alur**: ajukan (bendahara) → verifikasi → setujui (PPK-SKPD, pisah tugas, nomor F17) \| tolak beralasan → perbaiki & ajukan ulang; batal beralasan (PA/KPA, bendahara) dari status apa pun selama belum ber-SPM aktif; hapus hanya draft tanpa nomor. Ajukan/verifikasi/setujui memeriksa ulang seluruh aturan. Kerangka data master: opsi field `tampil_bila`. Diuji di `tests/Feature/Penatausahaan/SppTest` (fixture bersama `PenatausahaanTestCase`) |
| 12c ✅ | **SPM (F05–F06)** (`penatausahaan.spm`). **Antrian SPP siap SPM** (di atas Daftar SPM, hanya untuk `spm.create`): SPP `disetujui` TA aktif dalam cakupan unit tanpa SPM aktif; tombol "Siapkan SPM" (tanggal) atau modal Tambah (route `penatausahaan.spm.opsi-spp`). **Siapkan** (PPK-SKPD, draft): unit, jenis, nilai SPM = nilai SPP, potongan = Σ potongan SPP, bersih = selisih disalin dari SPP (baris SPP dikunci); yang diisi hanya tanggal SPM (dalam TA, ≥ tanggal SPP); ubah hanya saat draft; hapus hanya draft tanpa nomor. **1 SPP = 1 SPM aktif**: UNIQUE `spm.id_spp` diganti indeks biasa (migrasi `2026_12_18_100001`), SPM dibatalkan tetap tersimpan dan SPP-nya kembali ke antrian (atau dibatalkan bendahara; batal SPP ditolak selama ada SPM aktif — relasi `Spp::spmAktif()`). **Alur**: PA/KPA **kirim ke BUD** (pisah tugas dari pembuat, nomor F17 `ajukan`/`otorisasi`, aturan diperiksa ulang: SPP masih disetujui, nilai & potongan sama dengan SPP, tanggal sah, rekening bendahara masih aktif (UP/GU/TU), pihak ketiga aktif (LS)) \| **kembalikan** ke PPK-SKPD (alasan, tetap draft, ditampilkan "dikembalikan"); **batal** beralasan (PA/KPA, PPK-SKPD) dari draft/ditolak. **Halaman rincian** (`penatausahaan.spm.rincian`): bruto/potongan/bersih, rincian & potongan dari SPP, daftar masalah, riwayat persetujuan; tautan dua arah SPP ↔ SPM. Snapshot penandatangan menunggu cetak (14d). Perbaikan: cek rekening SKPD terpakai membaca `sp2d.id_rekening_skpd` (bukan kolom `spm` yang tidak ada). Diuji di `tests/Feature/Penatausahaan/SpmTest` |
| 12d ✅ | **SP2D (F07–F08c)** (`penatausahaan.sp2d`). **Antrian** di atas Daftar SP2D: **SPM menunggu BUD** (`spm.terima-bud`): SPM `diajukan_ke_bud` → **terima** (aturan SPM diperiksa ulang) \| **tolak** beralasan (lalu dibatalkan PA/KPA / PPK-SKPD; SPP kembali ke antrian SPM); **SPM siap SP2D** (`sp2d.terbitkan`): SPM `diterima_bud` TA aktif tanpa SP2D aktif. **Terbitkan** (modal antrian atau Tambah, route `penatausahaan.sp2d.opsi-spm`): yang diisi hanya tanggal SP2D (dalam TA, ≥ tanggal SPM) & **RKUD**; bruto/potongan/netto disalin dari SPM; tujuan bayar dari SPP: LS → pihak ketiga (aktif, rekening bank lengkap), UP/GU/TU → rekening bendahara (masih rekening aktif unit). Pelaku wajib pejabat **Kuasa BUD / BUD aktif** (`PejabatService::jabatanPelaku()`, juga dipakai otorisasi SPD): `id_unit_bud` = unit jabatannya, snapshot penandatangan ke `dokumen_penandatangan` (peran `kuasa_bud`/`bud`). SP2D lahir `diterbitkan` lewat `catatPembuatan` (nomor F17 + approval_log); tidak dapat diubah/dihapus (opsi kerangka `hanya_tambah`). **1 SPM = 1 SP2D aktif**: UNIQUE `sp2d.id_spm` diganti indeks (migrasi `2026_12_20_100001`), baris SPM dikunci saat terbit. **Cairkan** (Kuasa BUD): tanggal cair (≥ tanggal SP2D, ≤ hari ini) + no. referensi bank wajib (opsi aksi kerangka `isian`); dicairkan final. **Batal** (BUD/Kuasa BUD, alasan) hanya dari diterbitkan: nilai kembali ke sisa pagu (outstanding lagi), SPM kembali ke antrian siap SP2D → terbitkan ulang (nomor baru) atau **tolak** SPM diterima (diizinkan bila tanpa SP2D aktif). Realisasi LS (`SisaPaguService`) & realisasi kontrak terisi dari SP2D terbit/cair. **Halaman rincian** (`penatausahaan.sp2d.rincian`): sumber dana → penerima, bruto/potongan/netto, rincian & potongan dari SPP, penandatangan, riwayat; tautan SPM ↔ SP2D. Cetak SP2D di 14d. Diuji di `tests/Feature/Penatausahaan/Sp2dTest` |
| 12e ✅ | **SPJ (F09–F11)** (`penatausahaan.spj`, bendahara pengeluaran; `penatausahaan.spj.pengesahan`, PPK-SKPD, bawaan "diajukan"). **Header** (modal): unit dalam cakupan, jadwal DPA aktif, jenis **UP/GU** atau **TU**, periode dalam TA (awal ≤ akhir); unit & jenis terkunci; periode tidak dapat dipersempit melewati tanggal bukti. **Bukti** (halaman rincian, modal F03 `batas: 'sisa'`): per bukti satu rincian DPA belanja sah unit (boleh banyak bukti per rincian, tombol salin), tanggal dalam periode, nomor & uraian wajib, pihak ketiga opsional (aktif), nilai > 0; Σ per rincian ≤ **sisa pagu** (`SisaPaguService`, `cek_spd` false); total_spj = Σ bukti. **Kas bendahara**: UP/GU → Σ SPJ UP/GU yang belum diganti (belum dirujuk SPP GU ber-SP2D terbit/cair) ≤ Σ SP2D UP sah unit (kas UP berputar); TU → Σ SPJ TU ≤ Σ SP2D TU sah unit (`SpjService::kas()`, ditampilkan di halaman rincian). **Alur**: ajukan (bendahara, nomor F17) → sahkan (PPK-SKPD, pisah tugas, `tanggal_pengesahan` = hari ini) \| tolak beralasan (alasan di approval_log, ditampilkan) → perbaiki & ajukan ulang; ajukan & sahkan memeriksa ulang seluruh aturan; hapus hanya draft tanpa nomor. SPJ disahkan = realisasi UP/GU/TU dan (UP/GU) dasar SPP GU; tautan dua arah SPJ ↔ SPP GU, penanda "belum diajukan SPP GU". Cetak SPJ di 14d. Diuji di `tests/Feature/Penatausahaan/SpjTest` |
| 12f ⏭ | **Dipindah ke langkah 14d** (Cetak SPP/SPM/SP2D/SPJ, F14). Langkah 10–12 fokus pada pembentukan dokumen |
| 12g ✅ | **Penatausahaan Penerimaan** (§4.5b), disisipkan sebelum laporan karena LRA, BKU penerimaan & register STS bergantung padanya. Dipecah: |
| 12g1 ✅ | **Fondasi penerimaan**: role `bendahara-penerimaan` (jabatan `BP_PENERIMAAN`, akun demo `bendahara-penerimaan`) + permission `tbp.*`, `sts.*`, `sts-pengembalian.*`, `sts.terima` (Kuasa BUD), `monitoring-pendapatan.view`. `rekening_skpd.jenis` pengeluaran/penerimaan: satu rekening aktif per unit **per jenis**, jenis terkunci, `RekeningSkpdService::aktif($unit, $tahun, $jenis = 'pengeluaran')` (SPP tetap memakai rekening pengeluaran), salin TA lalu per jenis. Migrasi `2026_12_21_100001`: `tbp`, `tbp_rincian`, `sts` (jenis PENDAPATAN/SISA_UP/SISA_TU/CONTRA_POS, RKUD tujuan, rekening asal, tanggal terima, no. ref bank), `sts_rincian`; enum approval_log/penandatangan/penomoran + `tbp`, `sts`, peran `bendahara_penerimaan`. Model `Tbp`, `TbpRincian`, `Sts`, `StsRincian`, morph map, penomoran F17 (TBP & STS), aturan workflow (TBP: terbitkan, batal; STS: ajukan, terima/tolak BUD, batal), grup menu **Penatausahaan Penerimaan** + menu Realisasi Pendapatan (tampil setelah route dibuat). Diuji di `DataPenatausahaanTest` |
| 12g2 ✅ | **TBP (P01)** (`penatausahaan.tbp`, bendahara penerimaan). **Header** (modal): unit dalam cakupan, jadwal DPA aktif & unit punya DPA pendapatan sah, tanggal diterima dalam TA dan ≤ hari ini, penyetor (nama, alamat), cara terima tunai/bank, uraian; unit terkunci. **Rincian** (halaman rincian): satu baris per rekening pendapatan DPA unit (pilih dari daftar, ditampilkan anggaran & TBP lain), nilai > 0, **tidak dibatasi anggaran**; total = Σ rincian. **`RealisasiPendapatanService`**: posisi per unit + akun (kunci lintas versi DPA, rka_pendapatan tidak punya garis versi): anggaran, TBP terbit, belum disetor, STS dalam proses, realisasi (STS diterima BUD), capaian; opsi per tanggal. **Alur**: terbitkan (nomor F17, aturan diperiksa ulang) → disetor lewat STS (12g3); batal beralasan (bendahara/PA-KPA) hanya selama TBP belum masuk STS aktif; hapus hanya draft tanpa nomor. Diuji di `tests/Feature/Penatausahaan/TbpTest` |
| 12g3 ✅ | **STS pendapatan + Penerimaan Kas BUD (P02–P03)** (`penatausahaan.sts`, bendahara penerimaan; `penatausahaan.sts.penerimaan`, Kuasa BUD, bawaan "diajukan"). `StsService` sadar-jenis: PENDAPATAN → permission `sts.*`, pengembalian → `sts-pengembalian.*` (dicek service karena workflow STS satu daftar aksi; daftar per menu lewat `kelompok()`). **Header** (modal): unit dalam cakupan, jenis (terkunci), tanggal setor dalam TA ≤ hari ini, RKUD tujuan, uraian; rekening asal otomatis = rekening aktif unit sesuai jenis. **Rincian pendapatan**: centang TBP terbit unit yang bertanggal ≤ tanggal STS dan belum masuk STS aktif lain (baris dikunci); satu `sts_rincian` per rincian TBP; total = Σ; tanggal STS tidak dapat dimundurkan melewati TBP-nya. **Alur**: ajukan (nomor F17) → **terima** Kuasa BUD (pisah tugas; tanggal masuk RKUD ≥ tanggal STS & ≤ hari ini + no. referensi bank/nota kredit wajib, aksi `isian`) = **realisasi pendapatan** \| tolak beralasan → ajukan ulang atau **batal** beralasan (TBP bebas disetor lagi); hapus hanya draft tanpa nomor. Halaman rincian & route aksi bersama semua jenis STS; tautan dua arah TBP ↔ STS. Diuji di `tests/Feature/Penatausahaan/StsTest` |
| 12g4 ✅ | **STS pengembalian (P04)** (`penatausahaan.sts-pengembalian`, bendahara pengeluaran; permission baru `sts-pengembalian.view`; menu di grup Penatausahaan Pengeluaran). Halaman rincian & aksi bersama STS (12g3), diterima Kuasa BUD di Penerimaan Kas. **Sisa UP/TU**: satu nilai ≤ kas bendahara tersedia; `SpjService::kas()` kini juga mengurangi setoran sisa (STS SISA_UP/SISA_TU bukan dibatalkan) sejak STS dibuat, sehingga uang yang dikembalikan tidak dapat di-SPJ-kan. **Contra pos**: per rincian DPA belanja unit (modal F03 dengan `batas: 'realisasi'`, kolom "Dapat dikembalikan"); Σ contra pos aktif per `id_rincian_akar` ≤ realisasi bruto (LS + SPJ). Setelah **diterima BUD**, `SisaPaguService` mengurangi realisasi (kunci `contra_pos`, posisi per tanggal memakai tanggal terima) → sisa pagu kembali; Monitoring Sisa Pagu menampilkan kolom contra pos. Diuji di `tests/Feature/Penatausahaan/StsPengembalianTest` |
| 12g5 ✅ | **Monitoring Realisasi Pendapatan (P05)** (route `monitoring.realisasi-pendapatan`, `monitoring-pendapatan.view`; `MonitoringPendapatanService` di atas `RealisasiPendapatanService`): per **rekening pendapatan** satu unit atau **rekap per unit** ber-DPA pendapatan sah (hanya pengguna semua unit, jadi bawaannya; baris rekap menaut ke rincian unit). Kolom: anggaran, TBP diterima, belum disetor, STS dalam proses, realisasi (STS diterima BUD), sisa target (negatif = melampaui), % capaian. Filter unit (dalam cakupan; di luar → 404), **posisi per tanggal**, cari rekening. **Dashboard Penatausahaan**: kartu "Pendapatan diterima BUD" (bagi yang dapat melihat TBP/monitoring pendapatan) + tugas TBP draft, TBP belum disetor, STS pendapatan/pengembalian draft-ditolak, STS menunggu diterima. Diuji di `tests/Feature/Penatausahaan/MonitoringPendapatanTest` |
| 12h ✅ | **Penatausahaan Pembiayaan** (§4.5c; keputusan 21-12-2026). Dipecah: |
| 12h1 ✅ | **Fondasi pembiayaan** (migrasi `2026_12_22_100002`, diuji di `tests/Feature/Penatausahaan/PembiayaanFondasiTest`): tabel `penerimaan_pembiayaan`; `spp.jenis` + `LS_PEMBIAYAAN` & kolom dokumen dasar SPP; enum approval_log/penomoran + `penerimaan_pembiayaan`; model, morph map, penomoran F17, alur workflow, permission `penerimaan-pembiayaan.*` & `monitoring-pembiayaan.view`, grup menu Penatausahaan Pembiayaan |
| 12h2 ✅ | **Penerimaan Pembiayaan (PB01)** (`PenerimaanPembiayaanService`, `RealisasiPembiayaanService`; diuji di `PenerimaanPembiayaanTest`): daftar & form per rekening 6.1 DPA pembiayaan sah, ajukan (Kuasa BUD) → sahkan/tolak (BUD) → batal; realisasi penerimaan pembiayaan |
| 12h3 ✅ | **SPP LS Pembiayaan (PB02)** (diuji di `SppPembiayaanTest`; batas SPD menyusul 12h4): jenis SPP baru pada unit pemilik DPA pembiayaan, rincian rekening 6.2 dibatasi sisa pagu pembiayaan, pihak ketiga & dokumen dasar wajib; diteruskan SPM & SP2D yang ada |
| 12h4 ✅ | **SPD pengeluaran pembiayaan** (satu SPD SKPKD; baris `spd_rincian.level = pembiayaan` per rekening 6.2, batas anggaran DPA pembiayaan; diuji di `SppPembiayaanTest`): rincian SPD unit SKPKD mencakup rekening 6.2 DPA pembiayaan; SPP LS Pembiayaan dibatasi sisa SPD |
| 12h5 ✅ | **Monitoring Realisasi Pembiayaan (PB03)** (`MonitoringPembiayaanService`; menu Monitoring & Laporan → Realisasi Pembiayaan; kartu pembiayaan netto & antrian penerimaan pembiayaan di Dashboard Penatausahaan) + pembiayaan netto di dashboard |
| 12i ✅ | **Anggaran Kas Pemerintah Daerah (AKPD)** (F16b, acuan SIPD-RI), disisipkan sebelum laporan karena batas SPD & laporan anggaran kas memakainya. Hanya Kuasa BUD / BUD / super-admin; dibuka per SKPD. Dipecah: |
| 12i1 ✅ | **Fondasi AKPD belanja** (route `spd.akpd.index`, `AkpdService`; diuji di `tests/Feature/Spd/AkpdTest`): tabel `akpd` (per jadwal DPA aktif × SKPD × jenis, status dibuka/dikunci/divalidasi) & `akpd_rincian` (rincian DPA × bulan), alur `akpd` di workflow, permission `akpd.*`, menu; daftar SKPD ber-DPA belanja sah (anggaran DPA, RAK, AKPD, status) + aksi **Buka** (RAK disalin) |
| 12i2 ✅ | **Perbaikan AKPD belanja** (route `spd.akpd.rincian`, simpan `akpd.edit`): halaman per SKPD berisi ringkasan (anggaran DPA, RAK, AKPD, selisih), daftar masalah, **posisi per bulan** (RAK, AKPD, AKPD kumulatif, SPD terbit kumulatif pada bulan akhir periode), daftar sub kegiatan (anggaran, RAK, AKPD, jumlah rincian belum sesuai; sub unit ditandai) dan **grid satu sub kegiatan** (rincian × 12 bulan; sel yang berbeda dari RAK ditandai, RAK asal di tooltip; Σ & selisih langsung di browser; isi dari RAK; bagi rata per baris / sub kegiatan ke bulan pelaksanaan). Simpan hanya saat **dibuka**: tiap rincian yang dikirim Σ 12 bulan = anggaran rincian DPA, nilai ≥ 0, bulan 1–12, rincian harus milik DPA belanja SKPD; **AKPD kumulatif s.d. akhir periode ≥ SPD kumulatif** (SPD diajukan/diotorisasi/dikunci, pada level kebijakan SPD). Diuji di `tests/Feature/Spd/AkpdTest` |
| 12i3 ✅ | **Kunci & validasi AKPD belanja** (route `spd.akpd.aksi`): tombol di halaman rincian menurut status & permission — **kunci** (dibuka → dikunci, `akpd.kunci`), **buka ulang** (dikunci → dibuka, `akpd.buka`, alasan), **validasi** (dikunci → divalidasi, `akpd.validasi` = BUD), **batal validasi** (divalidasi → dibuka, alasan); tercatat di approval_log, alasan terakhir di `akpd.alasan`. Kunci & validasi mensyaratkan jadwal AKPD masih DPA aktif, Σ AKPD tiap rincian = anggaran DPA, tanpa SPD terbit yang melebihi AKPD. **SPD membaca AKPD tervalidasi** sebagai batas anggaran kas (`SpdService::sumberKas()`/`dasarDpa()`: AKPD per rincian DPA bila SKPD punya AKPD divalidasi pada jadwal SPD, selainnya RAK penetapan); halaman SPD menyebut sumbernya (RAK/AKPD) pada kolom batas, tombol isi & pesan galat. **Rekap per bulan** (tab di Daftar AKPD, `?tampil=bulan`): SKPD × 12 bulan + jumlah, sumber AKPD (bila sudah dibuka) atau RAK. Diuji di `tests/Feature/Spd/AkpdTest` |
| 12i4 ✅ | **AKPD pendapatan** (tab "AKPD Pendapatan" di Daftar AKPD, `?jenis=pendapatan`; `AkpdService` sadar-jenis): per SKPD (+ sub unit) ber-DPA pendapatan sah pada jadwal DPA aktif; rincian = rekening DPA pendapatan × 12 bulan. RKA pendapatan tidak punya rencana per bulan, jadi saat **dibuka nilai awal dibagi rata Januari–Desember** (sen, sisa ke Desember). Grid seluruh rekening tanpa sub kegiatan (sub unit ditandai), simpan Σ = anggaran, bagi rata semua / per baris; tanpa batas SPD. Posisi per bulan: AKPD, kumulatif, **realisasi** (STS pendapatan diterima BUD menurut bulan tanggal terima) & kumulatifnya. Alur kunci/validasi sama dengan belanja; AKPD pendapatan tidak memengaruhi SPD. Rekap per bulan per jenis. Diuji di `tests/Feature/Spd/AkpdTest` |
| 12i5 ✅ | **AKPD pembiayaan**: rencana kas penerimaan (6.1) & pengeluaran (6.2) pembiayaan per bulan, alur sama (dibuka dibagi rata Jan–Des); rekening 6.2 dijaga terhadap SPD pembiayaan terbit; AKPD pembiayaan divalidasi = batas anggaran kas baris pembiayaan SPD; posisi per bulan dipisah penerimaan (6.1), pengeluaran (6.2) & netto untuk AKPD dan realisasi (penerimaan disahkan; SP2D LS Pembiayaan) + SPD pembiayaan kumulatif (diuji di `SppPembiayaanTest::test_akpd_pembiayaan`) |
| 13 | Dashboard, Monitoring Sisa Pagu (F15), Laporan, dipecah: |
| 13a ✅ | **Dashboard Penatausahaan (F00)** (`penatausahaan.dashboard`, `penatausahaan.view`; `DashboardPenatausahaanService`): TA aktif, dibatasi cakupan unit. **Kartu**: SPP menunggu verifikasi (diajukan/diverifikasi PPK), SPM menunggu BUD, SP2D terbit bulan ini (terbit/cair, netto), SPJ UP/GU disahkan belum di-GU-kan — jumlah & nilai. **Tugas saya**: antrian per permission yang dimiliki user (SPD draft/menunggu otorisasi, SPP draft/ditolak, SPP menunggu verifikasi, SPJ siap SPP GU, SPP disetujui menunggu SPM, SPM draft menunggu PA/KPA, SPM menunggu diterima BUD, SPM diterima menunggu SP2D, SP2D belum cair, SPJ draft/ditolak, SPJ menunggu pengesahan), hanya yang > 0, tautan ke halaman terkait. **Grafik** ApexCharts: Σ netto SP2D sah per bulan, LS vs UP/GU/TU. Diuji di `tests/Feature/Penatausahaan/DashboardPenatausahaanTest` |
| 13b ✅ | **Dashboard Anggaran** (route `home`; `DashboardAnggaranService`): angka statis tampilan lama diganti data pada **jadwal acuan** TA aktif (bawaan DPA aktif → jadwal bukan draft terbaru → terbaru; pilih lewat `?jadwal=`), dibatasi cakupan unit. Kartu: jadwal acuan (status, terakhir diubah), anggaran **SPM** & **kemiskinan ekstrem** (Σ pagu sub kegiatan yang dipetakan di `mapping_spm_subkegiatan` / `mapping_kemiskinan_subkegiatan`), pendapatan, belanja (pagu acuan) + surplus/defisit, pembiayaan netto + SiLPA, jumlah SKPD/sub unit, data referensi & jenis rekening, belanja hibah/bansos/bantuan keuangan (Σ rincian aktif). **Progres status** Sub Kegiatan/RKA Pendapatan/RKA Pembiayaan per status + jumlah menunggu verifikasi TAPD. **Pagu indikatif vs rincian per SKPD** (sub unit digabung ke induk): pagu, rincian, sisa, % terinci. Diuji di `tests/Feature/Dashboard/HomeTest` |
| 13c ✅ | **Monitoring Sisa Pagu (F15)** (route `monitoring.sisa-pagu`, `monitoring-pagu.view`; `MonitoringSisaPaguService` di atas `SisaPaguService`): dikelompokkan per **sub kegiatan / rekening / sumber dana / rincian DPA**, dan **rekap per SKPD** (hanya untuk pengguna `data.semua-unit`, jadi tampilan bawaannya). Kolom: pagu, realisasi LS (SP2D terbit/cair), realisasi SPJ (disahkan), outstanding, sisa, % serapan; per rincian ada juga sisa SPD & tersedia. **Posisi SPD** dihitung di tingkat SKPD: SPD kumulatif sah, terpakai, sisa. Filter: unit (pilihan dibatasi cakupan, unit di luar cakupan → 404; bawaan SKPD user), sertakan sub unit, **posisi per tanggal**, cari. Diuji di `tests/Feature/Penatausahaan/MonitoringSisaPaguTest` |
| 13d | **Laporan** Anggaran & Penatausahaan, dipecah (register SPP/SPM/SP2D/SPJ dikerjakan di 14g; PDF resmi bertanda tangan di langkah 14; di sini tampilan layar + unduh CSV untuk Excel): |
| 13d1 ✅ | **Laporan Anggaran – Rekap APBD** (route `laporan.anggaran.index`, `laporan-anggaran.view`; `LaporanAnggaranService`): pada jadwal acuan Dashboard Anggaran (bisa dipilih), dibatasi cakupan unit, filter satu unit beserta sub unitnya. Ringkasan pendapatan, belanja, surplus/defisit, pembiayaan netto, SiLPA. Rekap per **SKPD** (pendapatan, belanja, penerimaan & pengeluaran pembiayaan; sub unit digabung ke induk), **urusan → bidang urusan**, **program → kegiatan**, **akun** (struktur APBD level 1–3; baris 6 = pembiayaan netto), **sumber dana** (dari rincian aktif), **label** (prioritas / SPM / kemiskinan ekstrem; tidak aditif, ditambah ringkasan berlabel & tanpa label). Belanja = pagu acuan sub kegiatan (Σ rincian aktif, atau pagu indikatif bila belum dirinci; yang belum dirinci tampil sebagai baris tersendiri pada rekap akun & sumber dana agar total tetap sama). Unduh **CSV** (BOM UTF-8, pemisah titik koma, desimal koma: langsung rapi di Excel berlokal Indonesia) |
| 13d2 | Perbandingan antar jadwal (murni vs pergeseran/perubahan) |
| 13d3 | Laporan Realisasi Anggaran (LRA) |
| 13d4 | Laporan Penatausahaan: realisasi per SKPD & sumber dana, rekap potongan pajak |
| 14 | **Dokumen & Cetakan**, tahap tersendiri, dipecah per dokumen. Setiap sub dikerjakan setelah langkah sumber datanya selesai (14a setelah 8, 14b setelah 9, 14c setelah 10, 14d–14g setelah 12). Pola bersama: pilih unit (dibatasi cakupan), parameter cetak (periode/tanggal, penandatangan dari `PejabatService::penandatangan()`), pratinjau, cetak/unduh PDF; Excel bila acuan menyediakan. Inventaris: §8.1 |
| 14a | **Rekap & Cetak Renja/RKA** (dahulu 8g): rekap per SKPD/program/kegiatan/sub kegiatan/akun/sumber dana; cetak RKA-SKPD, rincian, pendapatan & pembiayaan (PDF). **Template lama (`resources/views/rkpd/dokumen-anggaran/*/pdf.blade.php`) sudah final**: style, layout, atribut, item & parameter cetak (tanggal, nama & NIP penandatangan) diikuti apa adanya; hanya sumber data diganti ke tabel baru (template lama masih membaca `data_*`). Cetakan: Renja OPD, RKA-SKPD, Rekap RKA-Belanja, RKA-Belanja rincian per sub kegiatan, RKA-Pendapatan, RKA-Pembiayaan, masing-masing dicetak sendiri (tidak ada cetakan gabungan). Termasuk data **susunan TAPD** (ketua, wakil, sekretaris, anggota) untuk tabel TAPD di cetakan, dipakai juga oleh DPA. Ringkasan Paket (`cetakan/ringkasan_paket_v3.blade.php`) tidak dipakai; format SIPD `cetakan/penganggaran/1.html` hanya contoh. Inventaris: §8.1 |
| 14b | **Cetak DPA**: halaman-halaman DPA mengikuti PDF BPKAD (persetujuan rekapitulasi, sampul, ringkasan DPA-SKPD, daftar TAPD, DPA-Belanja, DPA-Rincian Belanja, DPA-Pembiayaan, alokasi kas, formulir RAK); memakai susunan TAPD dari 14a |
| 14c | **Cetak SPD (F21)**: surat SPD + lampiran sampai level rekening, snapshot penandatangan. **Menunggu template** dari pengguna |
| 14d | **Cetak SPP/SPM/SP2D/SPJ (F14)**: snapshot penandatangan dari `PejabatService::penandatangan()`. **Menunggu template** dari pengguna |
| 14e | **BKU & buku pembantu**: Buku Kas Umum SKPD per periode (tanggal, no. bukti, uraian, penerimaan, pengeluaran, saldo; saldo sebelumnya; rincian saldo kas bendahara: TU, UP tunai/bank, GU KKPD, sisa tahun lalu; disetujui PA, disiapkan bendahara pengeluaran) + buku pembantu bank, kas tunai, pajak, panjar, SRO, KKPD. Acuan: `docs/BKU/*.png` |
| 14f | **LPJ Bendahara**: LPJ UP/GU, LPJ TU, LPJ administratif & fungsional. Bukan sekadar cetakan: punya workflow (aktif → diverifikasi PPK-SKPD → divalidasi PA/KPA; ditolak/dihapus), nomor LPJ dari penomoran F17, nilai yang dikeluarkan; sisa dana TU disetor lewat STS. Acuan: `docs/LPJ_Bendahara/*.png` |
| 14g | **Register**: laporan register per jenis dokumen (SPP/SPM/SP2D/…), penanggung jawab (SKPD) dan jenis register (transaksi), periode tanggal; kolom no., tanggal, nomor, unit, penerima, keterangan, jenis, bruto/potongan/neto, total; ditandatangani Kuasa BUD. Acuan: `docs/Register/*.png` |

### 8.1 Inventaris Cetakan (diperiksa 15-12-2026)

| Modul | Cetakan | Acuan di project | Status |
|---|---|---|---|
| RKA (14a) | RKA-SKPD (ringkasan pendapatan & belanja) | `rkpd/dokumen-anggaran/rka-skpd/pdf.blade.php` | template final, data dipindah ke tabel baru |
| RKA (14a) | Rekapitulasi RKA-Belanja SKPD | `rkpd/dokumen-anggaran/rka-rekapbelanja/pdf.blade.php` | idem |
| RKA (14a) | RKA-Pendapatan SKPD | `rkpd/dokumen-anggaran/rka-pendapatan/pdf.blade.php` | idem |
| RKA (14a) | RKA-Pembiayaan SKPD | `rkpd/dokumen-anggaran/rka-pembiayaan/pdf.blade.php` | idem |
| RKA (14a) | RKA-Belanja SKPD rincian per sub kegiatan (cetak dari baris sub kegiatan; tanggal, nama & NIP penandatangan) | `rkpd/renja/cetak-rincian.blade.php` + `partials/modal-cetak-rincian.blade.php`: **terhapus di langkah 8a (commit `4a4e5c9`), dipulihkan dari `4a4e5c9~1` di langkah 14a** | template final, data dipindah ke tabel baru |
| Renja (14a) | Renja OPD per SKPD (indikator, target, pagu indikatif, lokasi, sumber dana, prioritas, prakiraan maju) | `rkpd/renja/pdf.blade.php`: **terhapus di langkah 8a, dipulihkan dari `4a4e5c9~1` di langkah 14a** | template final, data dipindah ke tabel baru |
| DPA (14b) | Acuan: PDF BPKAD `cetakan/5.02.0.00.0.00.27.0000 BADAN PENGELOLAAN KEUANGAN DAN ASET DAERAH.pdf` (DPA gabungan). Halaman: persetujuan rekapitulasi, sampul, ringkasan DPA-SKPD, daftar TAPD, DPA-Belanja (rekap + penarikan per bulan), DPA-Rincian Belanja, DPA-Pembiayaan, alokasi kas, formulir RAK pendapatan & pengeluaran pembiayaan | PDF BPKAD 154 halaman + `cetakan/*.html`, `cetakan/penatausahaan/*.html` | acuan tersedia |
| SPD (14c) | Surat SPD + lampiran | prototipe drawio F21 | ditunda, menunggu template |
| SPP/SPM/SP2D/SPJ (14d) | Dokumen F14 | prototipe drawio | ditunda, menunggu template |
| BKU (14e) | BKU SKPD + buku pembantu bank, kas tunai, pajak, panjar, SRO, KKPD | tangkapan layar SIPD `docs/BKU/*.png` | acuan tersedia |
| LPJ (14f) | LPJ UP/GU, TU, administratif, fungsional | tangkapan layar SIPD `docs/LPJ_Bendahara/*.png` | acuan tersedia |
| Register (14g) | Register SPP/SPM/SP2D per periode | tangkapan layar SIPD `docs/Register/*.png` | acuan tersedia |
| — | Ringkasan Paket | `cetakan/ringkasan_paket_v3.blade.php` | tidak dipakai |
