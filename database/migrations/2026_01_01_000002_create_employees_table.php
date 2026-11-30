<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique('uq_employees_user_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('position_id')->constrained('positions')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('employee_code', 50)->unique('uq_employees_code');
            $table->string('full_name', 150)->index('idx_employees_full_name');
            $table->string('email', 191)->unique('uq_employees_email');
            $table->string('phone', 30)->nullable();
            $table->date('join_date');
            $table->enum('status', ['active', 'inactive'])->default('active')->index('idx_employees_status');
            $table->timestamps();
            $table->softDeletes()->index('idx_employees_deleted_at');

            $table->index(['department_id', 'status'], 'idx_employees_dept_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
