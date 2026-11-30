<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->nullOnDelete()->cascadeOnUpdate();
            $table->date('attendance_date');
            $table->dateTime('clock_in_at')->nullable();
            $table->dateTime('clock_out_at')->nullable();
            $table->string('clock_in_photo_path', 255)->nullable();
            $table->string('clock_out_photo_path', 255)->nullable();
            $table->string('clock_in_notes', 255)->nullable();
            $table->string('clock_out_notes', 255)->nullable();
            $table->enum('status', ['present', 'late', 'leave', 'sick', 'permit', 'absent'])->index('idx_attendances_status');
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('work_duration_minutes')->default(0);
            $table->boolean('is_early_leave')->default(false);
            $table->unsignedSmallInteger('early_leave_minutes')->default(0);
            $table->boolean('is_holiday_work')->default(false);
            $table->boolean('is_corrected')->default(false);
            $table->timestamps();

            $table->unique(['employee_id', 'attendance_date'], 'uq_attendances_emp_date');
            $table->index(['attendance_date', 'status'], 'idx_attendances_date_status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE attendances ADD CONSTRAINT chk_attendances_clock_order CHECK (clock_out_at IS NULL OR clock_in_at IS NULL OR clock_out_at >= clock_in_at)');
        }

        Schema::create('attendance_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->json('old_values');
            $table->json('new_values');
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['attendance_id', 'created_at'], 'idx_att_audits_attendance_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_audits');
        Schema::dropIfExists('attendances');
    }
};
