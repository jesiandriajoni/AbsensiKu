# Business Requirement Document (BRD)
## Sistem Absensi Karyawan

**Versi Dokumen:** 1.0  
**Tanggal:** 30 November 2026  
**Disusun oleh:** IT Project Manager & Business Analyst  
**Konteks Proyek:** Pengembangan aplikasi web Sistem Absensi Karyawan berbasis Laravel dan MySQL.

---

## 1. Ringkasan Eksekutif & Tujuan Bisnis

### 1.1 Latar Belakang
Proses pencatatan kehadiran karyawan yang masih dilakukan secara manual atau tersebar berisiko menimbulkan ketidakakuratan data, keterlambatan rekapitulasi bulanan, serta kesulitan dalam memantau kedisiplinan dan pengajuan izin/cuti karyawan. Untuk meningkatkan efisiensi operasional HRD dan transparansi data kehadiran, perusahaan membutuhkan **Sistem Absensi Karyawan** berbasis web yang terpusat, akurat, dan mudah digunakan.

### 1.2 Tujuan Bisnis
1. **Digitalisasi Pencatatan Kehadiran:** Menggantikan pencatatan absensi manual menjadi sistem digital yang mencatat waktu masuk (*clock-in*) dan pulang (*clock-out*) secara *real-time*.
2. **Efisiensi Rekapitulasi HRD:** Mempercepat proses rekapitulasi data kehadiran bulanan untuk keperluan evaluasi kinerja maupun dasar perhitungan *payroll*.
3. **Transparansi & Akuntabilitas:** Memberikan visibilitas langsung kepada karyawan terkait riwayat kehadiran dan status pengajuan izin/cuti mereka sendiri.
4. **Pengelolaan Izin & Cuti Terstruktur:** Menyediakan alur pengajuan dan persetujuan izin, sakit, dan cuti secara terpusat dengan jejak audit yang jelas.

### 1.3 Metrik Keberhasilan (Success Metrics)
- **Waktu Rekapitulasi:** Proses rekapitulasi absensi bulanan berkurang minimal **80%** dibandingkan proses manual.
- **Tingkat Adopsi Pengguna:** ≥ **95%** karyawan aktif melakukan pencatatan absensi melalui sistem dalam 1 bulan pertama implementasi.
- **Akurasi Data:** **0%** duplikasi pencatatan *clock-in* atau *clock-out* pada hari dan shift yang sama.
- **Waktu Proses Pengajuan:** Rata-rata waktu persetujuan izin/cuti dapat dipantau dan diselesaikan dalam ≤ **1 hari kerja**.

---

## 2. Ruang Lingkup (Scope)

### 2.1 In-Scope (Termasuk dalam Proyek)
1. **Autentikasi & Manajemen Sesi:** Login, logout, dan pengelolaan profil/kata sandi mandiri oleh pengguna.
2. **Manajemen Data Master:** Pengelolaan data karyawan, departemen/divisi, dan jabatan oleh Admin/HRD.
3. **Manajemen Jadwal & Jam Kerja (Shift):** Pengaturan jam kerja standar/shift dan penetapan jadwal kerja karyawan.
4. **Pencatatan Absensi Harian:** Fitur *Clock-In* dan *Clock-Out* oleh karyawan, beserta penentuan status kehadiran otomatis (Hadir, Terlambat, Pulang Cepat, Tidak Hadir).
5. **Manajemen Izin, Sakit & Cuti:** Pengajuan ketidakhadiran oleh karyawan dan proses persetujuan/penolakan oleh Admin/HRD.
6. **Dashboard & Monitoring:** Ringkasan statistik kehadiran harian/bulanan untuk Admin/HRD dan ringkasan pribadi untuk karyawan.
7. **Laporan & Ekspor Data:** Rekapitulasi absensi berdasarkan rentang tanggal, departemen, atau karyawan, serta ekspor laporan ke format standar (Excel/CSV dan PDF).

