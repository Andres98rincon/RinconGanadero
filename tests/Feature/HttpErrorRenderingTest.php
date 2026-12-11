<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class HttpErrorRenderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_web_page_keeps_404_status_and_shows_error_alert(): void
    {
        $this->get('/missing-page')
            ->assertNotFound()
            ->assertSee('data-swal-error', false)
            ->assertSee('No encontramos lo que buscas')
            ->assertSee('No encontramos el registro o la página que buscas.');
    }

    public function test_json_errors_are_in_spanish_without_internal_details(): void
    {
        $this->getJson(route('animals.show', 999999))
            ->assertNotFound()
            ->assertJsonPath('message', 'No encontramos el registro o la página que buscas. Puede que lo hayan borrado o que el enlace esté mal.')
            ->assertDontSee('No query results', false);

        $this->logOutTestUser();
        $this->getJson(route('dashboard'))
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Tu sesión terminó. Inicia sesión de nuevo.');
    }

    public function test_an_explicit_spanish_abort_message_is_shown_instead_of_the_generic_one(): void
    {
        Route::middleware('web')->get('/_prueba-error', fn () => abort(422, 'Este pago ya fue revisado.'));

        $this->get('/_prueba-error')->assertUnprocessable()->assertSee('Este pago ya fue revisado.');
        $this->getJson('/_prueba-error')->assertUnprocessable()->assertJsonPath('message', 'Este pago ya fue revisado.');
    }

    public function test_validation_messages_are_in_spanish_with_readable_field_names(): void
    {
        $errors = Validator::make(
            ['ear_tag' => '', 'email' => 'correo-malo', 'birth_date' => 'ayer', 'password' => 'clave'],
            ['ear_tag' => 'required', 'email' => 'email', 'birth_date' => 'date', 'password' => Password::min(12)->mixedCase()->numbers()],
        )->errors();

        $this->assertSame('El campo número de arete es obligatorio.', $errors->first('ear_tag'));
        $this->assertSame('El campo correo electrónico debe ser un correo válido, por ejemplo nombre@correo.com.', $errors->first('email'));
        $this->assertSame('El campo fecha de nacimiento no es una fecha válida.', $errors->first('birth_date'));
        $this->assertSame([
            'La contraseña debe tener al menos 12 caracteres.',
            'El campo contraseña debe tener al menos una letra mayúscula y una minúscula.',
            'El campo contraseña debe tener al menos un número.',
        ], $errors->get('password'));
    }

    public function test_every_framework_validation_rule_has_a_spanish_message(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $spanish = require lang_path('es/validation.php');

        $missing = array_keys(array_diff_key(array_diff_key($english, ['custom' => true, 'attributes' => true]), $spanish));

        $this->assertSame([], $missing, 'Faltan reglas de validación en lang/es/validation.php.');
    }
}
