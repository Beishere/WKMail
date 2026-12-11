<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('pengguna')
            ->whereIn('email', ['alumni@widyakarya.ac.id', 'alumni@wkmail.ac.id'])
            ->update([
                'status_aktif' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Keep disabled accounts inactive so rollback cannot restore removed demo access.
    }
};