### 2.2 Out-of-Scope (Di Luar Lingkup Proyek Saat Ini)
1. **Perhitungan Gaji (*Payroll*) Otomatis:** Sistem hanya menyediakan data rekap kehadiran; kalkulasi gaji, pajak (PPh 21), dan BPJS berada di luar cakupan.
2. **Integrasi Perangkat Keras Biometrik:** Integrasi langsung ke mesin *fingerprint* atau *face recognition* fisik tidak termasuk dalam fase ini.
3. **Aplikasi Mobile Native (Android/iOS):** Sistem diakses melalui web browser (*responsive web*), bukan aplikasi mobile native terpisah.
4. **Manajemen Rekrutmen & Penilaian Kinerja (KPI):** Tidak termasuk modul HRIS di luar absensi dan cuti.

---

## 3. User Personas & Hak Akses

| Peran (Role) | Deskripsi Persona | Hak Akses Utama |
| :--- | :--- | :--- |
| **Admin / HRD** | Staf HRD atau administrator sistem yang mengelola data kepegawaian dan memantau kedisiplinan perusahaan. | - Mengelola master data karyawan, departemen, dan jabatan.<br>- Mengatur jadwal kerja / shift dan hari libur.<br>- Melihat dashboard kehadiran seluruh karyawan.<br>- Menyetujui atau menolak pengajuan izin, sakit, dan cuti.<br>- Melakukan koreksi data absensi (dengan catatan alasan).<br>- Melihat dan mengekspor laporan rekapitulasi absensi. |
| **Karyawan** | Seluruh pegawai aktif perusahaan yang wajib mencatat kehadiran setiap hari kerja. | - Melakukan login dan memperbarui kata sandi pribadi.<br>- Melakukan *Clock-In* dan *Clock-Out* harian.<br>- Melihat riwayat dan ringkasan absensi pribadi.<br>- Mengajukan permohonan izin, sakit, atau cuti.<br>- Melihat status persetujuan pengajuan pribadi. |

> **Catatan:** Peran tambahan seperti *Manager/Atasan Langsung* (untuk persetujuan berjenjang per departemen) dicatat pada bagian *Assumptions & Open Questions* untuk konfirmasi lebih lanjut.

---

## 4. Functional Requirements & User Stories

### Epic 1: Autentikasi & Manajemen Akun

#### US-1.1: Login ke Sistem
- **User Story:** Sebagai Pengguna (Admin/HRD atau Karyawan), saya ingin masuk ke sistem menggunakan kredensial yang valid agar dapat mengakses fitur sesuai hak akses saya.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Login berhasil dengan kredensial valid**
    - **Given** pengguna berada di halaman login dan memiliki akun berstatus aktif
    - **When** pengguna memasukkan email/username dan kata sandi yang benar lalu menekan tombol masuk
    - **Then** sistem mengarahkan pengguna ke halaman dashboard sesuai perannya (Admin/HRD atau Karyawan)
  - **Scenario 2: Login gagal karena kredensial salah atau akun nonaktif**
    - **Given** pengguna berada di halaman login
    - **When** pengguna memasukkan kata sandi yang salah atau menggunakan akun berstatus nonaktif
    - **Then** sistem menolak akses dan menampilkan pesan kesalahan yang jelas tanpa membocorkan detail akun

#### US-1.2: Logout & Ganti Kata Sandi
- **User Story:** Sebagai Pengguna, saya ingin dapat keluar dari sistem dan mengganti kata sandi saya sendiri agar keamanan akun tetap terjaga.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Logout berhasil**
    - **Given** pengguna sedang dalam sesi login aktif
    - **When** pengguna menekan tombol keluar (logout)
    - **Then** sistem mengakhiri sesi pengguna dan mengarahkan kembali ke halaman login
  - **Scenario 2: Ganti kata sandi berhasil**
    - **Given** pengguna berada di halaman profil/pengaturan akun
    - **When** pengguna memasukkan kata sandi lama yang benar serta kata sandi baru yang memenuhi kriteria keamanan dan konfirmasi yang cocok
    - **Then** sistem memperbarui kata sandi dan menampilkan konfirmasi keberhasilan

---

