<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'administrator')->update(['role' => 'admin']);
        DB::table('users')->where('role', 'operator')->update(['role' => 'petugas']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'admin')->update(['role' => 'administrator']);
        DB::table('users')->where('role', 'petugas')->update(['role' => 'operator']);
    }
};
