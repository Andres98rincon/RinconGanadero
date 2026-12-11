<?php

namespace App\Services;

use App\Models\Animal;
use Illuminate\Support\Collection;

/**
 * Arma el árbol genealógico de un animal para dibujarlo con OrgChart: el animal abajo,
 * su padre y su madre juntos encima y los abuelos más arriba, cada uno con su foto.
 */
class AnimalGenealogy
{
    /** Generaciones hacia arriba que se muestran: padres y abuelos. */
    public const ANCESTOR_GENERATIONS = 2;

    public const OFFSPRING_LIMIT = 24;

    /**
     * Árbol de antepasados en el formato de OrgChart (los "children" de cada nodo son sus padres).
     *
     * @return array{id: string, name: string, title: ?string, role: string, sex: string, details: string, photo: ?string, url: ?string, className: string, children?: list<array<string, mixed>>}
     */
    public function pedigree(Animal $animal): array
    {
        $animal->loadMissing([
            'media', 'breed',
            'sire.media', 'sire.breed', 'dam.media', 'dam.breed',
            'sire.sire.media', 'sire.sire.breed', 'sire.dam.media', 'sire.dam.breed',
            'dam.sire.media', 'dam.sire.breed', 'dam.dam.media', 'dam.dam.breed',
        ]);

        return $this->node($animal, 'Este animal', 0, 'root', 'is-root');
    }

    /**
     * Crías registradas del animal, las más recientes primero.
     *
     * @return Collection<int, array{id: int, name: string, title: string, photo: ?string, url: string, sex: string}>
     */
    public function offspring(Animal $animal): Collection
    {
        $column = $animal->sex === 'male' ? 'sire_id' : 'dam_id';

        return Animal::query()
            ->where($column, $animal->getKey())
            ->with('media')
            ->latest('birth_date')
            ->latest('id')
            ->limit(self::OFFSPRING_LIMIT)
            ->get()
            ->map(fn (Animal $calf): array => [
                'id' => $calf->getKey(),
                'name' => $calf->ear_tag,
                'title' => $calf->name ?: ($calf->birth_date ? 'Nació el '.$calf->birth_date->format('d/m/Y') : 'Sin nombre'),
                'photo' => $this->photoUrl($calf),
                'url' => route('animals.show', $calf),
                'sex' => $calf->sex,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function node(Animal $animal, string $role, int $generation, string $key, string $className = ''): array
    {
        $node = [
            'id' => $key,
            'name' => $animal->ear_tag,
            'title' => $animal->name ?: null,
            'role' => $role,
            'sex' => $animal->sex ?: 'unknown',
            'details' => collect([$animal->breed?->name, $animal->formatted_age])->filter()->implode(' · '),
            'photo' => $this->photoUrl($animal),
            'url' => route('animals.show', $animal),
            'className' => trim($className.' is-'.($animal->sex ?: 'unknown')),
        ];

        if ($generation >= self::ANCESTOR_GENERATIONS) {
            return $node;
        }

        $parents = [
            $this->parentNode($animal->sire, $generation, $key.'-sire', 'male'),
            $this->parentNode($animal->dam, $generation, $key.'-dam', 'female'),
        ];

        // En los abuelos solo se dibuja la rama si hay al menos uno de los dos registrado.
        if ($generation === 0 || $animal->sire || $animal->dam) {
            $node['children'] = $parents;
        }

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function parentNode(?Animal $parent, int $generation, string $key, string $sex): array
    {
        $role = match (true) {
            $generation === 0 => $sex === 'male' ? 'Padre' : 'Madre',
            default => $sex === 'male' ? 'Abuelo' : 'Abuela',
        };

        if ($parent) {
            return $this->node($parent, $role, $generation + 1, $key);
        }

        return [
            'id' => $key,
            'name' => 'Sin registrar',
            'title' => $role.($sex === 'male' ? ' desconocido' : ' desconocida'),
            'role' => $role,
            'sex' => $sex,
            'details' => 'Puedes registrarlo al editar la ficha',
            'photo' => null,
            'url' => null,
            'className' => 'is-missing is-'.$sex,
        ];
    }

    private function photoUrl(Animal $animal): ?string
    {
        return $animal->getFirstMedia('photo')?->getAvailableUrl(['thumb', 'optimized']);
    }
}