### Epic 2: Manajemen Master Data Karyawan & Organisasi

#### US-2.1: Pengelolaan Departemen & Jabatan
- **User Story:** Sebagai Admin/HRD, saya ingin menambah, mengubah, dan menonaktifkan data departemen dan jabatan agar struktur organisasi di sistem sesuai dengan kondisi perusahaan.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Menambah departemen baru**
    - **Given** Admin/HRD berada di menu manajemen departemen
    - **When** Admin/HRD mengisi nama departemen yang belum terdaftar dan menyimpannya
    - **Then** departemen baru tersimpan dan tampil pada daftar pilihan saat pendaftaran karyawan
  - **Scenario 2: Mencegah penghapusan departemen yang masih memiliki karyawan aktif**
    - **Given** suatu departemen masih terhubung dengan satu atau lebih karyawan aktif
    - **When** Admin/HRD mencoba menghapus departemen tersebut
    - **Then** sistem menolak penghapusan dan menampilkan pesan bahwa departemen masih digunakan

#### US-2.2: Pengelolaan Data Karyawan
- **User Story:** Sebagai Admin/HRD, saya ingin mengelola data profil karyawan (tambah, lihat, ubah, nonaktifkan) agar seluruh pegawai memiliki akun dan identitas yang valid untuk absensi.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Menambahkan karyawan baru**
    - **Given** Admin/HRD berada di halaman manajemen karyawan
    - **When** Admin/HRD melengkapi data wajib (NIP/ID Karyawan, Nama Lengkap, Email, Departemen, Jabatan, Status Aktif) dengan NIP dan Email yang unik lalu menyimpan
    - **Then** data karyawan dan akun akses berhasil dibuat serta muncul pada daftar karyawan
  - **Scenario 2: Menonaktifkan karyawan (Resign/Nonaktif)**
    - **Given** seorang karyawan sudah terdaftar di sistem
    - **When** Admin/HRD mengubah status karyawan menjadi nonaktif
    - **Then** karyawan tersebut tidak dapat lagi login atau melakukan absensi, namun riwayat absensi sebelumnya tetap tersimpan untuk keperluan audit dan laporan

---

### Epic 3: Manajemen Shift & Jadwal Kerja

#### US-3.1: Pengaturan Jam Kerja / Shift
- **User Story:** Sebagai Admin/HRD, saya ingin mendefinisikan template jam kerja/shift (jam masuk, jam pulang, dan batas toleransi keterlambatan) agar sistem dapat mengevaluasi status kehadiran karyawan secara otomatis.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Membuat template shift valid**
    - **Given** Admin/HRD berada di menu pengaturan shift
    - **When** Admin/HRD mengisi nama shift, jam masuk, jam pulang, dan batas toleransi keterlambatan (dalam menit) lalu menyimpan
    - **Then** template shift tersimpan dan dapat ditetapkan ke karyawan
  - **Scenario 2: Menetapkan shift ke karyawan**
    - **Given** template shift sudah tersedia dan karyawan berstatus aktif
    - **When** Admin/HRD menetapkan shift tertentu kepada satu atau beberapa karyawan
    - **Then** aturan jam masuk dan jam pulang pada shift tersebut berlaku sebagai acuan absensi karyawan bersangkutan

---

### Epic 4: Pencatatan Absensi Harian

#### US-4.1: Clock-In (Absen Masuk)
- **User Story:** Sebagai Karyawan, saya ingin melakukan *Clock-In* saat mulai bekerja agar kehadiran dan ketepatan waktu saya tercatat di sistem.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Clock-In tepat waktu**
    - **Given** karyawan telah login, memiliki jadwal kerja pada hari ini, dan belum melakukan *Clock-In* hari ini
    - **When** karyawan menekan tombol *Clock-In* pada atau sebelum batas waktu masuk (termasuk toleransi keterlambatan)
    - **Then** sistem mencatat waktu *Clock-In*, menetapkan status kehadiran sebagai "Hadir", dan menonaktifkan tombol *Clock-In* untuk hari tersebut
  - **Scenario 2: Clock-In terlambat**
    - **Given** karyawan telah login dan belum melakukan *Clock-In* hari ini
    - **When** karyawan menekan tombol *Clock-In* melewati batas waktu masuk dan toleransi keterlambatan
    - **Then** sistem mencatat waktu *Clock-In*, menghitung durasi keterlambatan, dan menetapkan status kehadiran sebagai "Terlambat"
  - **Scenario 3: Mencegah Clock-In ganda**
    - **Given** karyawan sudah melakukan *Clock-In* pada hari yang sama
    - **When** karyawan mengakses halaman absensi
    - **Then** tombol *Clock-In* tidak tersedia/nonaktif dan sistem menampilkan waktu *Clock-In* yang sudah tercatat

