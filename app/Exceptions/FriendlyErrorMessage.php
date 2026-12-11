<?php

namespace App\Exceptions;

use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Título y mensaje en español, claros para el ganadero, de un error que no es de validación.
 *
 * Los mensajes que el código escribe a propósito (abort(422, 'Este pago ya fue revisado.')) se muestran tal cual;
 * los que trae el framework en inglés ("No query results for model…", "CSRF token mismatch.") se cambian por
 * el mensaje del código de estado, sin mostrar detalles internos.
 */
class FriendlyErrorMessage
{
    /** Inicio de los mensajes en inglés que Laravel y Symfony ponen por defecto. */
    private const FRAMEWORK_MESSAGES = [
        'No query results for model',
        'The route ',
        'This action is unauthorized',
        'CSRF token mismatch',
        'Too Many Attempts',
        'Unauthenticated',
        'Invalid signature',
        'Server Error',
        'Service Unavailable',
        'Not Found',
        'Forbidden',
        'The GET method',
        'The POST method',
        'The PUT method',
        'The PATCH method',
        'The DELETE method',
    ];

    public static function status(Throwable $exception): int
    {
        return $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
    }

    public static function title(int $status): string
    {
        return match ($status) {
            401, 419 => 'Tu sesión expiró',
            403 => 'No tienes acceso',
            404 => 'No encontramos lo que buscas',
            413 => 'El archivo es muy pesado',
            429 => 'Demasiados intentos',
            503 => 'Volvemos en unos minutos',
            default => 'No pudimos completar la operación',
        };
    }

    public static function message(Throwable $exception): string
    {
        if ($exception instanceof InvalidSignatureException) {
            return 'El enlace no es válido o ya venció. Pide uno nuevo.';
        }

        $status = self::status($exception);
        $ownMessage = trim($exception->getMessage());

        if ($exception instanceof HttpExceptionInterface && $ownMessage !== '' && ! self::isFrameworkMessage($ownMessage)) {
            return $ownMessage;
        }

        return self::forStatus($status);
    }

    public static function forStatus(int $status): string
    {
        return match ($status) {
            400 => 'La solicitud no es válida. Recarga la página e inténtalo de nuevo.',
            401 => 'Tu sesión terminó. Inicia sesión de nuevo.',
            403 => 'No tienes permiso para realizar esta acción. Si crees que es un error, pídele acceso al administrador de tu cuenta.',
            404 => 'No encontramos el registro o la página que buscas. Puede que lo hayan borrado o que el enlace esté mal.',
            405 => 'Esta acción no está disponible desde aquí. Recarga la página e inténtalo de nuevo.',
            408 => 'La solicitud tardó demasiado. Revisa tu conexión e inténtalo de nuevo.',
            413 => 'El archivo es demasiado pesado. Sube una foto o un documento más liviano.',
            419 => 'La página estuvo abierta mucho tiempo y la sesión expiró. Recarga la página e inténtalo de nuevo.',
            422 => 'Algunos datos no son válidos. Revisa el formulario.',
            429 => 'Hiciste demasiados intentos seguidos. Espera un momento e inténtalo de nuevo.',
            503 => 'Estamos haciendo mantenimiento. Vuelve a intentarlo en unos minutos.',
            default => $status >= 500
                ? 'Algo falló de nuestro lado. Inténtalo de nuevo en un momento; si sigue pasando, escríbenos a soporte.'
                : 'No pudimos completar la operación. Inténtalo nuevamente.',
        };
    }

    private static function isFrameworkMessage(string $message): bool
    {
        foreach (self::FRAMEWORK_MESSAGES as $frameworkMessage) {
            if (str_starts_with($message, $frameworkMessage)) {
                return true;
            }
        }

        return false;
    }
}
