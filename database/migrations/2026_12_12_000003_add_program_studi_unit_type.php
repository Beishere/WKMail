<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit', function (Blueprint $table) {
            $table->enum('jenis_unit', [
                'rektorat', 'wakil_rektor', 'unit_teknis', 'fakultas', 'program_studi',
                'hmj', 'alumni', 'yayasan', 'eksternal',
            ])->change();
        });
    }

    public function down(): void
    {
        Schema::table('unit', function (Blueprint $table) {
            $table->enum('jenis_unit', [
                'rektorat', 'wakil_rektor', 'unit_teknis', 'fakultas', 'hmj',
                'alumni', 'yayasan', 'eksternal',
            ])->change();
        });
    }
};
