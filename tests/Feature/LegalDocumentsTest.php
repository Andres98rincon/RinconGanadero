<?php

namespace Tests\Feature;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logOutTestUser();
    }

    public function test_legal_documents_are_public_and_show_only_the_configured_responsible_details(): void
    {
        config([
            'legal.company' => 'Ganadería Ejemplo S.A.S.',
            'legal.tax_id' => 'NIT 900.123.456-7',
            'legal.email' => 'privacidad@ejemplo.test',
            'legal.phone' => null,
        ]);

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Términos y condiciones de uso')
            ->assertSee('Ganadería Ejemplo S.A.S.')
            ->assertSee('NIT 900.123.456-7')
            ->assertDontSee('<dt>Teléfono</dt>', false);

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Ley 1581 de 2012')
            ->assertSee('mailto:privacidad@ejemplo.test', false)
            ->assertSee('Versión '.config('legal.version'));
    }

    public function test_signup_links_the_legal_documents_and_requires_accepting_them(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->get(route('signup'))
            ->assertOk()
            ->assertSee(route('legal.terms'), false)
            ->assertSee(route('legal.privacy'), false);

        $this->post(route('signup.store'), [
            'account_name' => 'Ganadería La Esperanza',
            'farm_name' => 'La Esperanza',
            'name' => 'Laura Gómez',
            'email' => 'laura@example.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
        ])->assertSessionHasErrors(['terms' => 'Debes aceptar los términos de uso y la política de privacidad para crear la cuenta.']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'laura@example.test']);
    }
}
