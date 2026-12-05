<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan penghapusan data peserta (§9 Identity & Privacy "penghapusan", §14 Access & Privacy).
 * Diproses super admin sebagai anonimisasi beraudit (ADR-019). Tanpa teks bebas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users');
            $table->enum('status', ['pending', 'completed', 'rejected'])->default('pending');
            $table->timestamp('requested_at');
            $table->timestamp('processed_at')->nullable();
            $table->foreignUlid('processed_by')->nullable()->constrained('users');
            $table->string('reason_code', 40)->nullable();

            $table->index(['status', 'requested_at'], 'ix_deletion_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_requests');
    }
};
