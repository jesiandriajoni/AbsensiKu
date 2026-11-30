# Security Audit Report (`SECURITY_AUDIT.md`)
## Sistem Absensi Karyawan

**Tanggal Audit:** 30 November 2026  
**Auditor:** Senior Application Security Engineer (AppSec / DevSecOps) — Mode 2: Code Audit (SAST)  
**Dokumen Acuan:** [SECURITY_SPEC.md](file:///c:/laragon/www/absensi_test/docs/devsecops/SECURITY_SPEC.md)  
**Cakupan Audit:** `app/`, `bootstrap/`, `config/`, `database/migrations/`, `resources/views/`, `routes/`, `.env.example`

---

## 1. Ringkasan Eksekutif

Audit keamanan statis (SAST) menyeluruh telah dilakukan terhadap seluruh kode sumber aplikasi **Sistem Absensi Karyawan** berdasarkan kontrol wajib pada `SECURITY_SPEC.md` dan standar **OWASP Top 10 (2021)** / **OWASP API Security Top 10 (2023)**.

- **Temuan CRITICAL:** 0
- **Temuan HIGH:** 0
- **Temuan MEDIUM:** 1
- **Temuan LOW:** 2

Seluruh kontrol keamanan kritikal — meliputi autentikasi Sanctum *stateful cookie*, pencabutan sesi *real-time*, RBAC & proteksi anti-IDOR berbasis Policy, validasi *magic bytes* & *GD re-encoding* pada upload file di *private storage*, otoritas waktu server `Asia/Jakarta`, pencegahan *race condition* (`DB::transaction()` + `lockForUpdate()`), *immutability* `AttendanceAudit`, proteksi SQLi/XSS/Mass Assignment, sanitasi *Formula Injection* Excel, dan konfigurasi DomPDF `enable_remote => false` — telah terimplementasi dengan baik.

---

## 2. Hasil Verifikasi Kontrol Keamanan Wajib

| Domain Kontrol | Status | Bukti Implementasi Terverifikasi |
| :--- | :---: | :--- |
| **Sanctum Stateful & Session Security** | PASS | `bootstrap/app.php:26` (`statefulApi()`), `config/session.php` (`database`, JSON serialization), `.env.example` (`SESSION_ENCRYPT=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `SESSION_LIFETIME=120`). |
| **Session Fixation & Logout** | PASS | `AuthController::login()` memanggil `$request->session()->regenerate()`; `logout()` memanggil `Auth::guard('web')->logout()`, `invalidate()`, dan `regenerateToken()`. |
| **Anti User Enumeration** | PASS | `AuthController::login()` (`lines 38-44`) mengembalikan HTTP `401` `INVALID_CREDENTIALS` identik untuk user tidak ditemukan, user/karyawan nonaktif, maupun password salah. |
| **Pencabutan Sesi (Password & Nonaktif)** | PASS | `AuthController::updatePassword()` (`lines 138-146`) menghapus sesi lain di tabel `sessions` dan me-regenerate sesi; `EmployeeController::updateStatus()` (`lines 150-160`) menonaktifkan `users.is_active` dan menghapus seluruh sesi user di `DB::transaction()`; `EnsureUserIsActive` aktif pada semua route terautentikasi. |
| **Rate Limiting** | PASS | `AppServiceProvider::boot()` (`lines 19-39`) mengonfigurasi `login` (5/min), `attendance` (10/min), `leave-submit` (10/min), `report-export` (5/min), dan `api` (120/min). |
| **RBAC & Anti-IDOR** | PASS | `routes/api.php` memisahkan route admin dengan `role:admin_hrd`; `AttendancePolicy`, `LeaveRequestPolicy`, dan `NotificationPolicy` dipanggil via `$this->authorize()`; `AttendanceController::history()` memaksa `employee_id` dari user login untuk non-admin; path file fisik disembunyikan lewat `$hidden`. |
| **File Upload Security** | PASS | `FileUploadService` memvalidasi *magic bytes* via `\finfo`, dimensi max `4096x4096`, me-re-encode gambar via GD (`imagejpeg`/`imagepng`) untuk strip EXIF & payload, memvalidasi header `%PDF-`, menyimpan di `storage/app/private` tanpa symlink `public/storage`. Endpoint download memakai `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store, max-age=0`, dan `Content-Disposition: attachment` untuk lampiran cuti. |
| **Server-Side Time & Anti Race Condition** | PASS | `AttendanceService` & `ShiftService` memakai `CarbonImmutable::now('Asia/Jakarta')` dan tidak menerima timestamp dari request; `clockIn` memakai `DB::transaction()` + catch `23000` (`409`); `clockOut` & seluruh mutasi cuti (`approve`, `reject`, `cancelByEmployee`, `revokeByAdmin`) memakai `DB::transaction()` + `lockForUpdate()`. |
| **Audit Trail Immutability** | PASS | `AttendanceAudit::booted()` (`lines 34-43`) memblokir `updating` dan `deleting` dengan `RuntimeException`; `actor_id` diambil dari `auth()->id()`; `LeaveService::cleanupAutoAttendances()` hanya menghapus baris otomatis (`clock_in_at IS NULL` dan `is_corrected = false`). |
| **SQLi, XSS, Mass Assignment** | PASS | Seluruh 11 model mendefinisikan `$fillable` eksplisit; FormRequest menggunakan `$request->validated()`; tidak ada `{!! !!}` atau sink DOM XSS (`innerHTML`, `x-html`) di Blade; tidak ada input pengguna di `DB::raw`/`orderByRaw`. |
| **Excel Formula Injection & DomPDF SSRF** | PASS | `ReportExportService::sanitizeSpreadsheetCell()` mengawali `=`, `+`, `-`, `@`, `\t`, `\r` dengan `'` dan `AttendanceSummarySheet`/`AttendanceDetailSheet` memaksa `DataType::TYPE_STRING`; `config/dompdf.php:270` (`enable_remote => false`) & `ReportExportService.php:194` (`isRemoteEnabled => false`). |

---

## 3. Daftar Temuan Keamanan

### 1. [SEVERITY: MEDIUM] Kebijakan `Content-Security-Policy` Masih Mengizinkan `'unsafe-inline'` dan `'unsafe-eval'`
- **Lokasi:** [SecurityHeaders.php](file:///c:/laragon/www/absensi_test/app/Http/Middleware/SecurityHeaders.php#L23-L26) (`handle()`) dan [app.blade.php](file:///c:/laragon/www/absensi_test/resources/views/layouts/app.blade.php#L8-L9)
- **Analisis Risiko:** Header `Content-Security-Policy` saat ini menetapkan `script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net`. Pengaktifan `'unsafe-inline'` dan `'unsafe-eval'` mengurangi efektivitas mitigasi *defense-in-depth* CSP apabila di masa depan terdapat celah injeksi DOM/HTML, serta bergantung pada CDN eksternal untuk Tailwind/Alpine.js (`SECURITY_SPEC.md` §7.4 mensyaratkan `script-src 'self'` atau berbasis *nonce*).
- **Langkah Remediasi:**
  1. Pada fase hardening produksi, bundel aset CSS/JS secara lokal melalui Vite (`@vite`) dan gunakan build CSP-friendly Alpine.js (`@alpinejs/csp`) untuk menghilangkan kebutuhan `'unsafe-eval'`.
  2. Terapkan CSP berbasis *nonce* per-request untuk blok `<script>` inline:
     ```php
     $nonce = base64_encode(random_bytes(16));
     // Sisipkan 'nonce-{$nonce}' pada script-src dan hapus 'unsafe-inline' 'unsafe-eval'
     ```

---

### 2. [SEVERITY: LOW] Aturan Kompleksitas Password Belum Memaksa Huruf Besar & Kecil (`mixedCase`)
- **Lokasi:** [UpdatePasswordRequest.php](file:///c:/laragon/www/absensi_test/app/Http/Requests/Auth/UpdatePasswordRequest.php#L24) dan [StoreEmployeeRequest.php](file:///c:/laragon/www/absensi_test/app/Http/Requests/Master/StoreEmployeeRequest.php#L26)
- **Analisis Risiko:** Aturan validasi `Password::min(8)->letters()->numbers()` pada Laravel hanya memeriksa keberadaan minimal satu huruf (tanpa membedakan kapital/kecil) dan satu angka, sedangkan `SECURITY_SPEC.md` §2.3 mensyaratkan kombinasi huruf besar, huruf kecil, dan angka.
- **Langkah Remediasi:** Tambahkan `->mixedCase()` pada aturan validasi password:
  ```php
  Password::min(8)->mixedCase()->letters()->numbers()
  ```

---

### 3. [SEVERITY: LOW] Format JSON Standar untuk Fallback Error 500 Belum Didefinisikan Eksplisit
- **Lokasi:** [bootstrap/app.php](file:///c:/laragon/www/absensi_test/bootstrap/app.php#L33-L87)
- **Analisis Risiko:** `bootstrap/app.php` sudah menangani exception validasi, autentikasi, otorisasi, 404, dan rate limit dengan format JSON `{success: false, message, error_code}`. Namun untuk exception tak terduga (`500`), aplikasi masih mengandalkan respons default Laravel (`{"message": "Server Error"}` saat `APP_DEBUG=false`) dan belum menyertakan field `error_code: "INTERNAL_SERVER_ERROR"` sesuai `SECURITY_SPEC.md` §7.4. (Catatan: pastikan pula `.env` produksi menggunakan konfigurasi dari `.env.example` dengan `APP_DEBUG=false` dan `SESSION_SECURE_COOKIE=true`).
- **Langkah Remediasi:** Tambahkan renderer fallback untuk `\Throwable` ketika `! config('app.debug')` di `bootstrap/app.php`:
  ```php
  $exceptions->render(function (\Throwable $e, Request $request) {
      if (($request->is('api/*') || $request->expectsJson()) && ! config('app.debug')) {
          return response()->json([
              'success' => false,
              'message' => 'Terjadi kesalahan internal pada server.',
              'error_code' => 'INTERNAL_SERVER_ERROR',
          ], 500);
      }
  });
  ```

---

## 4. Re-Audit Perubahan Perbaikan Bug (BUG-001, BUG-002, BUG-003)

Audit ulang telah dilakukan terhadap file yang dimodifikasi pasca-perbaikan bug:

| ID Bug | File Terdampak | Hasil Verifikasi Keamanan |
| :--- | :--- | :--- |
| **BUG-001** | [AttendanceReportExport.php](file:///c:/laragon/www/absensi_test/app/Exports/AttendanceReportExport.php#L6-L9) | **PASS** — Penambahan interface `Maatwebsite\Excel\Concerns\Export` tidak mengubah logika sanitasi *Formula Injection* (`ReportExportService::sanitizeSpreadsheetCell()` dan `DataType::TYPE_STRING`) pada `AttendanceSummarySheet` dan `AttendanceDetailSheet`. |
| **BUG-002** | [AppServiceProvider.php](file:///c:/laragon/www/absensi_test/app/Providers/AppServiceProvider.php#L22) | **PASS (Peningkatan Keamanan)** — Pendaftaran eksplisit `Gate::policy(DatabaseNotification::class, NotificationPolicy::class)` memastikan otorisasi anti-IDOR pada `NotificationController::markRead()` berjalan deterministik untuk model vendor `DatabaseNotification`. |
| **BUG-003** | [AttendanceService.php](file:///c:/laragon/www/absensi_test/app/Services/AttendanceService.php#L32-L166), [LeaveService.php](file:///c:/laragon/www/absensi_test/app/Services/LeaveService.php#L41-L203), [ReportExportService.php](file:///c:/laragon/www/absensi_test/app/Services/ReportExportService.php#L58-L83), [ShiftService.php](file:///c:/laragon/www/absensi_test/app/Services/ShiftService.php#L47-L76) | **PASS** — Seluruh query `whereDate(...)` menggunakan *parameter binding* Eloquent dengan string tanggal `Y-m-d` yang diformat di server (`CarbonImmutable` zona waktu `Asia/Jakarta`), tanpa interpolasi input mentah pengguna (bebas SQL Injection). |

---

## 5. Keputusan Akhir

Tidak ditemukan kerentanan dengan tingkat keparahan **CRITICAL** maupun **HIGH**. Seluruh kontrol keamanan inti pada spesifikasi desain telah diimplementasikan secara tepat. Temuan tingkat Medium dan Low di atas bersifat penguatan (*hardening*) yang dapat ditindaklanjuti sebelum atau pada fase deployment produksi.

**STATUS: APPROVED FOR RELEASE**