#### US-4.2: Clock-Out (Absen Pulang)
- **User Story:** Sebagai Karyawan, saya ingin melakukan *Clock-Out* saat selesai bekerja agar waktu kepulangan dan total jam kerja harian saya tercatat.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Clock-Out normal**
    - **Given** karyawan sudah melakukan *Clock-In* pada hari ini dan belum melakukan *Clock-Out*
    - **When** karyawan menekan tombol *Clock-Out* pada atau setelah jam pulang yang ditentukan
    - **Then** sistem mencatat waktu *Clock-Out* dan menghitung total durasi kerja harian
  - **Scenario 2: Clock-Out sebelum jam pulang**
    - **Given** karyawan sudah melakukan *Clock-In* pada hari ini
    - **When** karyawan menekan tombol *Clock-Out* sebelum jam pulang yang ditentukan
    - **Then** sistem mencatat waktu *Clock-Out* dan menandai catatan tambahan "Pulang Cepat"
  - **Scenario 3: Clock-Out tanpa Clock-In**
    - **Given** karyawan belum melakukan *Clock-In* pada hari ini
    - **When** karyawan mengakses halaman absensi
    - **Then** sistem tidak mengizinkan aksi *Clock-Out*

#### US-4.3: Koreksi Data Absensi oleh Admin/HRD
- **User Story:** Sebagai Admin/HRD, saya ingin dapat mengoreksi data absensi karyawan (misal karena lupa *Clock-Out* atau kendala teknis) dengan menyertakan alasan agar data rekapitulasi tetap akurat.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Koreksi absensi berhasil**
    - **Given** Admin/HRD membuka detail absensi seorang karyawan pada tanggal tertentu
    - **When** Admin/HRD memperbarui jam masuk/pulang atau status kehadiran serta mengisi catatan alasan koreksi lalu menyimpan
    - **Then** sistem memperbarui data absensi, merekalkulasi status/durasi kerja, dan menyimpan riwayat perubahan (siapa yang mengubah dan alasannya)

---

### Epic 5: Pengajuan & Persetujuan Izin / Cuti / Sakit

#### US-5.1: Pengajuan Izin, Sakit, atau Cuti oleh Karyawan
- **User Story:** Sebagai Karyawan, saya ingin mengajukan permohonan izin, sakit, atau cuti melalui sistem agar ketidakhadiran saya tercatat resmi dan tidak dianggap alfa.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Pengajuan berhasil dikirim**
    - **Given** karyawan berada di halaman pengajuan izin/cuti
    - **When** karyawan memilih jenis pengajuan (Izin/Sakit/Cuti), mengisi rentang tanggal yang valid (tanggal mulai ≤ tanggal selesai), mengisi alasan, dan (opsional) melampirkan dokumen pendukung lalu mengirim
    - **Then** sistem menyimpan pengajuan dengan status awal "Menunggu Persetujuan" (Pending)
  - **Scenario 2: Validasi tanggal tumpang tindih**
    - **Given** karyawan sudah memiliki pengajuan yang berstatus Pending atau Disetujui pada tanggal tertentu
    - **When** karyawan mengajukan permohonan baru pada rentang tanggal yang bertumpukan
    - **Then** sistem menolak pengajuan dan menampilkan pesan peringatan adanya jadwal pengajuan yang bentrok

