<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Passport & Mission — Blueprint v1.1 §8.3, §10.
 * - Satu paspor per registrasi (ADR-004).
 * - Stempel idempoten: unique(passport_id, mission_definition_id).
 * - Koreksi = revoke beralasan (revoked_at + reason), bukan hapus/set bebas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('registration_id')->unique()->constrained('registrations');
            $table->enum('selected_path', ['career', 'skill', 'business', 'access', 'social_project'])->nullable();
            $table->timestamp('path_updated_at')->nullable();
            $table->enum('status', ['active', 'closed'])->default('active');
            $table->timestamps();
        });

        Schema::create('path_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('passport_id')->constrained('passports');
            $table->string('previous_path', 20)->nullable();
            $table->string('new_path', 20);
            $table->timestamp('changed_at');
        });

        Schema::create('mission_definitions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained('products');
            $table->enum('code', ['explore', 'connect', 'start']);
            $table->string('stamp_label', 40); // Explorer | Connector | Starter
            $table->unsignedSmallInteger('rule_version')->default(1);

            $table->unique(['product_id', 'code', 'rule_version'], 'uq_mission');
        });

        Schema::create('passport_stamps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('passport_id')->constrained('passports');
            $table->foreignUlid('mission_definition_id')->constrained('mission_definitions');
            $table->timestamp('awarded_at');
            $table->string('source_type', 40); // path_selection | attendance | action_plan
            $table->char('source_id', 26);
            $table->foreignUlid('verified_by')->nullable()->constrained('users'); // wajib untuk connect
            $table->timestamp('revoked_at')->nullable();
            $table->string('reason', 240)->nullable();

            $table->unique(['passport_id', 'mission_definition_id'], 'uq_stamp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_stamps');
        Schema::dropIfExists('mission_definitions');
        Schema::dropIfExists('path_history');
        Schema::dropIfExists('passports');
    }
};
