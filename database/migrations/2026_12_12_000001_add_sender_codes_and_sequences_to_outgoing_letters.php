<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->string('kode_pengirim_surat', 10)->nullable()->after('nomor_surat');
        });

        Schema::create('nomor_surat_pengirim_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('kode_pengirim', 10);
            $table->unsignedSmallInteger('tahun');
            $table->unsignedBigInteger('next_number');
            $table->timestamps();

            $table->unique(['kode_pengirim', 'tahun'], 'sender_letter_sequence_year_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomor_surat_pengirim_sequences');

        Schema::table('surat', function (Blueprint $table) {
            $table->dropColumn('kode_pengirim_surat');
        });
    }
};