#### US-5.2: Persetujuan atau Penolakan Pengajuan oleh Admin/HRD
- **User Story:** Sebagai Admin/HRD, saya ingin meninjau, menyetujui, atau menolak pengajuan izin/cuti karyawan agar catatan kehadiran resmi selalu mutakhir.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Menyetujui pengajuan**
    - **Given** terdapat pengajuan berstatus "Menunggu Persetujuan" pada daftar antrean Admin/HRD
    - **When** Admin/HRD memilih "Setujui"
    - **Then** status pengajuan berubah menjadi "Disetujui" dan pada rentang tanggal tersebut status kehadiran karyawan otomatis tercatat sesuai jenis pengajuan (Izin/Sakit/Cuti)
  - **Scenario 2: Menolak pengajuan**
    - **Given** terdapat pengajuan berstatus "Menunggu Persetujuan"
    - **When** Admin/HRD memilih "Tolak" dan mengisi alasan penolakan
    - **Then** status pengajuan berubah menjadi "Ditolak" dan karyawan dapat melihat alasan penolakan pada riwayat pengajuannya

---

### Epic 6: Dashboard, Riwayat & Ekspor Laporan

#### US-6.1: Dashboard & Riwayat Absensi Karyawan
- **User Story:** Sebagai Karyawan, saya ingin melihat riwayat absensi bulanan dan ringkasan kehadiran pribadi agar saya dapat memantau kedisiplinan dan status pengajuan saya.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Melihat riwayat absensi dengan filter periode**
    - **Given** karyawan berada di halaman riwayat absensi pribadi
    - **When** karyawan memilih filter bulan dan tahun tertentu
    - **Then** sistem menampilkan daftar kehadiran harian (tanggal, jam masuk, jam pulang, status) serta ringkasan jumlah Hadir, Terlambat, Izin/Sakit/Cuti, dan Tidak Hadir pada periode tersebut

#### US-6.2: Dashboard Monitoring & Ekspor Laporan Admin/HRD
- **User Story:** Sebagai Admin/HRD, saya ingin melihat ringkasan kehadiran harian seluruh karyawan serta mengekspor rekapitulasi absensi ke Excel/PDF agar proses pelaporan dan evaluasi berjalan cepat.
- **Acceptance Criteria (Gherkin):**
  - **Scenario 1: Melihat ringkasan kehadiran harian**
    - **Given** Admin/HRD berada di halaman dashboard utama
    - **When** halaman dimuat untuk tanggal hari ini
    - **Then** sistem menampilkan total karyawan aktif, jumlah yang sudah hadir, terlambat, izin/cuti, dan belum absen secara *real-time*
  - **Scenario 2: Ekspor laporan rekapitulasi absensi**
    - **Given** Admin/HRD berada di halaman laporan absensi dan telah memilih rentang tanggal serta filter departemen/karyawan
    - **When** Admin/HRD menekan tombol "Ekspor Excel" atau "Ekspor PDF"
    - **Then** sistem menghasilkan dan mengunduh file laporan yang berisi rincian dan total rekapitulasi kehadiran sesuai filter yang dipilih

---

## 5. Non-Functional Requirements (NFR)

1. **Performa & Responsivitas:**
   - Waktu muat halaman utama dan proses *Clock-In* / *Clock-Out* maksimal **≤ 2 detik** pada kondisi beban kerja normal.
   - Proses generate dan unduh laporan rekapitulasi bulanan untuk hingga 500 karyawan maksimal **≤ 10 detik**.
2. **Keamanan & Kontrol Akses:**
   - Seluruh endpoint/halaman internal wajib dilindungi autentikasi dan otorisasi berbasis peran (*Role-Based Access Control*): Karyawan tidak dapat mengakses data atau aksi milik Admin/HRD maupun data absensi karyawan lain.
   - Kata sandi wajib disimpan dalam bentuk *hash* yang aman (tidak pernah *plaintext*).
   - Aksi sensitif seperti koreksi data absensi dan persetujuan cuti wajib mencatat jejak audit (*audit trail*: siapa, kapan, dan perubahan apa).
