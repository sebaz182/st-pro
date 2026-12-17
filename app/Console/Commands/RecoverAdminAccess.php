<?php

namespace App\Console\Commands;

use App\Actions\Security\RecoverAdminAccess as RecoverAdminAccessAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Access recovery (docs/modulos/seguridad.md section 10): turns the user with
 * this email into a pending administrator and sends a new invitation.
 */
class RecoverAdminAccess extends Command
{
    protected $signature = 'admin:recover
        {email : Correo del usuario que recupera el acceso}
        {--force : No pedir confirmación}';

    protected $description = 'Recupera el acceso de administrador: reactiva al usuario, le da el rol admin y le envía una invitación nueva';

    public function handle(RecoverAdminAccessAction $recover): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = $email === '' ? null : User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error(__('users.recover_command.not_found', ['email' => $email]));

            return self::FAILURE;
        }

        $this->warn(__('users.recover_command.warning', ['name' => $user->name, 'email' => $user->email]));

        if (! $this->option('force') && ! $this->confirm(__('users.recover_command.confirm'), false)) {
            $this->info(__('users.recover_command.cancelled'));

            return self::FAILURE;
        }

        $result = $recover->handle($user);

        if ($result['reactivated']) {
            $this->line(__('users.recover_command.reactivated'));
        }

        if ($result['admin_role_assigned']) {
            $this->line(__('users.recover_command.role_assigned'));
        }

        $this->info(__('users.recover_command.done', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
