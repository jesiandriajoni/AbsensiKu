# Entity Relationship Diagram (ERD) & Strategi Desain Database
## Sistem Absensi Karyawan

**Versi Dokumen:** 1.0  
**Tanggal:** 30 November 2026  
**Target DBMS:** MySQL 8.0 (`InnoDB`, `utf8mb4_unicode_ci`)  
**Skrip DDL:** [schema.sql](file:///c:/laragon/www/absensi_test/docs/devsecops/schema.sql)  
**Referensi FSD:** [FSD.md](file:///c:/laragon/www/absensi_test/docs/devsecops/FSD.md)

---

## 1. Entity Relationship Diagram (Mermaid)

```mermaid
erDiagram
    users ||--o| employees : "memiliki profil (1:1)"
    users ||--o{ sessions : "memiliki sesi"
    users ||--o{ shift_assignments : "menetapkan (assigned_by)"
    users ||--o{ holidays : "membuat (created_by)"
    users ||--o{ leave_requests : "memutuskan (approved/rejected/cancelled_by)"
    users ||--o{ attendance_audits : "mengoreksi (actor_id)"
    users ||--o{ notifications : "menerima (polymorphic)"

    departments ||--o{ employees : "menaungi"
    positions ||--o{ employees : "menempati"

    employees ||--o{ shift_assignments : "memiliki jadwal"
    shifts ||--o{ shift_assignments : "digunakan pada"

    employees ||--o{ leave_quotas : "memiliki kuota tahunan"
    employees ||--o{ leave_requests : "mengajukan"

    employees ||--o{ attendances : "mencatat"
    shifts ||--o{ attendances : "snapshot shift"
    leave_requests ||--o{ attendances : "sinkronisasi cuti/izin/sakit"
    attendances ||--o{ attendance_audits : "memiliki riwayat koreksi"

    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar username UK
        varchar password
        enum role "admin_hrd | employee"
        tinyint is_active
        timestamp last_login_at
        timestamp deleted_at
    }

    departments {
        bigint id PK
        varchar code UK
        varchar name UK
        tinyint is_active
        timestamp deleted_at
    }

    positions {
        bigint id PK
        varchar code UK
        varchar name UK
        tinyint is_active
        timestamp deleted_at
    }

    employees {
        bigint id PK
        bigint user_id FK,UK
        bigint department_id FK
        bigint position_id FK
        varchar employee_code UK "NIP"
        varchar full_name
        varchar email UK
        date join_date
        enum status "active | inactive"
        timestamp deleted_at
    }

    shifts {
        bigint id PK
        varchar code UK
        varchar name UK
        time clock_in_time
        time clock_out_time
        smallint late_tolerance_minutes
        tinyint is_overnight
        json work_days
        tinyint allow_holiday_work
        tinyint is_active
    }

    shift_assignments {
        bigint id PK
        bigint employee_id FK
        bigint shift_id FK
        date effective_from
        date effective_to
        bigint assigned_by FK
    }

    holidays {
        bigint id PK
        date date UK
        varchar name
        tinyint is_national_holiday
        bigint created_by FK
    }

    leave_quotas {
        bigint id PK
        bigint employee_id FK
        smallint year
        smallint total_days
        smallint used_days
        smallint remaining_days "GENERATED STORED"
    }

    leave_requests {
        bigint id PK
        bigint employee_id FK
        enum type "annual_leave | sick | permit"
        date start_date
        date end_date
        smallint effective_days
        enum status "pending | approved | rejected | cancelled"
        bigint approved_by FK
        bigint rejected_by FK
        bigint cancelled_by FK
    }

    attendances {
        bigint id PK
        bigint employee_id FK
        bigint shift_id FK
        bigint leave_request_id FK
        date attendance_date
        datetime clock_in_at
        datetime clock_out_at
        varchar clock_in_photo_path
        varchar clock_out_photo_path
        enum status "present | late | leave | sick | permit | absent"
        smallint late_minutes
        smallint work_duration_minutes
        tinyint is_early_leave
        tinyint is_holiday_work
        tinyint is_corrected
    }

    attendance_audits {
        bigint id PK
        bigint attendance_id FK
        bigint actor_id FK
        json old_values
        json new_values
        text reason
        timestamp created_at
    }

    notifications {
        char id PK "UUID"
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        json data
        timestamp read_at
    }
```

---

## 2. Penjelasan Relasi & Kardinalitas

| Relasi | Kardinalitas | Aturan Referensial (`ON DELETE` / `ON UPDATE`) | Alasan Bisnis |
| :--- | :---: | :--- | :--- |
| `users` ↔ `employees` | `1 : 0..1` | `RESTRICT` / `CASCADE` | Setiap karyawan memiliki tepat 1 akun login (`user_id` `UNIQUE`). `RESTRICT` menjaga integritas histori absensi jika ada percobaan hapus akun. |
| `departments` → `employees` | `1 : N` | `RESTRICT` / `CASCADE` | Sesuai FSD §3.2, departemen yang masih direferensikan karyawan tidak boleh dihapus (`409 Conflict`). |
| `positions` → `employees` | `1 : N` | `RESTRICT` / `CASCADE` | Jabatan yang masih dipakai karyawan tidak boleh dihapus (`409 Conflict`). |
| `employees` → `shift_assignments` | `1 : N` | `RESTRICT` / `CASCADE` | Karyawan dapat memiliki riwayat penetapan shift dari waktu ke waktu (`effective_from` s.d. `effective_to`). |
| `shifts` → `shift_assignments` | `1 : N` | `RESTRICT` / `CASCADE` | Template shift tidak dapat dihapus jika masih dipakai jadwal aktif/historis (`409 Conflict`). |
| `employees` → `leave_quotas` | `1 : N` | `RESTRICT` / `CASCADE` | Setiap karyawan memiliki 1 baris kuota per tahun kalender (`UNIQUE (employee_id, year)`). |
| `employees` → `leave_requests` | `1 : N` | `RESTRICT` / `CASCADE` | Menyimpan seluruh riwayat pengajuan Izin, Sakit, dan Cuti Tahunan karyawan. |
| `employees` → `attendances` | `1 : N` | `RESTRICT` / `CASCADE` | Satu karyawan maksimal memiliki 1 baris absensi per tanggal kerja (`UNIQUE (employee_id, attendance_date)`). |
| `shifts` → `attendances` | `1 : N` | `SET NULL` / `CASCADE` | Menyimpan snapshot shift saat absensi dibuat agar perhitungan histori tidak berubah meski jadwal masa depan berganti. |
| `leave_requests` → `attendances` | `0..1 : N` | `SET NULL` / `CASCADE` | Menghubungkan record absensi berstatus `leave`/`sick`/`permit` yang di-generate otomatis saat approval, sehingga mudah dibersihkan saat pembatalan/*revoke*. |
| `attendances` → `attendance_audits` | `1 : N` | `CASCADE` / `CASCADE` | Menyimpan log *immutable* (`old_values`, `new_values`, `reason`, `actor_id`) setiap kali Admin/HRD mengoreksi absensi. |

---

## 3. Strategi Normalisasi, Integritas & Concurrency

1. **Normalisasi 3NF & Denormalisasi Terkendali:**
   - Master organisasi (`departments`, `positions`), profil (`employees`), dan autentikasi (`users`) dipisah ke dalam entitas masing-masing tanpa ketergantungan transitif.
   - `attendances.shift_id` dan `attendances.late_minutes` / `work_duration_minutes` disimpan sebagai snapshot hasil kalkulasi server saat Clock-In/Out atau koreksi agar laporan historis tetap konsisten dan cepat diagregasi tanpa menghitung ulang seluruh jadwal masa lalu.
   - `leave_quotas.remaining_days` menggunakan MySQL 8.0 `GENERATED ALWAYS AS (total_days - used_days) STORED` sehingga selalu sinkron dengan `used_days` secara matematis.

2. **Pencegahan Race Condition pada Level Database:**
   - **Double Clock-In:** `UNIQUE KEY uq_attendances_emp_date (employee_id, attendance_date)` menjamin dua request paralel pada detik yang sama tidak pernah menghasilkan 2 baris absensi untuk hari yang sama.
   - **Saldo Cuti Negatif:** `CHECK (used_days <= total_days)` pada `leave_quotas` menjadi pengaman terakhir di level DBMS selain *pessimistic locking* (`SELECT ... FOR UPDATE`) di `LeaveService`.
   - **Validitas Rentang Tanggal & Jam:** `CHECK` constraints pada `shift_assignments` (`effective_to >= effective_from`), `leave_requests` (`end_date >= start_date`, `effective_days >= 1`), dan `attendances` (`clock_out_at >= clock_in_at`).

3. **Keamanan & Privasi Data:**
   - `attendances.clock_in_photo_path`, `attendances.clock_out_photo_path`, dan `leave_requests.attachment_path` hanya menyimpan *relative path* pada *private disk* (`storage/app/private/...`), bukan URL publik.

---

## 4. Strategi Indexing untuk Performa Tinggi

| Tabel | Index | Tipe | Tujuan Query |
| :--- | :--- | :---: | :--- |
| `users` | `uq_users_email`, `uq_users_username`, `idx_users_role_active` | UNIQUE / BTREE | Login cepat via email/username & pencarian daftar `admin_hrd` aktif untuk pengiriman notifikasi. |
| `employees` | `uq_employees_code`, `idx_employees_dept_status` | UNIQUE / BTREE | Pencarian NIP saat login, filter daftar karyawan per departemen & status aktif, serta agregasi `total_active_employees`. |
| `shift_assignments` | `idx_shift_assign_emp_range (employee_id, effective_from, effective_to)` | Composite BTREE | Pencarian jadwal shift aktif karyawan pada tanggal tertentu (`WHERE employee_id = ? AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)`). |
| `attendances` | `uq_attendances_emp_date`, `idx_attendances_date_status (attendance_date, status)`, `idx_attendances_leave_req` | UNIQUE / BTREE | Cek duplikasi Clock-In, dashboard monitoring harian Admin/HRD (`present`, `late`, `on_leave`), laporan periode bulanan (500 karyawan × 31 hari ≤ 10 detik), serta pembersihan absensi saat *revoke* cuti. |
| `attendance_audits` | `idx_att_audits_attendance_created (attendance_id, created_at)` | Composite BTREE | Menampilkan kronologi riwayat koreksi pada modal detail absensi. |
| `leave_requests` | `idx_leave_req_emp_status_dates`, `idx_leave_req_status_created` | Composite BTREE | Deteksi tumpang tindih tanggal pengajuan (`pending`/`approved`) & antrean persetujuan Admin/HRD. |
| `notifications` | `idx_notifications_notifiable (notifiable_type, notifiable_id, read_at)` | Composite BTREE | Mengambil notifikasi terbaru dan menghitung `unread_count` (`WHERE read_at IS NULL`) setiap polling UI. |
