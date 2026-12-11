<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->string('nomor_agenda', 20)->nullable();
            $table->unsignedSmallInteger('tahun_agenda')->nullable();
            $table->text('tautan_dokumen')->nullable();
            $table->unique(
                ['kode_sumber', 'tahun_agenda', 'nomor_agenda'],
                'surat_agenda_unique'
            );
        });

        Schema::create('nomor_agenda_sequences', function (Blueprint $table) {
            $table->id();
            $table->char('kode_sumber', 1);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('next_number');
            $table->timestamps();

            $table->foreign('kode_sumber')
                ->references('kode_sumber')
                ->on('kategori_sumber')
                ->restrictOnDelete();
            $table->unique(['kode_sumber', 'tahun'], 'agenda_sequence_source_year_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomor_agenda_sequences');

        Schema::table('surat', function (Blueprint $table) {
            $table->dropUnique('surat_agenda_unique');
            $table->dropColumn(['nomor_agenda', 'tahun_agenda', 'tautan_dokumen']);
        });
    }
};
