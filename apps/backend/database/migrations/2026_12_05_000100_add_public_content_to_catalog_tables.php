<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E02 Public portal — kolom konten publik yang ditampilkan P1 (hero, event facts,
 * kartu lab, timeline). Konten dikelola sebagai data, bukan hardcode, agar teks
 * draft bisa diganti setelah approval brand/program tanpa deploy ulang (§3 UI-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('tagline', 160)->nullable()->after('title');
            $table->string('summary', 500)->nullable()->after('tagline');
            $table->enum('delivery_mode', ['online', 'offline', 'hybrid'])->default('online')->after('timezone');
            $table->string('participant_target_note', 120)->nullable()->after('delivery_mode');
            $table->enum('schedule_status', ['tentative', 'confirmed'])->default('tentative')->after('participant_target_note');
            // Label demo tetap tampil sampai program resmi dikonfirmasi (§13, §21).
            $table->boolean('is_demo')->default(true)->after('schedule_status');
        });

        Schema::table('labs', function (Blueprint $table) {
            $table->string('room_label', 20)->nullable()->after('title');
            $table->string('description', 500)->nullable()->after('room_label');
            $table->smallInteger('sort_order')->default(0)->after('status');
        });

        Schema::table('agenda_items', function (Blueprint $table) {
            $table->string('description', 240)->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('agenda_items', fn (Blueprint $table) => $table->dropColumn('description'));
        Schema::table('labs', fn (Blueprint $table) => $table->dropColumn(['room_label', 'description', 'sort_order']));
        Schema::table('programs', fn (Blueprint $table) => $table->dropColumn([
            'tagline', 'summary', 'delivery_mode', 'participant_target_note', 'schedule_status', 'is_demo',
        ]));
    }
};
