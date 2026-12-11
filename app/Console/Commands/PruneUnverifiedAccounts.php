<?php

namespace App\Console\Commands;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Retira las cuentas basura: registros públicos cuyo correo nunca se confirmó. Sin confirmar no pudieron entrar
 * a la plataforma, así que no tienen información propia. Solo toca cuentas con un único usuario, sin animales
 * ni pagos. La cuenta y su finca quedan en la papelera (borrado suave); el usuario se elimina para que el dueño
 * real del correo pueda registrarse.
 */
class PruneUnverifiedAccounts extends Command
{
    protected $signature = 'accounts:prune-unverified {--days=7 : Días de espera antes de retirar una cuenta sin confirmar}';

    protected $description = 'Retira los registros públicos que no confirmaron su correo después de unos días';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $pruned = 0;

        User::query()
            ->with('tenant')
            ->whereNull('email_verified_at')
            ->where('auth_method', 'password')
            ->whereNotNull('tenant_id')
            ->where('created_at', '<', now()->subDays($days))
            ->whereIn('id', Activity::query()
                ->where('log_name', 'authentication')
                ->where('event', 'signup')
                ->where('causer_type', (new User)->getMorphClass())
                ->select('causer_id'))
            ->orderBy('id')
            ->each(function (User $user) use (&$pruned): void {
                $tenant = $user->tenant;

                if (
                    ! $tenant
                    || $tenant->users()->count() !== 1
                    || $tenant->payments()->exists()
                    || Animal::query()->withoutGlobalScopes()->whereIn('farm_id', Farm::query()->withoutGlobalScopes()->where('tenant_id', $tenant->getKey())->select('id'))->exists()
                ) {
                    return;
                }

                DB::transaction(function () use ($user, $tenant): void {
                    activity('platform')
                        ->performedOn($tenant)
                        ->event('unverified_account_pruned')
                        ->withProperties(['email' => $user->email])
                        ->log("Retiró la cuenta {$tenant->name}: el correo nunca se confirmó");

                    $tenant->farms()->get()->each(fn (Farm $farm) => $farm->delete());
                    $user->delete();
                    $tenant->delete();
                });

                $pruned++;
            });

        $this->info("{$pruned} cuentas sin correo confirmado retiradas.");

        return self::SUCCESS;
    }
}
