<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedSmallInteger('year')->index('idx_leave_quotas_year');
            $table->unsignedSmallInteger('total_days')->default(12);
            $table->unsignedSmallInteger('used_days')->default(0);
            $table->unsignedSmallInteger('remaining_days')->storedAs('total_days - used_days');
            $table->timestamps();

            $table->unique(['employee_id', 'year'], 'uq_leave_quotas_emp_year');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE leave_quotas ADD CONSTRAINT chk_leave_quotas_year CHECK (year BETWEEN 2000 AND 2100)');
            DB::statement('ALTER TABLE leave_quotas ADD CONSTRAINT chk_leave_quotas_balance CHECK (used_days <= total_days)');
        }

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete()->cascadeOnUpdate();
            $table->enum('type', ['annual_leave', 'sick', 'permit']);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('effective_days');
            $table->text('reason');
            $table->string('attachment_path', 255)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('approved_at')->nullable();
            $table->string('approval_notes', 255)->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status', 'start_date', 'end_date'], 'idx_leave_req_emp_status_dates');
            $table->index(['status', 'created_at'], 'idx_leave_req_status_created');
            $table->index(['type', 'status'], 'idx_leave_req_type_status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT chk_leave_req_dates CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT chk_leave_req_effective_days CHECK (effective_days >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_quotas');
    }
};
