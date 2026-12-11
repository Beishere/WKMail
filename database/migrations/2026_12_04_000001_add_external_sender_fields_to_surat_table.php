<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->unsignedInteger('id_pengirim')->nullable()->change();
            $table->string('nama_pengirim_eksternal', 150)->nullable();
            $table->string('instansi_pengirim_eksternal', 150)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('surat')->whereNull('id_pengirim')->exists()) {
            throw new \RuntimeException('Tidak dapat membatalkan migrasi: masih ada surat eksternal tanpa akun pengirim.');
        }

        Schema::table('surat', function (Blueprint $table) {
            $table->dropColumn(['nama_pengirim_eksternal', 'instansi_pengirim_eksternal']);
            $table->unsignedInteger('id_pengirim')->nullable(false)->change();
        });
    }
};
