-- ============================================================================
-- Sistem Absensi Karyawan - Skema Database MySQL 8.0
-- Engine      : InnoDB
-- Charset     : utf8mb4 / utf8mb4_unicode_ci
-- Timezone    : Asia/Jakarta (+07:00) pada lapisan aplikasi
-- Referensi   : docs/devsecops/FSD.md (v1.0)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ----------------------------------------------------------------------------
-- 1. AUTENTIKASI & SESI (Laravel 11 + Sanctum Stateful)
-- ----------------------------------------------------------------------------

-- Tabel akun pengguna untuk autentikasi dan otorisasi berbasis peran (RBAC)
CREATE TABLE `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key akun pengguna',
    `name` VARCHAR(150) NOT NULL COMMENT 'Nama tampilan akun pengguna',
    `email` VARCHAR(191) NOT NULL COMMENT 'Email unik untuk login (identifier)',
    `username` VARCHAR(64) NULL COMMENT 'Username opsional unik sebagai alternatif identifier login',
    `password` VARCHAR(255) NOT NULL COMMENT 'Hash kata sandi (bcrypt/argon2id)',
    `role` ENUM('admin_hrd', 'employee') NOT NULL DEFAULT 'employee' COMMENT 'Peran akses RBAC sistem',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Status aktif akun; disinkronkan saat karyawan dinonaktifkan',
    `email_verified_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Waktu verifikasi email',
    `last_login_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Timestamp login terakhir yang berhasil',
    `remember_token` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Token remember-me Laravel',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_username` (`username`),
    KEY `idx_users_role_active` (`role`, `is_active`),
    KEY `idx_users_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Akun autentikasi pengguna dan peran RBAC';

-- Tabel token reset kata sandi standar Laravel 11
CREATE TABLE `password_reset_tokens` (
    `email` VARCHAR(191) NOT NULL COMMENT 'Email akun yang meminta reset kata sandi',
    `token` VARCHAR(255) NOT NULL COMMENT 'Token reset kata sandi ter-hash',
    `created_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Waktu pembuatan token',
    PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Token reset kata sandi bawaan Laravel';

