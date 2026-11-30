# Security Specification Document (`SECURITY_SPEC.md`)
## Sistem Absensi Karyawan

**Versi Dokumen:** 1.0  
**Tanggal:** 30 November 2026  
**Disusun oleh:** Senior Application Security Engineer (AppSec / DevSecOps)  
**Dokumen Referensi:**
- [FSD.md](file:///c:/laragon/www/absensi_test/docs/devsecops/FSD.md) (v1.0)
- [schema.sql](file:///c:/laragon/www/absensi_test/docs/devsecops/schema.sql)  
**Standar Acuan:** OWASP Top 10 (2021), OWASP ASVS v4.0, OWASP API Security Top 10 (2023)

---

## 1. Ringkasan Eksekutif & Profil Risiko

Berdasarkan hasil *Design Review* terhadap `FSD.md` dan `schema.sql`, arsitektur Modular Monolith Laravel 11+ dengan Laravel Sanctum *stateful cookie*, MySQL 8.0 (InnoDB), dan *private local storage* sudah berada pada jalur yang tepat. Namun, sistem absensi ini memiliki permukaan serangan (*attack surface*) kritis yang wajib diamankan secara eksplisit pada tahap implementasi:

1. **Manipulasi Waktu & Lokasi/Bukti Kehadiran:** Upaya pemalsuan timestamp *Clock-In/Out* dari sisi klien dan pengunggahan foto palsu/berbahaya melalui endpoint selfie WebRTC.
2. **Broken Object Level Authorization (IDOR):** Akses tidak sah terhadap foto selfie karyawan lain, lampiran surat sakit/izin, riwayat absensi, saldo cuti, atau notifikasi.
3. **Race Condition (TOCTOU):** *Double Clock-In/Out* serta persetujuan/pembatalan cuti bersamaan yang menyebabkan saldo `leave_quotas` menjadi negatif atau tidak sinkron.
4. **File Upload Vulnerabilities:** *MIME spoofing*, *polyglot image/PDF*, *path traversal*, dan *Stored XSS* melalui lampiran PDF/gambar.
5. **Privilege Escalation & Mass Assignment:** Manipulasi payload JSON untuk mengubah `role`, `is_active`, `status`, atau `used_days`.
6. **Formula Injection (CWE-1236) & SSRF pada Ekspor Laporan:** Injeksi formula Excel/CSV dari input teks karyawan dan SSRF melalui DomPDF.

Seluruh kontrol keamanan dalam dokumen ini bersifat **WAJIB** diimplementasikan oleh Programmer dan akan diverifikasi pada tahap **Mode 2: Code Audit (SAST)**.

---

## 2. Autentikasi & Manajemen Sesi

### 2.1 Mekanisme Autentikasi (Laravel Sanctum Stateful)
- **Mode Autentikasi:** Menggunakan **Laravel Sanctum Stateful Cookie-based Session** (`EnsureFrontendRequestsAreStateful`), **bukan** *stateless* Bearer token di `localStorage`/`sessionStorage` (untuk mencegah pencurian token via XSS).
- **Session Driver:** Menggunakan driver `database` (tabel `sessions` pada `schema.sql`).
- **Konfigurasi Cookie & Sesi Wajib (`config/session.php` & `.env`):**
  - `SESSION_ENCRYPT=true` (payload sesi pada kolom `sessions.payload` wajib terenkripsi dengan `APP_KEY`).
  - `SESSION_HTTP_ONLY=true` (mencegah akses cookie sesi oleh JavaScript).
  - `SESSION_SECURE_COOKIE=true` (wajib HTTPS di produksi; selaras dengan syarat *Secure Context* WebRTC).
  - `SESSION_SAME_SITE=lax` (atau `strict` untuk proteksi CSRF berlapis).
  - `SESSION_LIFETIME=120` (idle timeout maksimal 120 menit).

### 2.2 Siklus Hidup Sesi, Rotasi & Penonaktifan Akun
1. **Proteksi Session Fixation:** Pada `POST /api/v1/auth/login`, setelah kredensial tervalidasi, aplikasi **WAJIB** memanggil `$request->session()->regenerate()`.
2. **Logout Aman:** Pada `POST /api/v1/auth/logout`, aplikasi **WAJIB** memanggil `Auth::guard('web')->logout()`, `$request->session()->invalidate()`, dan `$request->session()->regenerateToken()`.
3. **Pencabutan Sesi saat Ganti Password (`PUT /api/v1/auth/password`):**
   - Wajib memverifikasi `current_password` menggunakan `Hash::check()`.
   - Wajib menginvalidasi seluruh sesi aktif di perangkat lain dengan menghapus baris pada tabel `sessions` milik `user_id` terkait kecuali sesi saat ini (`DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete()`), serta memanggil `$request->session()->regenerate()`.
4. **Pencabutan Sesi Real-Time saat Karyawan Dinonaktifkan (`PATCH /api/v1/employees/{id}/status`):**
   - Saat `employees.status` diubah menjadi `'inactive'`, sistem **WAJIB** dalam satu `DB::transaction()`:
     - Mengubah `users.is_active = false`.
     - Menghapus seluruh baris sesi aktif milik `user_id` tersebut di tabel `sessions`.
   - Selain itu, buat middleware **`EnsureUserIsActive`** yang dijalankan pada **setiap request terautentikasi** (bukan hanya saat login) untuk memeriksa `$user->is_active === true` dan `$user->employee?->status === 'active'`. Jika tidak aktif, paksa logout/invalidate session dan kembalikan `401 Unauthorized`.

### 2.3 Kebijakan Kredensial & Pencegahan User Enumeration
- **Hashing Kata Sandi:** Wajib menggunakan `Argon2id` (`PASSWORD_ARGON2ID` pada `config/hashing.php`) atau `bcrypt` dengan `BCRYPT_ROUNDS >= 12`.
- **Kebijakan Password:** Minimal 8 karakter (disarankan 10+ karakter), wajib kombinasi huruf besar/kecil dan angka, tidak boleh sama dengan `current_password`.
- **Anti User Enumeration:** Kegagalan login karena email/NIP tidak ditemukan, password salah, `users.is_active = false`, atau `employees.status = 'inactive'` **WAJIB** mengembalikan HTTP `401 Unauthorized` dengan kode dan pesan generik identik:
  ```json
  {
    "success": false,
    "message": "Kredensial tidak valid atau akun Anda tidak aktif.",
    "error_code": "INVALID_CREDENTIALS"
  }
  ```

---

## 3. Otorisasi, Kontrol Akses (RBAC) & Pencegahan IDOR

### 3.1 Matriks Hak Akses Endpoint (RBAC Matrix)
Seluruh route `/api/v1/*` (kecuali `POST /api/v1/auth/login`) wajib dilindungi middleware `auth:sanctum` dan `active.user`. Endpoint administratif wajib dilindungi middleware `role:admin_hrd`.

| Kategori / Endpoint | Method | Role Diizinkan | Aturan Kepemilikan / Scope (ABAC / Policy) |
| :--- | :--- | :--- | :--- |
| `/api/v1/auth/login` | `POST` | Publik | Rate-limited (5 req/menit). |
| `/api/v1/auth/logout`, `/auth/me`, `/auth/password` | `POST/GET/PUT` | `admin_hrd`, `employee` | Hanya untuk `auth()->user()`. |
| `/api/v1/departments*`, `/positions*`, `/employees*` | `GET/POST/PUT/PATCH/DELETE` | **`admin_hrd` Only** | `employee` mendapat `403 Forbidden`. |
| `/api/v1/shifts*`, `/shift-assignments*`, `/holidays*` | `GET/POST/PUT/DELETE` | **`admin_hrd` Only** | `employee` mendapat `403 Forbidden`. |
| `/api/v1/attendances/today`, `clock-in`, `clock-out` | `GET/POST` | `employee`, `admin_hrd` | Wajib memiliki profil `employee` berstatus `active`. `employee_id` diambil mutlak dari `auth()->user()->employee->id`. |
| `/api/v1/attendances/{id}/photo/{type}` | `GET` | `admin_hrd`, `employee` | **IDOR Check:** `admin_hrd` boleh akses semua; `employee` **HANYA** jika `attendance.employee_id === auth()->user()->employee->id`. |
| `/api/v1/attendances/history` | `GET` | `employee`, `admin_hrd` | `employee` **WAJIB** dipaksa filter `employee_id = auth()->user()->employee->id` (abaikan query param `employee_id`/`department_id`). |
| `/api/v1/attendances/{id}/correct`, `/{id}/audits` | `PUT/GET` | **`admin_hrd` Only** | `employee` mendapat `403 Forbidden`. `actor_id` diambil dari `auth()->id()`. |
| `/api/v1/leave-quotas/me` | `GET` | `employee`, `admin_hrd` | `employee` hanya kuota sendiri; `admin_hrd` boleh filter `?employee_id=`. |
| `/api/v1/leave-requests` | `GET/POST` | `employee` (dan `admin_hrd` bila punya profil) | `GET` hanya mengembalikan pengajuan milik sendiri. `POST` memaksa `employee_id` dari user login. |
| `/api/v1/leave-requests/{id}/attachment` *(Wajib ada)* | `GET` | `admin_hrd`, `employee` | **IDOR Check:** `admin_hrd` boleh akses semua; `employee` **HANYA** jika `leaveRequest.employee_id === auth()->user()->employee->id`. |
| `/api/v1/leave-requests/{id}/cancel` | `POST` | `employee` (Pemilik) | **IDOR Check:** Wajib `leaveRequest.employee_id === auth()->user()->employee->id`. |
| `/api/v1/admin/leave-requests*` (`index`, `approve`, `reject`, `revoke`) | `GET/POST` | **`admin_hrd` Only** | `employee` mendapat `403 Forbidden`. |
| `/api/v1/admin/dashboard/summary`, `/admin/reports/*` | `GET` | **`admin_hrd` Only** | `employee` mendapat `403 Forbidden`. |
| `/api/v1/notifications`, `/{id}/read`, `/read-all` | `GET/PATCH/POST` | `admin_hrd`, `employee` | **IDOR Check:** `notifiable_id === auth()->id()` dan `notifiable_type === User::class`. |

### 3.2 Aturan Implementasi Anti-IDOR
- Gunakan **Laravel Policies** (`AttendancePolicy`, `LeaveRequestPolicy`, `NotificationPolicy`) dan panggil `$this->authorize(...)` di awal method Controller sebelum mengakses file atau memutasi data.
- **Jangan pernah** mengembalikan `clock_in_photo_path`, `clock_out_photo_path`, atau `attachment_path` (path fisik filesystem) di response JSON API. Selalu kembalikan URL endpoint terotorisasi (misal `/api/v1/attendances/{id}/photo/clock_in`).
- Untuk endpoint lampiran surat sakit/izin, **WAJIB** menyediakan endpoint khusus `GET /api/v1/leave-requests/{id}/attachment` dengan proteksi Policy yang sama (jangan pernah menaruh file di `storage/app/public`).

---

## 4. Perlindungan Data, Kriptografi & Keamanan Audit Trail

### 4.1 Klasifikasi & Perlindungan Data Sensitif
| Tabel & Kolom | Klasifikasi | Kontrol Keamanan Wajib |
| :--- | :--- | :--- |
| `users.password`, `password_reset_tokens.token`, `users.remember_token` | Rahasia Kritis | Di-hash (`Argon2id` / `bcrypt` untuk password; `SHA-256` / `Hash::make` untuk token). Tidak pernah dikembalikan pada response API atau model `$hidden`. |
| `sessions.payload` | Sensitif | Enkripsi aplikasi aktif (`SESSION_ENCRYPT=true`). |
| `employees` (`email`, `phone`, `employee_code`) | PII (Data Pribadi) | Akses dibatasi via RBAC; koneksi client-server wajib TLS/HTTPS; tidak boleh dicatat ke log aplikasi (`laravel.log`). |
| `storage/app/private/attendance-photos/*` & `leave-docs/*` | PII / Medis Sensitif | Disimpan di disk `private` (di luar webroot `public/`). Jangan jalankan `php artisan storage:link` untuk folder ini. |

### 4.2 Integritas & Immutability Audit Trail (`attendance_audits`)
1. **Append-Only Enforcement:** Model `AttendanceAudit` **WAJIB** memblokir operasi `updating` dan `deleting` melalui *Model Boot Events* (melempar exception jika ada kode yang mencoba mengubah atau menghapus log audit).
2. **Aktor Terpercaya:** `actor_id` wajib diisi dari `auth()->id()`, tidak boleh dari payload request.
3. **Catatan Perbaikan Desain `schema.sql` (`ON DELETE CASCADE`):**
   - Pada `schema.sql` baris 341, `fk_att_audits_attendance` menggunakan `ON DELETE CASCADE`. Jika record `attendances` pernah dihapus, jejak auditnya ikut terhapus.
   - **Aturan Wajib:** Programmer **DILARANG** melakukan hard-delete (`DELETE`) pada tabel `attendances` yang memiliki `is_corrected = 1` atau memiliki baris di `attendance_audits` (termasuk saat proses *revoke* cuti—pastikan *revoke* hanya menghapus record `attendances` otomatis yang `leave_request_id = ? AND clock_in_at IS NULL AND is_corrected = 0`).

---

## 5. Keamanan Upload File (Selfie WebRTC & Lampiran Izin/Sakit)

### 5.1 Upload Foto Selfie (`clock-in` & `clock-out`)
1. **Validasi Ukuran & Dimensi:**
   - Ukuran maksimal: `2048 KB` (`max:2048`).
   - Dimensi: minimal `320x240` px, **maksimal `4096x4096` px** (`dimensions:min_width=320,min_height=240,max_width=4096,max_height=4096`) untuk mencegah serangan *decompression bomb* / kehabisan memori PHP.
2. **Validasi Magic Bytes (Anti MIME-Spoofing):**
   - Jangan percaya `Content-Type` header atau ekstensi file dari client.
   - Wajib validasi dengan `finfo` (`File::mimeType()`) dan `getimagesize()` bahwa file benar-benar valid `image/jpeg` atau `image/webp`.
3. **Re-encoding & EXIF Stripping (Wajib):**
   - Untuk menetralkan potensi *polyglot image* (kode PHP/JS tersembunyi di metadata/chunk gambar) dan menghapus metadata EXIF sensitif (koordinat GPS/info perangkat), server **WAJIB** melakukan re-encode gambar melalui GD/Imagick (`imagecreatefromjpeg`/`imagecreatefromwebp` -> `imagejpeg($img, $target, 85)` -> `imagedestroy($img)`) sebelum menulis ke disk private.
4. **Sanitasi Path & Penamaan File:**
   - Abaikan nama file asli dari client (`getClientOriginalName()`).
   - Gunakan penamaan deterministik/UUID server-side: `attendance-photos/{YYYY}/{MM}/{employee_id}_{attendance_id}_{type}_{uuid}.jpg`.
   - Validasi parameter `{type}` pada endpoint download secara ketat: `in_array($type, ['clock_in', 'clock_out'], true)` untuk mencegah *path traversal*.
5. **Header Download Selfie (`GET /api/v1/attendances/{id}/photo/{type}`):**
   - `Content-Type: image/jpeg`
   - `X-Content-Type-Options: nosniff`
   - `Cache-Control: private, no-store, max-age=0` (mencegah foto tertinggal di cache browser bersama).

### 5.2 Upload Lampiran Surat Sakit / Izin (`POST /api/v1/leave-requests`)
1. **Validasi Tipe & Magic Bytes:**
   - Hanya izinkan `application/pdf`, `image/jpeg`, `image/png`.
   - Ukuran maksimal: `5120 KB` (`max:5120`).
   - Validasi magic bytes via `finfo`: untuk gambar gunakan `getimagesize()` + re-encode; untuk PDF pastikan header awal file adalah `%PDF-`.
2. **Penyimpanan & Penamaan:**
   - Simpan di `storage/app/private/leave-docs/{YYYY}/{MM}/{uuid}.{ext}` (ekstensi diturunkan dari hasil validasi MIME di server, bukan dari input pengguna).
3. **Header Download Lampiran (Anti Stored-XSS via PDF):**
   - Endpoint download lampiran **WAJIB** menggunakan header:
     - `Content-Disposition: attachment; filename="lampiran-{leave_request_id}.{ext}"` (**DILARANG** `inline` untuk PDF karena PDF dapat mengeksekusi JavaScript di dalam origin aplikasi).
     - `X-Content-Type-Options: nosniff`
     - `Cache-Control: private, no-store, max-age=0`

---

## 6. Integritas Timestamp, Race Condition & Logika Bisnis

### 6.1 Anti Manipulasi Timestamp (Server-Side Time Authority)
- Pada `clock-in` dan `clock-out`, controller dan service **DILARANG** membaca field waktu apa pun dari request (`clock_in_at`, `clock_out_at`, `attendance_date`, `timestamp`).
- Seluruh evaluasi waktu wajib menggunakan `CarbonImmutable::now('Asia/Jakarta')` di server.
- Untuk shift lintas hari (`shifts.is_overnight = 1`), penentuan `attendance_date` wajib dihitung secara deterministik di server berdasarkan rentang jam shift agar karyawan tidak dapat melakukan *Clock-In* dua kali untuk satu shift yang melewati tengah malam.

### 6.2 Pencegahan Race Condition (Double Clock-In & Kuota Cuti)
1. **Double Clock-In (`POST /api/v1/attendances/clock-in`):**
   - Bungkus proses dalam `DB::transaction()`.
   - Manfaatkan constraint `UNIQUE KEY uq_attendances_emp_date (employee_id, attendance_date)` di MySQL sebagai pertahanan terakhir.
   - Tangkap `QueryException` (SQLSTATE `23000` / error code `1062`), hapus file selfie yang baru ditulis jika ada, dan kembalikan `409 Conflict` (`ALREADY_CLOCKED_IN`).
2. **Double Clock-Out (`POST /api/v1/attendances/clock-out`):**
   - Dalam `DB::transaction()`, kunci baris absensi hari ini dengan `->lockForUpdate()`.
   - Periksa kembali `$attendance->clock_out_at === null` setelah lock didapat. Jika sudah terisi, kembalikan `409 Conflict` (`ALREADY_CLOCKED_OUT`).
3. **Persetujuan, Penolakan & Rollback Kuota Cuti (`approve`, `reject`, `revoke`, `cancel`):**
   - Wajib dibungkus dalam `DB::transaction()`.
   - Kunci baris `leave_requests` dengan `->lockForUpdate()` terlebih dahulu, lalu verifikasi ulang statusnya (`pending` untuk approve/reject; `pending` atau `approved` untuk cancel; `approved` untuk revoke). Jika status sudah berubah oleh request paralel lain, kembalikan `409 Conflict`.
   - Jika jenisnya `annual_leave`, kunci baris `leave_quotas` (`WHERE employee_id = ? AND year = ?`) dengan `->lockForUpdate()`, validasi ulang `remaining_days >= effective_days` sebelum menambah `used_days` (didukung `chk_leave_quotas_balance` di DB).
   - Saat rollback (`cancel`/`revoke`), pastikan `used_days` tidak pernah kurang dari `0` (`max(0, $quota->used_days - $leave->effective_days)`).

---

## 7. Validasi Input, Proteksi API & Keamanan Ekspor Laporan

### 7.1 Validasi Input, SQL Injection, XSS & Mass Assignment
1. **Form Request Validation:** Seluruh endpoint mutasi wajib menggunakan Laravel `FormRequest` dengan aturan tipe data, panjang maksimal, enum, dan format tanggal yang ketat.
2. **Anti Mass Assignment:**
   - Seluruh Eloquent Model **WAJIB** mendefinisikan `$fillable` secara eksplisit (**DILARANG** `$guarded = []`).
   - Kolom sensitif seperti `role`, `is_active`, `status`, `used_days`, `late_minutes`, `work_duration_minutes`, `is_early_leave`, `is_corrected`, `approved_by`, `employee_id` **TIDAK BOLEH** diisi langsung dari `$request->all()`. Selalu gunakan `$request->validated()` dan tetapkan kolom otoritatif secara eksplisit di Service layer.
3. **Anti SQL Injection:**
   - Gunakan Eloquent ORM / Query Builder dengan *parameter binding*.
   - **DILARANG** menyisipkan variabel user ke `DB::raw()`, `whereRaw()`, `selectRaw()`, atau `orderByRaw()`. Parameter sorting (`sort_by`, `sort_dir`) wajib divalidasi dengan *strict whitelist*.
4. **Anti XSS:**
   - Pada template Blade, wajib gunakan `{{ $var }}` (*auto-escaped*). **DILARANG** menggunakan `{!! $var !!}` untuk data input pengguna (`reason`, `notes`, `full_name`, `rejection_reason`, `description`).

### 7.2 Proteksi CSRF, CORS & Rate Limiting
1. **CSRF Protection:** Seluruh endpoint mutasi (`POST`, `PUT`, `PATCH`, `DELETE`) di `/api/v1/*` wajib melewati middleware `ValidateCsrfToken` (Sanctum stateful). Header `X-XSRF-TOKEN` atau `X-CSRF-TOKEN` wajib tervalidasi.
2. **CORS (`config/cors.php`):**
   - `allowed_origins` wajib disetel eksplisit ke domain aplikasi (`env('APP_URL')`), **DILARANG** menggunakan wildcard `['*']` karena `supports_credentials` bernilai `true`.
3. **Rate Limiting (`RateLimiter`):**
   - `POST /api/v1/auth/login`: maksimal **5 req/menit** per kombinasi IP + identifier (`429 Too Many Requests`).
   - `POST /api/v1/attendances/clock-in` & `clock-out`: maksimal **10 req/menit** per user ID.
   - `POST /api/v1/leave-requests`: maksimal **10 req/menit** per user ID.
   - `GET /api/v1/admin/reports/attendances/export`: maksimal **5 req/menit** per admin user (mencegah *Denial of Service* akibat generasi PDF/Excel berulang).
   - Global API `/api/v1/*`: maksimal **120 req/menit** per user/IP.

### 7.3 Keamanan Ekspor Laporan (Excel `.xlsx` & PDF `.pdf`)
1. **Anti Formula Injection / CSV Injection (CWE-1236) pada `maatwebsite/excel`:**
   - Setiap sel teks yang berasal dari input pengguna (`full_name`, `employee_code`, nama departemen/jabatan, `clock_in_notes`, `clock_out_notes`, `reason`) **WAJIB** disanitasi sebelum ditulis ke spreadsheet:
     - Jika nilai string diawali karakter `=`, `+`, `-`, `@`, `\t` (`0x09`), atau `\r` (`0x0D`), awali dengan tanda kutip tunggal `'` (contoh: `'=HYPERLINK(...)`) **DAN/ATAU** paksa tipe sel sebagai string eksplisit menggunakan `DataType::TYPE_STRING` pada PhpSpreadsheet.
2. **Anti SSRF & XSS pada `barryvdh/laravel-dompdf`:**
   - Wajib konfigurasi `'isRemoteEnabled' => false` pada `config/dompdf.php` (atau opsi DomPDF) agar DomPDF tidak dapat melakukan request HTTP/file eksternal (mencegah SSRF).
   - Seluruh data pada view Blade PDF wajib di-escape dengan `{{ }}`.

### 7.4 HTTP Security Headers & Penanganan Error
- Tambahkan middleware global untuk menyertakan header keamanan berikut pada seluruh response web & API:
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (saat HTTPS aktif)
  - `X-Frame-Options: DENY`
  - `X-Content-Type-Options: nosniff`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: camera=(self), microphone=(), geolocation=()` (membatasi akses kamera hanya untuk origin sendiri sesuai kebutuhan WebRTC selfie)
  - `Content-Security-Policy`: batasi `default-src 'self'`, `script-src 'self'` (atau nonce untuk inline script), `img-src 'self' blob: data:` (diperlukan untuk preview `<canvas>` selfie WebRTC), `frame-ancestors 'none'`.
- **Produksi (`APP_DEBUG=false`):** Exception handler wajib mengembalikan format JSON standar (`500 INTERNAL_SERVER_ERROR`) tanpa *stack trace*, path file server, atau pesan error SQL ke client.

---

## 8. Daftar Periksa Wajib untuk Programmer (Pre-Audit Checklist)

Sebelum kode diserahkan ke tahap **Code Audit (Mode 2)**, Programmer wajib memastikan seluruh poin berikut terpenuhi:
- [ ] `SESSION_ENCRYPT=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SECURE_COOKIE=true`, dan `APP_DEBUG=false` di konfigurasi produksi.
- [ ] Middleware `EnsureUserIsActive` aktif pada semua route terautentikasi dan pencabutan sesi di tabel `sessions` dijalankan saat karyawan dinonaktifkan atau password diganti.
- [ ] Seluruh endpoint memiliki proteksi Role (`admin_hrd` / `employee`) dan Policy anti-IDOR (termasuk endpoint download foto selfie, lampiran cuti, dan notifikasi).
- [ ] Foto selfie dan lampiran cuti disimpan di `storage/app/private`, divalidasi *magic bytes*-nya, gambar di-re-encode untuk strip EXIF/payload, dan PDF lampiran disajikan dengan `Content-Disposition: attachment`.
- [ ] Timestamp `clock_in_at` dan `clock_out_at` murni berasal dari server (`CarbonImmutable::now('Asia/Jakarta')`).
- [ ] Transaksi Clock-In/Out dan persetujuan/rollback kuota cuti menggunakan `DB::transaction()` + `lockForUpdate()` + penanganan `23000` unique constraint.
- [ ] Seluruh Model menggunakan `$fillable` eksplisit, FormRequest menggunakan `$request->validated()`, dan tidak ada `DB::raw()` / `{!! !!}` dengan input pengguna.
- [ ] Ekspor Excel menyertakan sanitasi *Formula Injection* (`=`, `+`, `-`, `@`, `\t`, `\r`) dan DomPDF menyetel `isRemoteEnabled => false`.
