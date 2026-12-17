<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->unsignedSmallInteger('tahun_nomor_surat')->nullable();
            $table->dropUnique('surat_nomor_surat_unique');
        });

        DB::table('surat')
            ->select('id_surat', 'tanggal_surat')
            ->orderBy('id_surat')
            ->chunk(500, function ($surat) {
                foreach ($surat as $item) {
                    DB::table('surat')
                        ->where('id_surat', $item->id_surat)
                        ->update(['tahun_nomor_surat' => Carbon::parse($item->tanggal_surat)->year]);
                }
            });

        Schema::table('surat', function (Blueprint $table) {
            $table->unique(['nomor_surat', 'tahun_nomor_surat'], 'surat_number_year_unique');
        });
    }

    public function down(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->dropUnique('surat_number_year_unique');
            $table->unique('nomor_surat', 'surat_nomor_surat_unique');
            $table->dropColumn('tahun_nomor_surat');
        });
    }
};
