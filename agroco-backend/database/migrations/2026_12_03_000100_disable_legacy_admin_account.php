<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El login tenía un acceso de administrador fijo en el código (admin1 / 1234567890)
 * que creaba la cuenta "admin1". Esa cuenta sigue pudiendo entrar por el login normal,
 * así que se le quita el rol de administrador y se cierran sus sesiones.
 * No se borra el usuario para no perder datos asociados.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('users')
            ->where('username', 'admin1')
            ->where('documento_identidad', '1234567890')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::table('users')->whereIn('id', $ids)->update(['is_admin' => false]);
        DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', $ids)
            ->delete();
    }

    public function down(): void
    {
        // Intencionalmente vacío: no se restaura un acceso inseguro.
    }
};
