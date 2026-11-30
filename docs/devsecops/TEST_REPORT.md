# QA Test Report — Sistem Absensi Karyawan

**Tanggal Eksekusi Awal:** 30 November 2026 (25 passed, 5 failed — `BUG-001`, `BUG-002`, `BUG-003` ditemukan)  
**Tanggal Verifikasi Ulang:** 30 November 2026 (Setelah perbaikan oleh Programmer)  
**Environment:** PHP 8.3.28, Laravel 13.17, PHPUnit 12.5.45 (`phpunit.xml`: SQLite `:memory:`)  
**Perintah Eksekusi:** `C:\laragon\bin\php\php-8.3.28-nts-Win32-vs16-x64\php.exe artisan test`  
**Ringkasan Eksekusi Terbaru:** **30 tests** | **30 passed** | **0 failed** | **201 assertions** | **3301 ms**

---

## 1. Matriks Hasil Pengujian (Automated Test Matrix)

| ID Test Case | File & Method | Skenario | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| TC-001 | `Unit\ExampleTest::test_that_true_is_true` | Smoke unit test | Assertion true | `PASS` |
| TC-002 | `Feature\AttendanceTest::test_home_redirects_to_login` | Akses `/` redirect ke `/login` | HTTP 302 -> `/login` | `PASS` |
| TC-003 | `Feature\AttendanceTest::test_login_success_and_generic_error_on_invalid_or_inactive` | Login valid & invalid | 200 OK / 401 `INVALID_CREDENTIALS` | `PASS` |
| TC-004 | `Feature\AttendanceTest::test_employee_cannot_access_admin_endpoints` | RBAC karyawan ke endpoint admin | 403 `FORBIDDEN` | `PASS` |
| TC-005 | `Feature\AttendanceTest::test_clock_in_clock_out_and_idor_protection_on_photo` | Clock-In, cegah double Clock-In, anti-IDOR foto, Clock-Out | 201 / 409 / 403 / 200 | `PASS` |
| TC-006 | `Feature\AttendanceTest::test_leave_submit_approve_and_revoke_with_quota_rollback` | Submit cuti, approve potong kuota, revoke kembalikan kuota | 201 / 200 (`used_days`: 2 -> 0) | `PASS` |
| TC-007 | `Feature\AttendanceTest::test_attendance_audit_is_immutable` | Audit log absensi tidak bisa diubah | `RuntimeException` saat update | `PASS` |
| TC-008 | `Feature\AttendanceTest::test_spreadsheet_formula_injection_sanitization` | Sanitasi formula injection (`=`, `+`, `-`, `@`) | Prefix `'` ditambahkan | `PASS` |
| TC-009 | `Feature\AuthTest::test_login_succeeds_with_email_and_username_for_active_users` | Login dengan email & NIP/username | 200 OK + `redirect_to` sesuai role | `PASS` |
| TC-010 | `Feature\AuthTest::test_login_rejects_invalid_password_inactive_user_and_inactive_employee` | Tolak password salah, user nonaktif, karyawan nonaktif | 401 `INVALID_CREDENTIALS` | `PASS` |
| TC-011 | `Feature\AuthTest::test_me_and_logout_endpoints` | Ambil profil `/auth/me` & logout `/auth/logout` | 200 OK | `PASS` |
| TC-012 | `Feature\AuthTest::test_update_password_validates_current_password_and_updates_hash` | Validasi `current_password` salah & ganti password berhasil | 422 -> 200 OK + hash baru valid | `PASS` |
| TC-013 | `Feature\MasterDataTest::test_department_crud_and_delete_protection` | CRUD Departemen + proteksi hapus `409 Conflict` | 201 / 200 / 409 `RESOURCE_IN_USE` | `PASS` |
| TC-014 | `Feature\MasterDataTest::test_position_crud_and_delete_protection` | CRUD Jabatan + proteksi hapus `409 Conflict` | 201 / 200 / 409 `RESOURCE_IN_USE` | `PASS` |
| TC-015 | `Feature\MasterDataTest::test_employee_create_update_and_deactivate_preserves_history` | Tambah karyawan, tolak duplikat NIP/Email, nonaktifkan & pertahankan histori | 201 / 422 / 200 / 401 saat login ulang | `PASS` |
| TC-016 | `Feature\MasterDataTest::test_employee_cannot_access_master_data_endpoints` | RBAC karyawan ke endpoint Master Data | 403 `FORBIDDEN` | `PASS` |
| TC-017 | `Feature\ShiftAndHolidayTest::test_shift_crud_overnight_detection_and_delete_protection` | Buat shift overnight, hapus shift tak terpakai, tolak hapus shift aktif (`409`) | 201 (`is_overnight: true`) / 200 / 409 | `PASS` |
| TC-018 | `Feature\ShiftAndHolidayTest::test_shift_assignment_and_overlap_prevention` | Assign shift & cegah jadwal bentrok | 422 `SCHEDULE_OVERLAP` / 201 | `PASS` |
| TC-019 | `Feature\ShiftAndHolidayTest::test_holiday_crud_and_rbac` | RBAC & CRUD Hari Libur Nasional | 403 / 201 / 200 | `PASS` |
| TC-020 | `Feature\AttendanceFlowTest::test_clock_in_on_time_and_clock_out_normal` | Clock-In tepat waktu, Clock-Out normal, cegah double Clock-Out | 201 (`present`) / 200 / 409 | `PASS` |
| TC-021 | `Feature\AttendanceFlowTest::test_clock_in_late_and_early_leave` | Clock-In terlambat & Clock-Out pulang cepat | 201 (`late`) / 200 (`is_early_leave: true`) | `PASS` |
| TC-022 | `Feature\AttendanceFlowTest::test_clock_out_without_clock_in_and_invalid_selfie_rejected` | Tolak Clock-Out tanpa Clock-In & tolak dimensi selfie < 320x240 | 422 `NOT_CLOCKED_IN` / 422 `VALIDATION_ERROR` | `PASS` |
| TC-023 | `Feature\AttendanceFlowTest::test_clock_in_rejected_on_holiday_or_approved_leave` | Tolak Clock-In pada hari libur nasional (`2026-12-25`) & saat cuti disetujui | 422 `NO_ACTIVE_SHIFT` & `ON_APPROVED_LEAVE` | `PASS` |
| TC-024 | `Feature\AttendanceFlowTest::test_admin_correction_recalculates_creates_audit_and_notifies_employee` | Koreksi Admin, audit trail, notifikasi, & cek `/attendances/history` | 200 OK & `summary.present == 1` | `PASS` |
| TC-025 | `Feature\LeaveAndQuotaTest::test_leave_validation_overlap_holiday_and_quota_exhaustion` | Validasi akhir pekan (`0` hari efektif), kuota kurang, & tanggal bentrok | 422 `NO_EFFECTIVE_WORK_DAYS`, `INSUFFICIENT_LEAVE_QUOTA`, `DATE_OVERLAP` | `PASS` |
| TC-026 | `Feature\LeaveAndQuotaTest::test_sick_leave_attachment_idor_and_no_quota_deduction` | Izin sakit + lampiran, anti-IDOR lampiran, approve tidak potong kuota | 201 / 403 / 200 (`used_days == 0`) | `PASS` |
| TC-027 | `Feature\LeaveAndQuotaTest::test_reject_leave_and_employee_cancel_approved_leave_restores_quota` | Tolak izin dengan alasan, cegah double-approve (409), & karyawan cancel cuti disetujui | 200 / 409 / 403 / 200 (`used_days == 0`) | `PASS` |
| TC-028 | `Feature\ReportAndNotificationTest::test_admin_dashboard_summary_and_attendance_reports` | Ringkasan dashboard harian & laporan absensi | `present_count == 1`, `not_clocked_in_count == 2` | `PASS` |
| TC-029 | `Feature\ReportAndNotificationTest::test_admin_can_export_xlsx_and_pdf_reports_and_employee_is_forbidden` | RBAC & Ekspor `.xlsx` dan `.pdf` | 403 untuk karyawan, 200 binary `.xlsx` & `.pdf` | `PASS` |
| TC-030 | `Feature\ReportAndNotificationTest::test_notifications_mark_read_and_idor_protection` | List notifikasi, anti-IDOR, mark read satuan & semua | 403 (orang lain), 200 OK (pemilik) | `PASS` |

---

## 2. Riwayat Perbaikan Bug (Verified Fixed)

- **BUG-001 (Critical) — Ekspor `.xlsx` HTTP 500:** Telah diperbaiki dan diverifikasi lulus pada TC-029.
- **BUG-002 (High) — Mark Notification Read HTTP 403 untuk Pemilik:** Telah diperbaiki dan diverifikasi lulus pada TC-030.
- **BUG-003 (Medium) — Kueri Tanggal pada SQLite:** Telah diperbaiki dan diverifikasi lulus pada TC-023, TC-024, dan TC-028.

---

## 3. Keputusan Akhir

**STATUS: PASSED**
