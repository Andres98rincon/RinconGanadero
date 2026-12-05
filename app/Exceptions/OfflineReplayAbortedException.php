<?php

namespace App\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deshace la transacción de una operación sin conexión cuando el controlador falla,
 * para que el reintento del dispositivo empiece de cero.
 */
class OfflineReplayAbortedException extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('offline-replay-aborted');
    }
}
