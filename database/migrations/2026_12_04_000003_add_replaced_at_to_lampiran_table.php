<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lampiran', function (Blueprint $table) {
            $table->dateTime('diganti_pada')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (DB::table('lampiran')->whereNotNull('diganti_pada')->exists()) {
            throw new \RuntimeException('Tidak dapat membatalkan migrasi: riwayat penggantian lampiran masih digunakan.');
        }

        Schema::table('lampiran', function (Blueprint $table) {
            $table->dropColumn('diganti_pada');
        });
    }
};
