# Functional Specification Document (FSD)
## Sistem Absensi Karyawan

**Versi Dokumen:** 1.0  
**Tanggal:** 30 November 2026  
**Disusun oleh:** Principal System Architect & Solution Analyst  
**Referensi Utama:** [BRD.md](file:///c:/laragon/www/absensi_test/docs/devsecops/BRD.md)  
**Target Stack:** Laravel 11+ (PHP 8.2+), MySQL 8.0, WebRTC / HTML5 MediaDevices, Private Local Storage

---

## 1. Arsitektur Sistem & Tech Stack

### 1.1 Gambaran Umum Arsitektur
Sistem dirancang menggunakan pola **Modular Monolith berbasis Laravel 11+** yang memisahkan lapisan presentasi web responsif dengan layanan RESTful API internal (`/api/v1/*`) dan *Service Layer* domain bisnis. Seluruh mutasi data dan aksi interaktif (Clock-In/Out dengan selfie, persetujuan cuti, manajemen master, notifikasi, dan ekspor laporan) berkomunikasi melalui kontrak API JSON yang terstandarisasi, diamankan oleh **Laravel Sanctum** (autentikasi sesi *stateful* berbasis cookie untuk web browser) dan **RBAC Middleware**.

```mermaid
flowchart TB
    subgraph Client["Client Layer (Browser Desktop / Mobile Web)"]
        UI["Responsive Web UI (Blade + Tailwind CSS + Alpine.js)"]
        Cam["WebRTC / HTML5 MediaDevices (Selfie Capture)"]
    end

    subgraph App["Application Layer (Laravel 11+ / PHP 8.2+)"]
        MW["Middleware: Auth (Sanctum), Role RBAC, Throttle, Force Asia/Jakarta"]
        WebCtrl["Web View Controllers (Page Routing)"]
        ApiCtrl["API v1 Controllers (REST JSON & File Stream)"]

        subgraph Services["Domain Service Layer"]
            AuthSvc["Auth & Profile Service"]
            MasterSvc["Master Data & Organization Service"]
            ShiftSvc["Shift, Schedule & Holiday Service"]
            AttSvc["Attendance & Selfie Validation Service"]
            LeaveSvc["Leave, Quota & Approval Service"]
            NotifSvc["In-App Notification Service"]
            ReportSvc["Report Aggregation & Export Service"]
        end
    end

    subgraph Data["Data & Storage Layer"]
        DB[("MySQL 8.0 (InnoDB, UTC/Asia/Jakarta)")]
        PrivFS["Private Storage (storage/app/private/attendance-photos & leave-docs)"]
        ExportLib["Export Engine (Maatwebsite Excel .xlsx & DomPDF .pdf)"]
    end

    UI --> MW
    Cam --> UI
    MW --> WebCtrl
    MW --> ApiCtrl
    ApiCtrl --> Services
    Services --> DB
    AttSvc --> PrivFS
    LeaveSvc --> PrivFS
    ReportSvc --> ExportLib
    NotifSvc --> DB
```

### 1.2 Tech Stack & Komponen Utama
| Lapisan | Teknologi / Paket | Peran & Justifikasi |
| :--- | :--- | :--- |
| **Runtime & Framework** | PHP 8.2+, Laravel 11+ | Framework MVC modern dengan dukungan *type-safety*, *Service Container*, *Database Transactions*, dan *Form Request Validation*. |
| **Database** | MySQL 8.0 (InnoDB) | Relasional ACID untuk integritas transaksi absensi, kuota cuti, dan *audit trail*. |
| **Frontend & UI** | Laravel Blade, Tailwind CSS, Alpine.js | Antarmuka *responsive* (desktop & mobile web) yang ringan tanpa *build overhead* SPA terpisah. |
| **Kamera / Validasi Selfie** | WebRTC (`navigator.mediaDevices.getUserMedia`) + HTML5 `<canvas>` | Mengambil foto *live* dari kamera perangkat (mencegah pemilihan file galeri statis pada alur absensi standar) dan mengonversi ke JPEG/WebP terkompresi sebelum diunggah. |
| **Autentikasi & Otorisasi** | Laravel Sanctum (Session/Cookie) + Role & Policy Middleware | Proteksi CSRF, *session fixation*, dan pembatasan akses ketat antara peran `admin_hrd` dan `employee`. |
| **Penyimpanan Berkas** | Laravel Filesystem (`local` / `private` disk) | Menyimpan foto selfie absensi dan lampiran surat sakit/izin di luar direktori `public/` agar hanya dapat diakses melalui endpoint terotorisasi. |
| **Ekspor Laporan** | `maatwebsite/excel` (PhpSpreadsheet) & `barryvdh/laravel-dompdf` | Menghasilkan dokumen `.xlsx` dan `.pdf` sesuai filter periode, departemen, dan karyawan. |
| **Notifikasi** | Laravel Database Notifications (`notifications` table) | Menyimpan dan menyajikan *in-app notifications* untuk pengajuan baru, persetujuan, penolakan, dan pembatalan cuti. |
| **Zona Waktu** | `Asia/Jakarta` (`UTC+7`) | Dikonfigurasi pada `config/app.php` (`timezone => 'Asia/Jakarta'`) dan dievaluasi murni menggunakan `now('Asia/Jakarta')` di server. |

### 1.3 Matriks Keterlacakan (BRD Traceability Matrix)
| ID User Story | Modul Terkait | Endpoint API / Halaman Utama |
| :--- | :--- | :--- |
| **US-1.1** | Autentikasi & Akun | `GET /login`, `POST /api/v1/auth/login`, `GET /api/v1/auth/me` |
| **US-1.2** | Autentikasi & Akun | `POST /api/v1/auth/logout`, `PUT /api/v1/auth/password` |
| **US-2.1** | Master Organisasi | `GET/POST/PUT/DELETE /api/v1/departments`, `GET/POST/PUT/DELETE /api/v1/positions` |
| **US-2.2** | Master Karyawan | `GET/POST/PUT /api/v1/employees`, `PATCH /api/v1/employees/{id}/status` |
| **US-3.1** | Shift, Jadwal & Libur | `GET/POST/PUT/DELETE /api/v1/shifts`, `POST /api/v1/shift-assignments`, `GET/POST/DELETE /api/v1/holidays` |
| **US-4.1** | Absensi Harian | `POST /api/v1/attendances/clock-in`, `GET /api/v1/attendances/today`, `GET /api/v1/attendances/{id}/photo/{type}` |
| **US-4.2** | Absensi Harian | `POST /api/v1/attendances/clock-out`, `GET /api/v1/attendances/today` |
| **US-4.3** | Koreksi & Audit Absensi | `PUT /api/v1/attendances/{id}/correct`, `GET /api/v1/attendances/{id}/audits` |
| **US-5.1** | Izin, Sakit & Cuti | `POST /api/v1/leave-requests`, `POST /api/v1/leave-requests/{id}/cancel`, `GET /api/v1/leave-quotas/me` |
| **US-5.2** | Persetujuan & Kuota | `GET /api/v1/admin/leave-requests`, `POST /api/v1/admin/leave-requests/{id}/approve`, `POST /api/v1/admin/leave-requests/{id}/reject`, `POST /api/v1/admin/leave-requests/{id}/revoke` |
| **US-6.1** | Dashboard & Riwayat Karyawan | `GET /employee/dashboard`, `GET /api/v1/attendances/history` |
| **US-6.2** | Dashboard Admin & Ekspor | `GET /admin/dashboard`, `GET /api/v1/admin/dashboard/summary`, `GET /api/v1/admin/reports/attendances`, `GET /api/v1/admin/reports/attendances/export` |
| **Konfirmasi User** | Notifikasi In-App | `GET /api/v1/notifications`, `PATCH /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all` |

### 1.4 Peta Halaman Web (Web UI Routes)
| Role | Route Web | Deskripsi Halaman |
| :--- | :--- | :--- |
| Publik | `GET /login` | Form login email/username & kata sandi. |
| Semua Role | `GET /profile` | Pengaturan akun & ganti kata sandi. |
| Karyawan | `GET /employee/dashboard` | Panel Clock-In/Out (kamera WebRTC), ringkasan absensi bulan berjalan, sisa kuota cuti, & daftar notifikasi. |
| Karyawan | `GET /employee/attendances` | Riwayat absensi pribadi dengan filter bulan/tahun dan preview foto selfie. |
| Karyawan | `GET /employee/leaves` | Form pengajuan Izin/Sakit/Cuti, status pengajuan, & tombol pembatalan. |
| Admin/HRD | `GET /admin/dashboard` | Monitoring kehadiran harian *real-time*, daftar karyawan belum absen, & antrean pengajuan pending. |
| Admin/HRD | `GET /admin/master/departments` | CRUD Departemen & Jabatan. |
| Admin/HRD | `GET /admin/master/employees` | CRUD Karyawan, aktivasi/nonaktifkan akun, & manajemen kuota cuti tahunan. |
| Admin/HRD | `GET /admin/schedules/shifts` | CRUD Template Shift, penetapan jadwal shift karyawan, & Kalender Hari Libur Nasional. |
| Admin/HRD | `GET /admin/attendances` | Daftar absensi harian/periode seluruh karyawan, preview foto selfie, & modal koreksi absensi beserta log audit. |
| Admin/HRD | `GET /admin/leaves` | Antrean persetujuan/penolakan Izin/Sakit/Cuti & pembatalan (*revoke*) cuti disetujui. |
| Admin/HRD | `GET /admin/reports` | Filter rekapitulasi absensi (tanggal, departemen, karyawan) & tombol unduh Excel (`.xlsx`) / PDF (`.pdf`). |

---

## 2. Alur Proses Sistem (Sequence & Flow Diagrams)

### 2.1 Alur Clock-In & Clock-Out dengan Selfie WebRTC
```mermaid
sequenceDiagram
    autonumber
    actor Emp as Karyawan (Browser)
    participant Cam as WebRTC MediaDevices
    participant API as AttendanceController
    participant Svc as AttendanceService
    participant DB as MySQL 8.0
    participant FS as Private Storage

    Emp->>Cam: Buka halaman absensi & izinkan akses kamera
    Cam-->>Emp: Stream video live tampil
    Emp->>Cam: Klik "Ambil Foto & Clock-In"
    Cam-->>Emp: Capture frame ke Blob JPEG (maks 2 MB)
    Emp->>API: POST /api/v1/attendances/clock-in (multipart/form-data: photo)
    API->>Svc: Validasi role, status aktif, jadwal shift, & hari libur
    Svc->>DB: Cek apakah sudah ada record attendance untuk tanggal kerja aktif
    alt Sudah Clock-In atau Hari Libur/Cuti Disetujui
        Svc-->>API: Throw BusinessRuleException (409 / 422)
        API-->>Emp: 409 Conflict / 422 Unprocessable Entity
    else Belum Clock-In
        Svc->>Svc: Ambil waktu server Asia/Jakarta & hitung keterlambatan vs shift
        Svc->>FS: Simpan foto ke private/attendance-photos/YYYY/MM/{emp_id}_{uuid}.jpg
        Svc->>DB: INSERT attendances (clock_in_at, status, late_minutes, clock_in_photo_path)
        DB-->>Svc: Commit transaksi
        Svc-->>API: Data absensi tersimpan
        API-->>Emp: 201 Created (status Hadir/Terlambat, waktu server)
    end
```

### 2.2 Alur Pengajuan, Persetujuan, & Rollback Kuota Cuti
```mermaid
flowchart TD
    A["Karyawan isi form Izin/Sakit/Cuti"] --> B{"Validasi tanggal mulai <= selesai & tidak bentrok?"}
    B -- Tidak --> B1["Tolak 422: Jadwal bentrok / tanggal tidak valid"]
    B -- Ya --> C["Hitung hari kerja efektif (kecuali akhir pekan & libur nasional)"]
    C --> D{"Jenis == Cuti Tahunan?"}
    D -- Ya --> E{"Sisa kuota cuti >= hari kerja efektif?"}
    E -- Tidak --> E1["Tolak 422: Kuota cuti tahunan tidak mencukupi"]
    E -- Ya --> F["Simpan leave_requests status = pending & kirim In-App Notification ke Admin/HRD"]
    D -- Tidak --> F

    F --> G["Admin/HRD meninjau pengajuan"]
    G --> H{"Keputusan Admin/HRD"}
    H -- Tolak --> I["Update status = rejected, simpan rejection_reason, & notif ke Karyawan"]
    H -- Setujui --> J{"Jenis == Cuti Tahunan?"}
    J -- Ya --> K["Lock row leave_quotas (FOR UPDATE), validasi ulang sisa kuota, kurangi used_days"]
    J -- Tidak --> L["Update status = approved"]
    K --> L
    L --> M["Sinkronkan/generate status harian pada attendances untuk hari kerja efektif"]
    M --> N["Kirim In-App Notification ke Karyawan"]

    L --> O{"Pembatalan / Rollback setelah Disetujui?"}
    O -- Ya --> P["Admin/HRD revoke atau Karyawan batalkan sebelum tanggal mulai"]
    P --> Q["Update status = cancelled, kembalikan used_days jika Cuti Tahunan, bersihkan status absensi otomatis, & kirim notifikasi"]
```

### 2.3 Alur Koreksi Absensi & Audit Trail (Admin/HRD)
```mermaid
sequenceDiagram
    autonumber
    actor Admin as Admin/HRD
    participant API as AttendanceController
    participant Svc as AttendanceService
    participant DB as MySQL 8.0
    participant Notif as NotificationService

    Admin->>API: PUT /api/v1/attendances/{id}/correct (clock_in_at, clock_out_at, status, reason)
    API->>Svc: Validasi reason wajib diisi & format waktu valid
    Svc->>DB: START TRANSACTION
    Svc->>DB: SELECT * FROM attendances WHERE id = ? FOR UPDATE
    Svc->>Svc: Simpan snapshot old_values & rekalkulasi late_minutes, work_duration_minutes, is_early_leave
    Svc->>DB: UPDATE attendances SET ...
    Svc->>DB: INSERT attendance_audits (attendance_id, actor_id, old_values, new_values, reason, created_at)
    Svc->>Notif: Buat notifikasi in-app untuk karyawan bersangkutan
    Svc->>DB: COMMIT
    Svc-->>API: Return updated attendance
    API-->>Admin: 200 OK
```

---

## 3. Spesifikasi Modul & Logika Bisnis

### 3.1 Modul Autentikasi & Manajemen Sesi
- **Login:** Menggunakan email atau NIP/username (`identifier`) dan kata sandi. Kata sandi diverifikasi terhadap hash `bcrypt`/`argon2id`.
- **Akun Nonaktif:** Pengguna dengan `is_active = false` atau karyawan berstatus `inactive` ditolak saat login dengan pesan generik `401 Unauthorized` ("Kredensial tidak valid atau akun Anda tidak aktif") tanpa membocorkan status keberadaan email/NIP.
- **Rate Limiting:** Maksimal 5 kali percobaan login gagal per menit per kombinasi IP + identifier (`429 Too Many Requests`).
- **Ganti Kata Sandi:** Wajib memverifikasi `current_password`. Kata sandi baru minimal 8 karakter, mengandung kombinasi huruf dan angka, serta berbeda dari kata sandi lama. Sesi perangkat lain dapat di-invalidate saat kata sandi diganti.

### 3.2 Modul Master Organisasi & Karyawan
- **Departemen & Jabatan:** Nama departemen dan jabatan harus unik. Penghapusan departemen atau jabatan **ditolak (`409 Conflict`)** jika masih direferensikan oleh satu atau lebih karyawan aktif (atau karyawan mana pun yang memiliki histori absensi; gunakan `is_active = false` untuk menonaktifkan).
- **Karyawan:** Setiap karyawan memiliki `employee_code` (NIP) unik, `email` unik, `department_id`, `position_id`, `join_date`, dan `status` (`active` / `inactive`).
- **Penonaktifan Karyawan:** Mengubah status karyawan menjadi `inactive` otomatis menonaktifkan akun `users` terkait (`is_active = false`), mencabut sesi aktif, dan memblokir login/absensi berikutnya. Seluruh data absensi dan pengajuan cuti historis tetap dipertahankan.

### 3.3 Modul Multi-Shift & Kalender Hari Libur Nasional
- **Template Shift:** Memiliki `name`, `code`, `clock_in_time` (`HH:MM:SS`), `clock_out_time` (`HH:MM:SS`), `late_tolerance_minutes` (integer ≥ 0, default misal 15 menit), `is_overnight` (boolean, otomatis `true` jika `clock_out_time < clock_in_time`), dan `work_days` (array hari kerja dalam seminggu, misal `[1,2,3,4,5]` untuk Senin–Jumat atau `[1,2,3,4,5,6]` untuk Senin–Sabtu).
- **Penetapan Jadwal Shift Karyawan:**
  - Admin/HRD dapat menetapkan shift default atau jadwal shift dengan rentang tanggal efektif (`effective_from` s.d. `effective_to`, di mana `effective_to = null` berarti berlaku seterusnya sampai ada jadwal baru).
  - Tidak boleh ada dua penetapan jadwal yang bertumpukan untuk karyawan yang sama pada tanggal yang sama.
- **Kalender Hari Libur Nasional:**
  - Tabel `holidays` menyimpan `date` (unik), `name`, dan `is_national_holiday` (boolean).
  - Pada tanggal yang terdaftar di `holidays`, sistem **tidak** menandai karyawan sebagai `absent` (Alfa) dan **tidak** memotong kuota cuti tahunan jika rentang cuti melewati hari libur tersebut.
  - Apabila karyawan tetap melakukan *Clock-In* pada hari libur/akhir pekan (misal jadwal khusus), sistem tetap mencatat kehadiran dengan penanda `is_holiday_work = true` jika diizinkan oleh konfigurasi shift, atau menolak jika tidak memiliki jadwal kerja aktif pada hari tersebut (sesuai jadwal shift karyawan).

### 3.4 Modul Pencatatan Absensi Harian & Validasi Selfie
- **Sumber Waktu:** Seluruh timestamp menggunakan waktu server `Carbon::now('Asia/Jakarta')`. Parameter waktu dari client diabaikan sepenuhnya saat Clock-In/Out.
- **Validasi Selfie Kamera:**
  - Foto dikirim sebagai file gambar (`image/jpeg` atau `image/webp`) hasil tangkapan WebRTC `<canvas>` dengan ukuran maksimal **2 MB** dan dimensi minimal `320x240` px.
  - Server memvalidasi MIME type asli file (magic bytes, bukan sekadar ekstensi) dan menyimpannya ke private disk `storage/app/private/attendance-photos/{year}/{month}/{employee_id}_{attendance_id}_{type}.jpg`.
  - Akses foto hanya melalui endpoint `GET /api/v1/attendances/{id}/photo/{type}` (`type`: `clock_in` | `clock_out`) yang memeriksa otorisasi: hanya `admin_hrd` atau pemilik absensi (`employee_id` sesuai user login).
- **Aturan Clock-In (`US-4.1`):**
  1. Karyawan harus berstatus `active` dan memiliki jadwal shift aktif pada tanggal kerja hari ini.
  2. Karyawan belum memiliki record `clock_in_at` untuk tanggal kerja tersebut (mencegah duplikasi 0%).
  3. Karyawan tidak sedang berada dalam status cuti/izin/sakit yang telah `approved` pada tanggal tersebut.
  4. Penentuan Status Otomatis:
     - `deadline = shift_start_datetime + late_tolerance_minutes`.
     - Jika `clock_in_at <= deadline`: `status = 'present'`, `late_minutes = 0`.
     - Jika `clock_in_at > deadline`: `status = 'late'`, `late_minutes = floor((clock_in_at - shift_start_datetime) / 60)` (dihitung dari jam masuk shift, atau sesuai selisih terhadap jam masuk standar).
- **Aturan Clock-Out (`US-4.2`):**
  1. Karyawan wajib sudah melakukan Clock-In pada tanggal kerja aktif dan `clock_out_at` masih `null`.
  2. Wajib menyertakan foto selfie Clock-Out.
  3. Penentuan Pulang Cepat & Durasi Kerja:
     - `work_duration_minutes = floor((clock_out_at - clock_in_at) / 60)`.
     - Jika `clock_out_at < shift_end_datetime`: `is_early_leave = true`, `early_leave_minutes = floor((shift_end_datetime - clock_out_at) / 60)`.
     - Jika `clock_out_at >= shift_end_datetime`: `is_early_leave = false`, `early_leave_minutes = 0`.
- **Koreksi Absensi (`US-4.3`):**
  - Hanya `admin_hrd` yang dapat mengoreksi.
  - Wajib menyertakan `reason` (minimal 10 karakter).
  - Sistem merekalkulasi `status`, `late_minutes`, `is_early_leave`, dan `work_duration_minutes` berdasarkan shift pada tanggal tersebut, lalu mencatat `old_values` dan `new_values` ke `attendance_audits`.

### 3.5 Modul Pengajuan Izin, Sakit, Cuti & Kuota Cuti Tahunan
- **Jenis Pengajuan (`type`):**
  - `annual_leave` (Cuti Tahunan) — **Memotong kuota cuti tahunan**.
  - `sick` (Sakit) — Tidak memotong kuota cuti tahunan (disarankan lampiran surat dokter opsional).
  - `permit` (Izin) — Tidak memotong kuota cuti tahunan.
- **Perhitungan Hari Kerja Efektif (`effective_days`):**
  - Saat karyawan memilih `start_date` s.d. `end_date` (`start_date <= end_date`), sistem mengiterasi setiap tanggal dalam rentang tersebut dan hanya menghitung hari yang termasuk hari kerja pada shift karyawan **dan** tidak terdaftar di tabel `holidays`.
  - Jika `effective_days == 0` (misal seluruh rentang adalah hari libur), pengajuan ditolak (`422`).
- **Manajemen Kuota Cuti Tahunan (`leave_quotas`):**
  - Setiap karyawan aktif memiliki catatan kuota per tahun (`year`, `total_days` default `12`, `used_days` default `0`, `remaining_days = total_days - used_days`).
  - Jika record kuota tahun berjalan belum ada saat pengajuan, sistem menginisialisasi otomatis (default 12 hari, atau prorata sesuai kebijakan yang dapat diedit Admin/HRD).
  - **Saat Pengajuan (`pending`):** Sistem memvalidasi `remaining_days >= effective_days` agar karyawan tidak mengajukan melebihi saldo.
  - **Saat Persetujuan (`approved`):** Menggunakan *database transaction* dan `SELECT ... FOR UPDATE` pada baris `leave_quotas`, sistem menambah `used_days += effective_days` dan memperbarui `attendances` pada tanggal efektif dengan status `leave` / `sick` / `permit`.
  - **Saat Pembatalan / Rollback (`cancelled`):**
    - Karyawan dapat membatalkan pengajuan berstatus `pending` kapan saja, atau pengajuan `approved` sebelum `start_date` dimulai.
    - Admin/HRD dapat melakukan *revoke* (pembatalan resmi) terhadap pengajuan `approved` kapan saja dengan alasan wajib.
    - Jika jenisnya `annual_leave` dan status sebelumnya adalah `approved`, sistem mengembalikan `used_days -= effective_days` (minimal 0) di dalam transaksi DB dan menghapus/mengembalikan record `attendances` otomatis yang belum memiliki Clock-In fisik.
- **Validasi Tumpang Tindih:** Pengajuan baru ditolak (`422`) jika rentang `[start_date, end_date]` beririsan dengan pengajuan lain milik karyawan yang berstatus `pending` atau `approved`.

### 3.6 Modul Laporan, Rekapitulasi & Ekspor (`.xlsx` & `.pdf`)
- **Periode Laporan:** Mendukung filter bebas `start_date` dan `end_date` (default: tanggal 1 hingga akhir bulan berjalan), filter `department_id`, `employee_id`, dan `status`.
- **Metrik Rekapitulasi per Karyawan:**
  - Total Hari Kerja Efektif
  - Jumlah Hadir Tepat Waktu (`present`)
  - Jumlah Terlambat (`late`) & Total Menit Keterlambatan
  - Jumlah Pulang Cepat (`is_early_leave`)
  - Jumlah Izin (`permit`), Sakit (`sick`), Cuti (`leave`)
  - Jumlah Tidak Hadir / Alfa (`absent`) — dihitung untuk hari kerja efektif yang telah lewat tanpa record absensi maupun pengajuan disetujui.
  - Total Jam Kerja Akumulatif.
- **Ekspor Excel (`.xlsx`):** Berisi 2 sheet: *Sheet 1: Ringkasan Rekapitulasi per Karyawan*, *Sheet 2: Log Detail Absensi Harian*.
- **Ekspor PDF (`.pdf`):** Format tabel siap cetak (Landscape A4) lengkap dengan kop perusahaan, periode filter, ringkasan, dan tanggal cetak (`Asia/Jakarta`).

### 3.7 Modul In-App Notifications
- **Pemicu Notifikasi:**
  1. `LeaveRequestSubmitted`: Dikirim ke seluruh pengguna ber-role `admin_hrd` saat karyawan mengirim pengajuan baru.
  2. `LeaveRequestApproved`: Dikirim ke karyawan terkait saat pengajuan disetujui.
  3. `LeaveRequestRejected`: Dikirim ke karyawan terkait saat pengajuan ditolak (beserta alasan).
  4. `LeaveRequestCancelled`: Dikirim ke pihak terkait saat pengajuan dibatalkan/di-revoke (termasuk info pengembalian kuota cuti).
  5. `AttendanceCorrected`: Dikirim ke karyawan terkait saat Admin/HRD mengoreksi data absensinya.
- **Mekanisme Pengiriman:** Disimpan ke tabel `notifications` Laravel. UI menampilkan badge jumlah *unread notifications* dan melakukan *polling* ringan (misal setiap 60 detik atau saat navigasi halaman) ke `GET /api/v1/notifications`.

---

## 4. Spesifikasi API Contract (`/api/v1`)

### 4.1 Konvensi Umum API
- **Base URL:** `/api/v1`
- **Request Headers Wajib:**
  - `Accept: application/json`
  - `Content-Type: application/json` (kecuali upload file menggunakan `multipart/form-data`)
  - `X-CSRF-TOKEN: <token>` (untuk mutasi *stateful* dari web browser melalui Sanctum)
- **Format Response Sukses Standar:**
  ```json
  {
    "success": true,
    "message": "Operasi berhasil",
    "data": {},
    "meta": {}
  }
  ```
- **Format Response Error Standar:**
  ```json
  {
    "success": false,
    "message": "Pesan ringkas untuk pengguna",
    "error_code": "VALIDATION_ERROR",
    "errors": {
      "field": ["Detail kesalahan"]
    }
  }
  ```

---

### 4.2 Endpoints Autentikasi & Profil

#### 1. `POST /api/v1/auth/login`
- **Akses:** Publik (Rate-limited 5 req/menit)
- **Request Body:**
  ```json
  {
    "identifier": "budi.santoso@company.co.id",
    "password": "SecretPassword123"
  }
  ```
- **Response Sukses (`200 OK`):**
  ```json
  {
    "success": true,
    "message": "Login berhasil",
    "data": {
      "user": {
        "id": 12,
        "name": "Budi Santoso",
        "email": "budi.santoso@company.co.id",
        "role": "employee",
        "employee_id": 10
      },
      "redirect_to": "/employee/dashboard"
    }
  }
  ```
- **Error:** `401 Unauthorized` (`INVALID_CREDENTIALS`), `422 Unprocessable Entity`, `429 Too Many Requests`.

#### 2. `POST /api/v1/auth/logout`
- **Akses:** Authenticated (`admin_hrd`, `employee`)
- **Response Sukses (`200 OK`):** `{ "success": true, "message": "Logout berhasil", "data": null }`

#### 3. `GET /api/v1/auth/me`
- **Akses:** Authenticated
- **Response Sukses (`200 OK`):** Profil user + data karyawan (NIP, departemen, jabatan, shift aktif).

#### 4. `PUT /api/v1/auth/password`
- **Akses:** Authenticated
- **Request Body:**
  ```json
  {
    "current_password": "OldPassword123",
    "password": "NewPassword456",
    "password_confirmation": "NewPassword456"
  }
  ```
- **Response Sukses (`200 OK`):** `{ "success": true, "message": "Kata sandi berhasil diperbarui" }`
- **Error:** `422 Unprocessable Entity` (password lama salah / tidak memenuhi kebijakan).

---

### 4.3 Endpoints Master Data (`admin_hrd` Only)

#### 5. Departemen (`/api/v1/departments`)
- `GET /api/v1/departments` — Daftar departemen (`?search=&is_active=`).
- `POST /api/v1/departments` — Body: `{ "name": "Engineering", "code": "ENG" }` -> `201 Created`.
- `PUT /api/v1/departments/{id}` — Body: `{ "name": "Product Engineering", "code": "ENG", "is_active": true }` -> `200 OK`.
- `DELETE /api/v1/departments/{id}` — `200 OK` atau `409 Conflict` (`RESOURCE_IN_USE`) jika masih ada karyawan terhubung.

#### 6. Jabatan (`/api/v1/positions`)
- `GET /api/v1/positions` — Daftar jabatan.
- `POST /api/v1/positions` — Body: `{ "name": "Backend Developer", "code": "BE-DEV" }` -> `201 Created`.
- `PUT /api/v1/positions/{id}` — Update jabatan -> `200 OK`.
- `DELETE /api/v1/positions/{id}` — `200 OK` atau `409 Conflict` (`RESOURCE_IN_USE`).

#### 7. Karyawan (`/api/v1/employees`)
- `GET /api/v1/employees` — Filter `?search=&department_id=&status=&page=1&per_page=15`.
- `POST /api/v1/employees` — Membuat data karyawan sekaligus akun `users` dan kuota cuti awal.
  - **Request Body:**
    ```json
    {
      "employee_code": "EMP-2026-001",
      "full_name": "Siti Aminah",
      "email": "siti.aminah@company.co.id",
      "department_id": 2,
      "position_id": 5,
      "role": "employee",
      "join_date": "2026-01-15",
      "initial_password": "TempPassword123",
      "annual_leave_quota": 12
    }
    ```
  - **Response (`201 Created`):** Detail karyawan baru.
  - **Error:** `422 Unprocessable Entity` (NIP/Email duplikat).
- `PUT /api/v1/employees/{id}` — Perbarui profil karyawan -> `200 OK`.
- `PATCH /api/v1/employees/{id}/status` — Aktifkan / nonaktifkan karyawan.
  - **Request Body:** `{ "status": "inactive" }`
  - **Response (`200 OK`):** `{ "success": true, "message": "Status karyawan diperbarui", "data": { "id": 10, "status": "inactive" } }`

---

### 4.4 Endpoints Shift, Jadwal Kerja & Hari Libur (`admin_hrd` Only)

#### 8. Template Shift (`/api/v1/shifts`)
- `GET /api/v1/shifts` — Daftar template shift.
- `POST /api/v1/shifts` — Body:
  ```json
  {
    "name": "Shift Pagi Reguler",
    "code": "PAGI",
    "clock_in_time": "08:00:00",
    "clock_out_time": "17:00:00",
    "late_tolerance_minutes": 15,
    "work_days": [1, 2, 3, 4, 5]
  }
  ```
  -> `201 Created`.
- `PUT /api/v1/shifts/{id}` & `DELETE /api/v1/shifts/{id}` (`409 Conflict` jika masih dipakai jadwal aktif).

#### 9. Penetapan Jadwal Shift (`/api/v1/shift-assignments`)
- `GET /api/v1/shift-assignments` — Filter `?employee_id=&date=`.
- `POST /api/v1/shift-assignments` — Tetapkan shift ke satu atau banyak karyawan sekaligus.
  - **Request Body:**
    ```json
    {
      "shift_id": 1,
      "employee_ids": [10, 11, 12],
      "effective_from": "2026-12-01",
      "effective_to": null
    }
    ```
  - **Response (`201 Created`):** Daftar assignment yang dibuat.
  - **Error:** `422 Unprocessable Entity` (`SCHEDULE_OVERLAP`).

#### 10. Kalender Hari Libur Nasional (`/api/v1/holidays`)
- `GET /api/v1/holidays` — Filter `?year=2026`.
- `POST /api/v1/holidays` — Body: `{ "date": "2026-12-25", "name": "Hari Raya Natal", "is_national_holiday": true }` -> `201 Created`.
- `DELETE /api/v1/holidays/{id}` -> `200 OK`.

---

### 4.5 Endpoints Absensi Harian & Koreksi

#### 11. `GET /api/v1/attendances/today`
- **Akses:** `employee`, `admin_hrd`
- **Response (`200 OK`):** Informasi jadwal shift hari ini, status libur nasional (jika ada), apakah bisa Clock-In / Clock-Out, serta data absensi hari ini (jika sudah tercatat).
  ```json
  {
    "success": true,
    "data": {
      "server_time": "2026-11-30T07:55:12+07:00",
      "is_holiday": false,
      "holiday_name": null,
      "shift": {
        "id": 1,
        "name": "Shift Pagi Reguler",
        "clock_in_time": "08:00:00",
        "clock_out_time": "17:00:00",
        "late_tolerance_minutes": 15
      },
      "attendance": null,
      "can_clock_in": true,
      "can_clock_out": false
    }
  }
  ```

#### 12. `POST /api/v1/attendances/clock-in`
- **Akses:** `employee`, `admin_hrd` (jika memiliki profil karyawan aktif)
- **Content-Type:** `multipart/form-data`
- **Request Form Fields:**
  - `photo` (file, wajib, `jpeg`/`webp`, maks 2048 KB)
  - `notes` (string, opsional, maks 255 karakter)
- **Response Sukses (`201 Created`):**
  ```json
  {
    "success": true,
    "message": "Clock-In berhasil dicatat",
    "data": {
      "id": 501,
      "attendance_date": "2026-11-30",
      "clock_in_at": "2026-11-30T08:18:05+07:00",
      "status": "late",
      "late_minutes": 18,
      "clock_in_photo_url": "/api/v1/attendances/501/photo/clock_in"
    }
  }
  ```
- **Error:** `409 Conflict` (`ALREADY_CLOCKED_IN`), `422 Unprocessable Entity` (`NO_ACTIVE_SHIFT`, `ON_APPROVED_LEAVE`, `INVALID_SELFIE_IMAGE`).

#### 13. `POST /api/v1/attendances/clock-out`
- **Akses:** `employee`, `admin_hrd`
- **Content-Type:** `multipart/form-data`
- **Request Form Fields:**
  - `photo` (file, wajib, `jpeg`/`webp`, maks 2048 KB)
  - `notes` (string, opsional, maks 255 karakter)
- **Response Sukses (`200 OK`):**
  ```json
  {
    "success": true,
    "message": "Clock-Out berhasil dicatat",
    "data": {
      "id": 501,
      "attendance_date": "2026-11-30",
      "clock_in_at": "2026-11-30T08:18:05+07:00",
      "clock_out_at": "2026-11-30T17:05:10+07:00",
      "work_duration_minutes": 527,
      "is_early_leave": false,
      "early_leave_minutes": 0,
      "clock_out_photo_url": "/api/v1/attendances/501/photo/clock_out"
    }
  }
  ```
- **Error:** `409 Conflict` (`ALREADY_CLOCKED_OUT`), `422 Unprocessable Entity` (`NOT_CLOCKED_IN`).

#### 14. `GET /api/v1/attendances/{id}/photo/{type}`
- **Akses:** `admin_hrd` atau pemilik absensi (`type`: `clock_in` | `clock_out`)
- **Response:** Binary image stream (`Content-Type: image/jpeg`, `Cache-Control: private, max-age=3600`) atau `403 Forbidden` / `404 Not Found`.

#### 15. `GET /api/v1/attendances/history`
- **Akses:** `employee` (milik sendiri), `admin_hrd` (bisa filter `?employee_id=&department_id=`)
- **Query Params:** `?month=11&year=2026` (atau `start_date` & `end_date`)
- **Response (`200 OK`):** Daftar absensi harian beserta objek `summary` (`present`, `late`, `leave`, `sick`, `permit`, `absent`).

#### 16. `PUT /api/v1/attendances/{id}/correct`
- **Akses:** `admin_hrd` Only
- **Request Body:**
  ```json
  {
    "clock_in_at": "2026-11-30 08:00:00",
    "clock_out_at": "2026-11-30 17:00:00",
    "status": "present",
    "reason": "Karyawan mengalami kendala jaringan saat Clock-Out pukul 17:00."
  }
  ```
- **Response (`200 OK`):** Data absensi terkoreksi & rekalkulasi terbaru.
- **Error:** `422 Unprocessable Entity` (alasan kosong / `clock_out_at < clock_in_at`).

#### 17. `GET /api/v1/attendances/{id}/audits`
- **Akses:** `admin_hrd` Only
- **Response (`200 OK`):** Daftar riwayat perubahan absensi (aktor, waktu, `old_values`, `new_values`, `reason`).

---

### 4.6 Endpoints Pengajuan Izin, Sakit, Cuti & Kuota

#### 18. `GET /api/v1/leave-quotas/me`
- **Akses:** `employee` (atau Admin melihat `?employee_id=&year=`)
- **Response (`200 OK`):**
  ```json
  {
    "success": true,
    "data": {
      "year": 2026,
      "total_days": 12,
      "used_days": 3,
      "remaining_days": 9
    }
  }
  ```

#### 19. `GET /api/v1/leave-requests`
- **Akses:** `employee` (milik sendiri), `admin_hrd` (`/api/v1/admin/leave-requests` untuk seluruh karyawan dengan filter `?status=pending&type=&department_id=`).

#### 20. `POST /api/v1/leave-requests`
- **Akses:** `employee`
- **Content-Type:** `multipart/form-data`
- **Request Form Fields:**
  - `type` (`annual_leave` | `sick` | `permit`)
  - `start_date` (`YYYY-MM-DD`)
  - `end_date` (`YYYY-MM-DD`)
  - `reason` (string, wajib, min 5 karakter)
  - `attachment` (file, opsional, `pdf`/`jpg`/`png`, maks 5 MB)
- **Response (`201 Created`):** Data pengajuan dengan `status: "pending"` dan `effective_days`.
- **Error:** `422 Unprocessable Entity` (`DATE_OVERLAP`, `INSUFFICIENT_LEAVE_QUOTA`, `NO_EFFECTIVE_WORK_DAYS`).

#### 21. `POST /api/v1/leave-requests/{id}/cancel`
- **Akses:** Pemilik pengajuan (`employee`)
- **Response (`200 OK`):** Status berubah menjadi `cancelled`. Jika sebelumnya `approved` & `annual_leave`, kuota dikembalikan.
- **Error:** `422 Unprocessable Entity` (jika sudah melewati `start_date` atau sudah `rejected`/`cancelled`).

#### 22. `POST /api/v1/admin/leave-requests/{id}/approve`
- **Akses:** `admin_hrd` Only
- **Request Body:** `{ "approval_notes": "Disetujui" }` (opsional)
- **Response (`200 OK`):** Status menjadi `approved`, kuota berkurang (bila `annual_leave`), absensi disinkronkan.
- **Error:** `409 Conflict` (status bukan `pending`), `422 Unprocessable Entity` (`INSUFFICIENT_LEAVE_QUOTA`).

#### 23. `POST /api/v1/admin/leave-requests/{id}/reject`
- **Akses:** `admin_hrd` Only
- **Request Body:** `{ "rejection_reason": "Beban kerja tim sedang tinggi pada tanggal tersebut." }` (wajib)
- **Response (`200 OK`):** Status menjadi `rejected`.

#### 24. `POST /api/v1/admin/leave-requests/{id}/revoke`
- **Akses:** `admin_hrd` Only (untuk membatalkan/rollback cuti yang sudah `approved`)
- **Request Body:** `{ "reason": "Karyawan membatalkan rencana cuti karena penugasan mendadak." }` (wajib)
- **Response (`200 OK`):** Status menjadi `cancelled`, kuota `annual_leave` dikembalikan, dan record `attendances` otomatis pada rentang tersebut dibersihkan.

---

### 4.7 Endpoints Dashboard, Laporan & Notifikasi

#### 25. `GET /api/v1/admin/dashboard/summary`
- **Akses:** `admin_hrd` Only
- **Response (`200 OK`):**
  ```json
  {
    "success": true,
    "data": {
      "date": "2026-11-30",
      "total_active_employees": 120,
      "present_count": 98,
      "late_count": 10,
      "on_leave_count": 5,
      "not_clocked_in_count": 7,
      "pending_leave_requests_count": 4
    }
  }
  ```

#### 26. `GET /api/v1/admin/reports/attendances`
- **Akses:** `admin_hrd` Only
- **Query Params:** `?start_date=2026-11-01&end_date=2026-11-30&department_id=&employee_id=`
- **Response (`200 OK`):** Array rekapitulasi per karyawan sesuai filter.

#### 27. `GET /api/v1/admin/reports/attendances/export`
- **Akses:** `admin_hrd` Only
- **Query Params:** `?format=xlsx|pdf&start_date=2026-11-01&end_date=2026-11-30&department_id=&employee_id=`
- **Response (`200 OK`):** Binary stream download (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` atau `application/pdf`) dengan header `Content-Disposition: attachment; filename="laporan-absensi-20261101-20261130.xlsx"`.

#### 28. Notifikasi In-App (`/api/v1/notifications`)
- `GET /api/v1/notifications` — Mengambil daftar notifikasi terbaru user login + `unread_count`.
- `PATCH /api/v1/notifications/{id}/read` — Menandai satu notifikasi telah dibaca.
- `POST /api/v1/notifications/read-all` — Menandai seluruh notifikasi user telah dibaca.

---

## 5. Integrasi Eksternal & Error Handling

### 5.1 Ketergantungan Browser & Perangkat (WebRTC / MediaDevices)
Karena sistem tidak menggunakan layanan pihak ketiga eksternal (seperti SMS/WhatsApp gateway atau API biometrik cloud), titik integrasi paling krusial berada pada **Browser WebRTC Camera API**:
- **Persyaratan HTTPS:** `navigator.mediaDevices.getUserMedia` hanya berjalan pada *Secure Context* (`https://` atau `http://localhost`). Deployment produksi wajib menggunakan SSL/TLS.
- **Penanganan Kegagalan Kamera:**
  - *Permission Denied (`NotAllowedError`)*: UI menampilkan instruksi jelas cara mengaktifkan izin kamera di browser dan menonaktifkan tombol submit Clock-In/Out.
  - *Device Not Found (`NotFoundError`)*: UI menampilkan pesan bahwa perangkat kamera tidak terdeteksi.
  - *Timeout / Stream Stuck*: Menyediakan tombol "Muat Ulang Kamera" pada modal absensi tanpa me-refresh seluruh halaman.

### 5.2 Penanganan Kegagalan Internal, Penyimpanan & Ekspor
- **Kegagalan Penyimpanan File (Disk Full / Permission Error):**
  - Proses Clock-In/Out dan pengajuan lampiran membungkus penulisan DB di dalam `DB::transaction()`. Jika penulisan ke *private storage* gagal, transaksi DB di-rollback. Sebaliknya, jika `INSERT` DB gagal setelah file ditulis, file sementara di *private storage* dihapus pada blok `catch` agar tidak menjadi *orphan file*.
- **Race Condition pada Clock-In & Kuota Cuti:**
  - *Unique Constraint* di database (`employee_id`, `attendance_date`) mencegah duplikasi Clock-In pada level DB apabila terjadi *double-click* atau *concurrent request* (`409 Conflict`).
  - *Pessimistic Locking* (`lockForUpdate()`) pada `leave_quotas` menjamin saldo cuti tidak menjadi negatif ketika dua Admin/HRD menyetujui pengajuan secara bersamaan.
- **Performa & Kegagalan Ekspor Laporan:**
  - Kueri rekapitulasi menggunakan *eager loading* dan agregasi SQL terindeks agar ekspor 500 karyawan × 31 hari selesai dalam ≤ 10 detik.
  - Jika memori PHP mendekati batas saat generate PDF besar, controller mengembalikan `500 Internal Server Error` dengan kode `EXPORT_GENERATION_FAILED` serta mencatat detail ke `storage/logs/laravel.log` tanpa mengekspos *stack trace* ke pengguna.

### 5.3 Kamus Kode Error Standar API
| HTTP Status | `error_code` | Keterangan |
| :--- | :--- | :--- |
| `400` | `BAD_REQUEST` | Format request tidak dapat diproses. |
| `401` | `UNAUTHENTICATED` / `INVALID_CREDENTIALS` | Sesi berakhir, belum login, atau kredensial salah/akun nonaktif. |
| `403` | `FORBIDDEN` | Pengguna terautentikasi tetapi tidak memiliki hak akses peran/pemilik resource. |
| `404` | `RESOURCE_NOT_FOUND` | Data absensi, karyawan, pengajuan, atau file tidak ditemukan. |
| `409` | `CONFLICT` / `ALREADY_CLOCKED_IN` / `RESOURCE_IN_USE` | Duplikasi aksi absensi atau penghapusan master data yang masih direferensikan. |
| `422` | `VALIDATION_ERROR` / `INSUFFICIENT_LEAVE_QUOTA` / `DATE_OVERLAP` | Validasi input atau aturan bisnis gagal. |
| `429` | `TOO_MANY_REQUESTS` | Melebihi batas percobaan login atau rate limit endpoint sensitif. |
| `500` | `INTERNAL_SERVER_ERROR` | Kesalahan tak terduga pada server (detail dicatat di log server). |