-- Tabel sesi browser untuk autentikasi stateful Laravel Sanctum
CREATE TABLE `sessions` (
    `id` VARCHAR(255) NOT NULL COMMENT 'ID sesi Laravel',
    `user_id` BIGINT UNSIGNED NULL COMMENT 'Referensi opsional ke users.id',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL COMMENT 'Alamat IP klien (IPv4/IPv6)',
    `user_agent` TEXT NULL COMMENT 'Informasi browser/perangkat pengguna',
    `payload` LONGTEXT NOT NULL COMMENT 'Payload sesi terserialisasi',
    `last_activity` INT NOT NULL COMMENT 'Epoch detik aktivitas terakhir',
    PRIMARY KEY (`id`),
    KEY `idx_sessions_user_id` (`user_id`),
    KEY `idx_sessions_last_activity` (`last_activity`),
    CONSTRAINT `fk_sessions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Penyimpanan sesi stateful web browser';

-- ----------------------------------------------------------------------------
-- 2. MASTER DATA ORGANISASI & KARYAWAN
-- ----------------------------------------------------------------------------

-- Tabel master departemen organisasi
CREATE TABLE `departments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key departemen',
    `code` VARCHAR(32) NOT NULL COMMENT 'Kode singkat unik departemen (mis. ENG, HRD)',
    `name` VARCHAR(100) NOT NULL COMMENT 'Nama unik departemen',
    `description` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Deskripsi singkat departemen',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Status aktif departemen (1=aktif, 0=nonaktif)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_departments_code` (`code`),
    UNIQUE KEY `uq_departments_name` (`name`),
    KEY `idx_departments_active` (`is_active`),
    KEY `idx_departments_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Master data departemen perusahaan';

-- Tabel master jabatan / posisi karyawan
CREATE TABLE `positions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key jabatan',
    `code` VARCHAR(32) NOT NULL COMMENT 'Kode singkat unik jabatan (mis. BE-DEV)',
    `name` VARCHAR(100) NOT NULL COMMENT 'Nama unik jabatan',
    `description` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Deskripsi singkat jabatan',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Status aktif jabatan (1=aktif, 0=nonaktif)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_positions_code` (`code`),
    UNIQUE KEY `uq_positions_name` (`name`),
    KEY `idx_positions_active` (`is_active`),
    KEY `idx_positions_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Master data jabatan/posisi karyawan';

-- Tabel profil master karyawan (relasi 1-ke-1 dengan users)
CREATE TABLE `employees` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key karyawan',
    `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'Relasi 1-ke-1 ke akun login pada tabel users',
    `department_id` BIGINT UNSIGNED NOT NULL COMMENT 'Departemen tempat karyawan bernaung',
    `position_id` BIGINT UNSIGNED NOT NULL COMMENT 'Jabatan karyawan saat ini',
    `employee_code` VARCHAR(50) NOT NULL COMMENT 'Nomor Induk Pegawai (NIP) unik, dapat dipakai login',
    `full_name` VARCHAR(150) NOT NULL COMMENT 'Nama lengkap karyawan',
    `email` VARCHAR(191) NOT NULL COMMENT 'Email kantor unik karyawan',
    `phone` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Nomor telepon kontak opsional',
    `join_date` DATE NOT NULL COMMENT 'Tanggal mulai bergabung karyawan',
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active' COMMENT 'Status kepegawaian; inactive memblokir login & absensi',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_employees_user_id` (`user_id`),
    UNIQUE KEY `uq_employees_code` (`employee_code`),
    UNIQUE KEY `uq_employees_email` (`email`),
    KEY `idx_employees_dept_status` (`department_id`, `status`),
    KEY `idx_employees_position` (`position_id`),
    KEY `idx_employees_status` (`status`),
    KEY `idx_employees_full_name` (`full_name`),
    KEY `idx_employees_deleted_at` (`deleted_at`),
    CONSTRAINT `fk_employees_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_employees_department`
        FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_employees_position`
        FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Master profil karyawan yang terhubung ke akun pengguna, departemen, dan jabatan';

-- ----------------------------------------------------------------------------
-- 3. MULTI-SHIFT, JADWAL KERJA & HARI LIBUR NASIONAL
-- ----------------------------------------------------------------------------

-- Tabel template shift kerja
CREATE TABLE `shifts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key template shift',
    `code` VARCHAR(32) NOT NULL COMMENT 'Kode unik shift (mis. PAGI, MALAM)',
    `name` VARCHAR(100) NOT NULL COMMENT 'Nama unik template shift',
    `clock_in_time` TIME NOT NULL COMMENT 'Jam masuk standar shift (HH:MM:SS)',
    `clock_out_time` TIME NOT NULL COMMENT 'Jam pulang standar shift (HH:MM:SS)',
    `late_tolerance_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'Toleransi keterlambatan dalam menit (>= 0)',
    `is_overnight` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Penanda shift lintas hari (true jika clock_out_time < clock_in_time)',
    `work_days` JSON NOT NULL COMMENT 'Array hari kerja ISO-8601 (1=Senin..7=Minggu), misal [1,2,3,4,5]',
    `allow_holiday_work` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Mengizinkan clock-in pada hari libur/akhir pekan dengan flag is_holiday_work',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Status aktif template shift',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete timestamp',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_shifts_code` (`code`),
    UNIQUE KEY `uq_shifts_name` (`name`),
    KEY `idx_shifts_active` (`is_active`),
    KEY `idx_shifts_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Template jadwal jam kerja (multi-shift)';

-- Tabel penetapan jadwal shift per karyawan dengan rentang tanggal efektif
CREATE TABLE `shift_assignments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key penetapan shift',
    `employee_id` BIGINT UNSIGNED NOT NULL COMMENT 'Karyawan penerima jadwal shift',
    `shift_id` BIGINT UNSIGNED NOT NULL COMMENT 'Template shift yang ditetapkan',
    `effective_from` DATE NOT NULL COMMENT 'Tanggal mulai berlakunya jadwal shift',
    `effective_to` DATE NULL DEFAULT NULL COMMENT 'Tanggal berakhir jadwal (NULL = berlaku seterusnya)',
    `assigned_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'User Admin/HRD yang menetapkan jadwal',
    `notes` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Catatan penetapan jadwal opsional',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    PRIMARY KEY (`id`),
    KEY `idx_shift_assign_emp_range` (`employee_id`, `effective_from`, `effective_to`),
    KEY `idx_shift_assign_shift` (`shift_id`),
    CONSTRAINT `chk_shift_assign_dates` CHECK (`effective_to` IS NULL OR `effective_to` >= `effective_from`),
    CONSTRAINT `fk_shift_assign_employee`
        FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_shift_assign_shift`
        FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_shift_assign_assigned_by`
        FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Penetapan jadwal shift karyawan berdasarkan rentang tanggal efektif';

-- Tabel kalender hari libur nasional / perusahaan
CREATE TABLE `holidays` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key hari libur',
    `date` DATE NOT NULL COMMENT 'Tanggal libur unik (YYYY-MM-DD)',
    `name` VARCHAR(150) NOT NULL COMMENT 'Nama hari libur nasional/perusahaan',
    `is_national_holiday` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Penanda hari libur nasional (1=ya, 0=libur internal)',
    `description` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Keterangan tambahan opsional',
    `created_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'User Admin/HRD pembuat entri libur',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_holidays_date` (`date`),
    KEY `idx_holidays_date_national` (`date`, `is_national_holiday`),
    CONSTRAINT `fk_holidays_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kalender hari libur nasional dan perusahaan';

-- ----------------------------------------------------------------------------
-- 4. IZIN, SAKIT, CUTI & KUOTA CUTI TAHUNAN
-- ----------------------------------------------------------------------------

-- Tabel saldo kuota cuti tahunan per karyawan per tahun
CREATE TABLE `leave_quotas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key kuota cuti',
    `employee_id` BIGINT UNSIGNED NOT NULL COMMENT 'Karyawan pemilik kuota cuti',
    `year` SMALLINT UNSIGNED NOT NULL COMMENT 'Tahun berlaku kuota cuti (mis. 2026)',
    `total_days` SMALLINT UNSIGNED NOT NULL DEFAULT 12 COMMENT 'Total jatah cuti tahunan (hari)',
    `used_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Jumlah hari cuti yang telah terpakai/disetujui',
    `remaining_days` SMALLINT UNSIGNED GENERATED ALWAYS AS (`total_days` - `used_days`) STORED COMMENT 'Sisa kuota cuti otomatis (total_days - used_days)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_leave_quotas_emp_year` (`employee_id`, `year`),
    KEY `idx_leave_quotas_year` (`year`),
    CONSTRAINT `chk_leave_quotas_year` CHECK (`year` BETWEEN 2000 AND 2100),
    CONSTRAINT `chk_leave_quotas_balance` CHECK (`used_days` <= `total_days`),
    CONSTRAINT `fk_leave_quotas_employee`
        FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Kuota cuti tahunan karyawan; dikunci dengan FOR UPDATE saat persetujuan/rollback';

-- Tabel pengajuan izin, sakit, dan cuti tahunan
CREATE TABLE `leave_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key pengajuan izin/sakit/cuti',
    `employee_id` BIGINT UNSIGNED NOT NULL COMMENT 'Karyawan pemohon',
    `type` ENUM('annual_leave', 'sick', 'permit') NOT NULL COMMENT 'Jenis pengajuan: annual_leave (potong kuota), sick, permit',
    `start_date` DATE NOT NULL COMMENT 'Tanggal mulai pengajuan',
    `end_date` DATE NOT NULL COMMENT 'Tanggal selesai pengajuan',
    `effective_days` SMALLINT UNSIGNED NOT NULL COMMENT 'Jumlah hari kerja efektif (di luar libur/akhir pekan shift)',
    `reason` TEXT NOT NULL COMMENT 'Alasan pengajuan oleh karyawan',
    `attachment_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Path private storage lampiran (mis. surat dokter)',
    `status` ENUM('pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Status alur persetujuan pengajuan',
    `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'User Admin/HRD yang menyetujui',
    `approved_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu persetujuan (Asia/Jakarta)',
    `approval_notes` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Catatan opsional saat persetujuan',
    `rejected_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'User Admin/HRD yang menolak',
    `rejected_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu penolakan (Asia/Jakarta)',
    `rejection_reason` TEXT NULL COMMENT 'Alasan wajib penolakan pengajuan',
    `cancelled_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'User (karyawan/admin) yang membatalkan atau me-revoke',
    `cancelled_at` DATETIME NULL DEFAULT NULL COMMENT 'Waktu pembatalan/revoke (Asia/Jakarta)',
    `cancellation_reason` TEXT NULL COMMENT 'Alasan pembatalan atau revoke oleh Admin/HRD',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan pengajuan',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    PRIMARY KEY (`id`),
    KEY `idx_leave_req_emp_status_dates` (`employee_id`, `status`, `start_date`, `end_date`),
    KEY `idx_leave_req_status_created` (`status`, `created_at`),
    KEY `idx_leave_req_type_status` (`type`, `status`),
    CONSTRAINT `chk_leave_req_dates` CHECK (`end_date` >= `start_date`),
    CONSTRAINT `chk_leave_req_effective_days` CHECK (`effective_days` >= 1),
    CONSTRAINT `fk_leave_req_employee`
        FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_leave_req_approved_by`
        FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_leave_req_rejected_by`
        FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_leave_req_cancelled_by`
        FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Pengajuan izin, sakit, dan cuti tahunan beserta status persetujuan dan pembatalan';

-- ----------------------------------------------------------------------------
-- 5. ABSENSI HARIAN & AUDIT TRAIL KOREKSI
-- ----------------------------------------------------------------------------

-- Tabel pencatatan absensi harian karyawan (Clock-In/Out + sinkronisasi cuti/izin/sakit)
CREATE TABLE `attendances` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key record absensi',
    `employee_id` BIGINT UNSIGNED NOT NULL COMMENT 'Karyawan pemilik absensi',
    `shift_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Snapshot template shift yang berlaku pada tanggal kerja',
    `leave_request_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Referensi pengajuan cuti/izin/sakit jika status berasal dari approval',
    `attendance_date` DATE NOT NULL COMMENT 'Tanggal kerja efektif absensi (Asia/Jakarta)',
    `clock_in_at` DATETIME NULL DEFAULT NULL COMMENT 'Timestamp server saat Clock-In (Asia/Jakarta)',
    `clock_out_at` DATETIME NULL DEFAULT NULL COMMENT 'Timestamp server saat Clock-Out (Asia/Jakarta)',
    `clock_in_photo_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Path private storage foto selfie Clock-In',
    `clock_out_photo_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Path private storage foto selfie Clock-Out',
    `clock_in_notes` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Catatan opsional saat Clock-In',
    `clock_out_notes` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Catatan opsional saat Clock-Out',
    `status` ENUM('present', 'late', 'leave', 'sick', 'permit', 'absent') NOT NULL COMMENT 'Status kehadiran harian',
    `late_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Jumlah menit keterlambatan dibanding jam masuk shift',
    `work_duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Total durasi kerja efektif dalam menit',
    `is_early_leave` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Penanda pulang lebih awal dari jam pulang shift',
    `early_leave_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Jumlah menit pulang cepat dibanding jam pulang shift',
    `is_holiday_work` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Penanda kehadiran pada hari libur nasional/akhir pekan',
    `is_corrected` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Penanda bahwa record pernah dikoreksi manual oleh Admin/HRD',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pembuatan record',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan terakhir',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_attendances_emp_date` (`employee_id`, `attendance_date`),
    KEY `idx_attendances_date_status` (`attendance_date`, `status`),
    KEY `idx_attendances_shift` (`shift_id`),
    KEY `idx_attendances_leave_req` (`leave_request_id`),
    KEY `idx_attendances_status` (`status`),
    CONSTRAINT `chk_attendances_clock_order` CHECK (`clock_out_at` IS NULL OR `clock_in_at` IS NULL OR `clock_out_at` >= `clock_in_at`),
    CONSTRAINT `fk_attendances_employee`
        FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_attendances_shift`
        FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_attendances_leave_request`
        FOREIGN KEY (`leave_request_id`) REFERENCES `leave_requests` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Transaksi absensi harian karyawan; unique (employee_id, attendance_date) mencegah duplikasi Clock-In';

-- Tabel log audit immutable untuk setiap koreksi absensi oleh Admin/HRD
CREATE TABLE `attendance_audits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Primary key log audit koreksi',
    `attendance_id` BIGINT UNSIGNED NOT NULL COMMENT 'Record absensi yang dikoreksi',
    `actor_id` BIGINT UNSIGNED NOT NULL COMMENT 'User Admin/HRD yang melakukan koreksi',
    `old_values` JSON NOT NULL COMMENT 'Snapshot nilai kolom absensi sebelum koreksi',
    `new_values` JSON NOT NULL COMMENT 'Snapshot nilai kolom absensi sesudah koreksi',
    `reason` TEXT NOT NULL COMMENT 'Alasan wajib koreksi absensi (min 10 karakter di validasi aplikasi)',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pencatatan log audit (immutable)',
    PRIMARY KEY (`id`),
    KEY `idx_att_audits_attendance_created` (`attendance_id`, `created_at`),
    KEY `idx_att_audits_actor` (`actor_id`),
    CONSTRAINT `fk_att_audits_attendance`
        FOREIGN KEY (`attendance_id`) REFERENCES `attendances` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_att_audits_actor`
        FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Audit trail immutable perubahan data absensi oleh Admin/HRD';

-- ----------------------------------------------------------------------------
-- 6. NOTIFIKASI IN-APP (Laravel Database Notifications)
-- ----------------------------------------------------------------------------

-- Tabel notifikasi in-app standar Laravel 11
CREATE TABLE `notifications` (
    `id` CHAR(36) NOT NULL COMMENT 'UUID primary key notifikasi',
    `type` VARCHAR(255) NOT NULL COMMENT 'Nama kelas notifikasi Laravel (mis. LeaveRequestApproved)',
    `notifiable_type` VARCHAR(255) NOT NULL COMMENT 'Polymorphic model penerima (App\\Models\\User)',
    `notifiable_id` BIGINT UNSIGNED NOT NULL COMMENT 'ID penerima notifikasi',
    `data` JSON NOT NULL COMMENT 'Payload JSON detail notifikasi in-app',
    `read_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Waktu notifikasi dibaca (NULL = unread)',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Waktu pengiriman notifikasi',
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Waktu pembaruan status baca',
    PRIMARY KEY (`id`),
    KEY `idx_notifications_notifiable` (`notifiable_type`, `notifiable_id`, `read_at`),
    KEY `idx_notifications_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Notifikasi in-app untuk persetujuan/penolakan/pembatalan cuti dan koreksi absensi';
