<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uq_departments_code');
            $table->string('name', 100)->unique('uq_departments_name');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true)->index('idx_departments_active');
            $table->timestamps();
            $table->softDeletes()->index('idx_departments_deleted_at');
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique('uq_positions_code');
            $table->string('name', 100)->unique('uq_positions_name');
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true)->index('idx_positions_active');
            $table->timestamps();
            $table->softDeletes()->index('idx_positions_deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};
