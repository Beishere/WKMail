<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit', function (Blueprint $table) {
            $table->string('kode_pengirim_surat', 10)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('unit', function (Blueprint $table) {
            $table->dropUnique(['kode_pengirim_surat']);
            $table->dropColumn('kode_pengirim_surat');
        });
    }
};
