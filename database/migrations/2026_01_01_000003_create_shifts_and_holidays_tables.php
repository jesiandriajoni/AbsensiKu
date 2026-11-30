<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uq_shifts_code');
            $table->string('name', 100)->unique('uq_shifts_name');
            $table->time('clock_in_time');
            $table->time('clock_out_time');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(15);
            $table->boolean('is_overnight')->default(false);
            $table->json('work_days');
            $table->boolean('allow_holiday_work')->default(false);
            $table->boolean('is_active')->default(true)->index('idx_shifts_active');
            $table->timestamps();
            $table->softDeletes()->index('idx_shifts_deleted_at');
        });

        Schema::create('shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete()->cascadeOnUpdate();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from', 'effective_to'], 'idx_shift_assign_emp_range');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE shift_assignments ADD CONSTRAINT chk_shift_assign_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        }

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique('uq_holidays_date');
            $table->string('name', 150);
            $table->boolean('is_national_holiday')->default(true);
            $table->string('description', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->index(['date', 'is_national_holiday'], 'idx_holidays_date_national');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('shift_assignments');
        Schema::dropIfExists('shifts');
    }
};
