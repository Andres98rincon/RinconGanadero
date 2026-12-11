<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Farm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimalGenealogyTest extends TestCase
{
    use RefreshDatabase;

    public function test_animal_page_shows_parents_grandparents_and_offspring_in_the_tree(): void
    {
        $farm = Farm::factory()->create();
        $grandmother = Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'female', 'ear_tag' => 'ABU-01', 'name' => 'Lucera']);
        $mother = Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'female', 'ear_tag' => 'MAD-01', 'dam_id' => $grandmother->id]);
        $father = Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'male', 'ear_tag' => 'PAD-01']);
        $cow = Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'female', 'ear_tag' => 'VAC-01', 'dam_id' => $mother->id, 'sire_id' => $father->id]);
        Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'male', 'ear_tag' => 'CRI-01', 'dam_id' => $cow->id]);

        $response = $this->get(route('animals.show', $cow))->assertOk();

        $pedigree = $response->viewData('pedigree');
        [$sireNode, $damNode] = $pedigree['children'];

        $this->assertSame('VAC-01', $pedigree['name']);
        $this->assertSame(['Padre', 'PAD-01'], [$sireNode['role'], $sireNode['name']]);
        $this->assertSame(['Madre', 'MAD-01'], [$damNode['role'], $damNode['name']]);
        $this->assertSame(['Abuela', 'ABU-01', route('animals.show', $grandmother)], [$damNode['children'][1]['role'], $damNode['children'][1]['name'], $damNode['children'][1]['url']]);
        $this->assertStringContainsString('is-missing', $damNode['children'][0]['className']);
        $this->assertArrayNotHasKey('children', $sireNode, 'Sin padres registrados del padre no se dibuja la rama de abuelos paternos.');
        $this->assertSame(['CRI-01'], $response->viewData('offspring')->pluck('name')->all());
        $response->assertSee('Árbol genealógico')->assertSee('CRI-01');
    }

    public function test_tree_marks_unknown_parents_without_links(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'dam_id' => null, 'sire_id' => null]);

        $pedigree = $this->get(route('animals.show', $cow))->assertOk()->viewData('pedigree');

        $this->assertSame(['Padre desconocido', 'Madre desconocida'], array_column($pedigree['children'], 'title'));
        $this->assertSame([null, null], array_column($pedigree['children'], 'url'));
    }
}
