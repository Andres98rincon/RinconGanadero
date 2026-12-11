<?php

namespace App\Services\Billing;

use App\AccessControl;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Crea una cuenta de cliente completa: la cuenta (tenant), su usuario administrador y su primera finca.
 * La usan el registro público y el panel de plataforma para que ambos caminos dejen la cuenta igual.
 */
class TenantProvisioner
{
    /**
     * @param  array{name: string, email: string, phone?: ?string, account_name: string, farm_name: string, municipality?: ?string, password: ?string}  $data
     * @return array{tenant: Tenant, user: User, farm: Farm}
     */
    public function provision(array $data, Plan $plan, ?int $trialDays = null): array
    {
        return DB::transaction(function () use ($data, $plan, $trialDays): array {
            $trialDays ??= $plan->is_free ? 0 : (int) $plan->trial_days;
            $onTrial = $trialDays > 0;
            $email = mb_strtolower($data['email']);

            $tenant = Tenant::query()->create([
                'name' => $data['account_name'],
                'contact_email' => $email,
                'contact_phone' => $data['phone'] ?? null,
                'plan_id' => $plan->getKey(),
                'status' => $onTrial ? 'trial' : 'active',
                'trial_ends_at' => $onTrial ? now()->addDays($trialDays) : null,
                'current_period_ends_at' => $plan->is_free || $onTrial ? null : now(),
            ]);

            $user = new User([
                'name' => $data['name'],
                'email' => $email,
                'password' => $data['password'],
            ]);
            $user->tenant_id = $tenant->getKey();
            $user->save();
            $user->assignRole(Role::findOrCreate(AccessControl::ADMIN_ROLE, 'web'));

            $farm = new Farm([
                'code' => 'C'.$tenant->getKey().'-01',
                'name' => $data['farm_name'],
                'municipality' => $data['municipality'] ?? null,
                'manager_name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'email' => $email,
                'status' => 'active',
            ]);
            $farm->tenant_id = $tenant->getKey();
            $farm->save();
            $farm->users()->attach($user);

            return ['tenant' => $tenant, 'user' => $user, 'farm' => $farm];
        });
    }
}
