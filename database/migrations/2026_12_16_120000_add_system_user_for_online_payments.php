<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const EMAIL = 'online-payments@system.invalid';

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_system')->default(false);
        });

        // Inserted with the query builder: the account is inactive, belongs to no
        // company and has a random password that is never shown to anyone.
        DB::table('users')->insert([
            'tenant_id'     => null,
            'name'          => 'System: Online Payment',
            'email'         => self::EMAIL,
            'password'      => Hash::make(Str::random(64)),
            'role'          => 'staff',
            'is_active'     => false,
            'is_superadmin' => false,
            'is_system'     => true,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    public function down(): void
    {
        // Fails on purpose if the account already has payments recorded against it.
        DB::table('users')->where('email', self::EMAIL)->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_system');
        });
    }
};
