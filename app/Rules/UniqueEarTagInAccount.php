<?php

namespace App\Rules;

use App\Models\Animal;
use App\Models\Farm;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * El número de arete no se repite dentro de una misma cuenta, pero dos clientes distintos sí pueden usar el mismo
 * número: cada ganadero numera su hato a su manera y no debe enterarse de los números de otra cuenta.
 */
class UniqueEarTagInAccount implements ValidationRule
{
    /**
     * @param  int|null  $tenantId  cuenta donde se busca; null = sin cuenta (dueño de la plataforma), se revisa en todas
     * @param  bool  $includeArchived  si los animales archivados también ocupan el número
     */
    public function __construct(
        private readonly ?int $tenantId,
        private readonly ?int $ignoreAnimalId = null,
        private readonly bool $includeArchived = true,
        private readonly string $message = 'Ya hay un animal con este número de arete.',
    ) {}

    /**
     * Cuenta del usuario o, si es el dueño de la plataforma, la cuenta de la finca elegida.
     */
    public static function tenantFor(?int $userTenantId, mixed $farmId): ?int
    {
        if ($userTenantId !== null || blank($farmId)) {
            return $userTenantId;
        }

        return Farm::query()->withoutGlobalScopes()->whereKey($farmId)->value('tenant_id');
    }

    public static function isTaken(string $earTag, ?int $tenantId, ?int $ignoreAnimalId = null, bool $includeArchived = true): bool
    {
        return Animal::query()
            ->withoutGlobalScopes()
            ->where('ear_tag', $earTag)
            ->when(! $includeArchived, fn ($query) => $query->whereNull('deleted_at'))
            ->when($ignoreAnimalId, fn ($query, int $id) => $query->whereKeyNot($id))
            ->when($tenantId !== null, fn ($query) => $query->whereIn(
                'farm_id',
                Farm::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->select('id'),
            ))
            ->exists();
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        if (self::isTaken(trim($value), $this->tenantId, $this->ignoreAnimalId, $this->includeArchived)) {
            $fail($this->message);
        }
    }
}