3. **Ketersediaan & Keandalan:**
   - Sistem ditargetkan memiliki *uptime* minimal **99%** pada jam kerja operasional (Senin–Sabtu).
   - Pencatatan waktu (*timestamp*) absensi harus mengacu pada waktu server yang terpusat agar tidak dapat dimanipulasi dari jam perangkat pengguna.
4. **Usabilitas & Kompatibilitas:**
   - Antarmuka web harus bersifat *responsive*, dapat digunakan dengan nyaman pada layar desktop maupun browser perangkat seluler (*mobile web*).
   - Mendukung browser modern versi terbaru (Google Chrome, Mozilla Firefox, Microsoft Edge, Safari).

---

## 6. Asumsi & Pertanyaan Terbuka (Assumptions & Open Questions)

Bagian ini berisi asumsi awal yang digunakan dalam penyusunan BRD serta pertanyaan krusial yang **harus dikonfirmasi** oleh pengguna/klien sebelum masuk ke tahap desain arsitektur dan implementasi:

### 6.1 Asumsi Awal (Assumptions)
- Pengguna aplikasi diasumsikan terbagi menjadi 2 peran utama (**Admin/HRD** dan **Karyawan**).
- Waktu pencatatan absensi mengacu pada zona waktu server/perusahaan (misal WIB / Asia/Jakarta).
- Setiap karyawan memiliki satu akun aktif yang terikat pada satu departemen dan satu jadwal shift aktif pada satu waktu.

### 6.2 Pertanyaan Terbuka untuk Konfirmasi Klien (Open Questions)
1. **Metode Validasi Absensi:**  
   Apakah pencatatan *Clock-In* / *Clock-Out* cukup menggunakan tombol klik di aplikasi web, atau diperlukan mekanisme validasi tambahan seperti:
   - **GPS / Geofencing** (wajib berada dalam radius tertentu dari titik kantor)?
   - **Selfie / Foto Kamera** saat absen?
   - **QR Code** dinamis yang dipindai di kantor?
   - **Pembatasan IP Address / Wi-Fi Kantor**?
2. **Struktur Peran & Alur Persetujuan (Approval) Cuti/Izin:**  
   Apakah persetujuan izin/cuti cukup dilakukan langsung oleh **Admin/HRD**, atau diperlukan peran tambahan **Manager/Atasan Langsung** untuk persetujuan berjenjang per departemen?
3. **Pola Jam Kerja & Hari Libur:**  
   Apakah perusahaan menerapkan **jam kerja tetap** (misal Senin–Jumat 08:00–17:00) atau **multi-shift** yang berganti-ganti per minggu? Apakah sistem perlu dilengkapi kalender **hari libur nasional/cuti bersama** agar hari libur tidak dihitung sebagai ketidakhadiran?
4. **Aturan Keterlambatan & Lembur (Overtime):**  
   - Berapa menit toleransi keterlambatan (*grace period*) yang berlaku, atau apakah setiap shift memiliki toleransi berbeda?
   - Apakah sistem perlu mencatat/mengajukan **lembur (overtime)**, atau cukup mencatat jam masuk dan jam pulang?
5. **Pengelolaan Kuota Cuti:**  
   Apakah sistem perlu melacak **saldo/kuota cuti tahunan** per karyawan secara otomatis (misal 12 hari/tahun dan berkurang saat cuti disetujui), atau hanya mencatat riwayat pengajuan saja?
6. **Periode Cut-off Laporan & Format Ekspor:**  
   Apakah rekapitulasi bulanan menggunakan tanggal kalender (tanggal 1–akhir bulan) atau periode *cut-off payroll* tertentu (misal tanggal 26 bulan lalu hingga tanggal 25 bulan berjalan)? Format ekspor apa yang wajib tersedia (Excel, PDF, atau keduanya)?
7. **Kebutuhan Notifikasi:**  
   Apakah diperlukan notifikasi otomatis (misal melalui Email atau WhatsApp) ketika pengajuan cuti/izin masuk atau disetujui/ditolak, atau cukup notifikasi di dalam aplikasi web?
