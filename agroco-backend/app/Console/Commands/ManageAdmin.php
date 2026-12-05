<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Concede o retira el rol de administrador a un usuario ya registrado.
 *
 *   php artisan agroco:admin 12345678            # nombrar administrador
 *   php artisan agroco:admin 12345678 --revoke   # quitar el rol
 *   php artisan agroco:admin --list                # ver administradores
 */
class ManageAdmin extends Command
{
    protected $signature = 'agroco:admin
        {documento? : Número de documento del usuario registrado}
        {--revoke : Quita el rol de administrador}
        {--list : Lista los administradores actuales}';

    protected $description = 'Concede o retira el rol de administrador a un usuario existente';

    public function handle(): int
    {
        if ($this->option('list')) {
            $admins = User::where('is_admin', true)->orderBy('id')->get();
            if ($admins->isEmpty()) {
                $this->info('No hay administradores.');

                return self::SUCCESS;
            }
            $this->table(
                ['ID', 'Nombre', 'Documento'],
                $admins->map(fn (User $u) => [$u->id, $u->full_name, $u->documento_identidad])->all()
            );

            return self::SUCCESS;
        }

        $document = preg_replace('/\D+/', '', (string) $this->argument('documento'));
        if ($document === '') {
            $this->error('Indica el número de documento del usuario (o usa --list).');

            return self::INVALID;
        }

        $user = User::where('documento_identidad', $document)->first();
        if (! $user) {
            $this->error("No existe un usuario con documento {$document}. Debe registrarse primero en la app.");

            return self::FAILURE;
        }

        $makeAdmin = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $makeAdmin])->save();

        if (! $makeAdmin) {
            // Cierra sus sesiones para que el rol retirado aplique de inmediato
            $user->tokens()->delete();
        }

        $this->info(sprintf(
            '%s %s (documento %s).',
            $makeAdmin ? 'Ahora es administrador:' : 'Ya no es administrador:',
            $user->full_name,
            $document
        ));

        return self::SUCCESS;
    }
}
