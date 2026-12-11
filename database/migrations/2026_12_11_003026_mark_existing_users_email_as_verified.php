<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Desde ahora las cuentas nuevas deben confirmar su correo. Los usuarios que ya existían se dan por
 * verificados para que nadie pierda el acceso con la actualización. Solo completa la fecha: no borra nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        //
    }
};
