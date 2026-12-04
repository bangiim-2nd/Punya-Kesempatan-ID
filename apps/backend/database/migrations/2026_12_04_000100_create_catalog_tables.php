<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Catalog — Blueprint v1.1 §10.
 * `products` hanya berisi seed `buka-jalan` (produk tunggal, tanpa registry/tenancy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->enum('status', ['active', 'inactive'])->default('active');
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained('products');
            $table->string('slug', 60);
            $table->string('title', 160);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 40)->default('Asia/Jakarta');
            $table->enum('status', ['draft', 'published', 'closed', 'archived'])->default('draft');
            $table->timestamp('registration_opens_at')->nullable();
            $table->timestamp('registration_closes_at')->nullable();
            // Link Zoom: hanya untuk registrasi confirmed setelah dirilis operator (§8.2).
            $table->text('joining_info')->nullable();
            $table->timestamp('joining_info_released_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'slug'], 'uq_program');
        });

        Schema::create('labs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('program_id')->constrained('programs');
            $table->enum('code', ['career', 'skill', 'creator']);
            $table->string('title', 160);
            $table->string('output', 240)->nullable();
            // Kapasitas per lab = TBD (§20); diisi operator, bukan konstanta kode.
            $table->unsignedInteger('capacity');
            $table->enum('status', ['draft', 'open', 'full', 'closed'])->default('draft');

            $table->unique(['program_id', 'code'], 'uq_lab');
            // Target composite FK registrations(lab_id, program_id).
            $table->unique(['id', 'program_id'], 'uq_lab_program');
        });

        Schema::create('agenda_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('program_id')->constrained('programs');
            $table->string('title', 160);
            $table->timestamp('starts_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->enum('confirmation_status', ['tentative', 'confirmed'])->default('tentative');
            $table->smallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_items');
        Schema::dropIfExists('labs');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('products');
    }
};
