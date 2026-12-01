<?php

namespace App\Services\Autofactura;

use RuntimeException;

/**
 * Motivo por el que no se puede autofacturar, con el mensaje que ve el contribuyente.
 */
class AutofacturaException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
