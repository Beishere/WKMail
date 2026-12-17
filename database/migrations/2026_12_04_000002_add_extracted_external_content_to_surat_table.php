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
            $table->longText('isi_surat_eksternal')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('surat')->whereNotNull('isi_surat_eksternal')->exists()) {
            throw new \RuntimeException('Tidak dapat membatalkan migrasi: masih ada teks surat eksternal hasil ekstraksi.');
        }

        Schema::table('surat', function (Blueprint $table) {
            $table->dropColumn('isi_surat_eksternal');
        });
    }
};
