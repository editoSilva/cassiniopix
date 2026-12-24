<?php

namespace App\Services\Gateways;

use RuntimeException;

/**
 * Falha na DigitoPay. "rejected" indica que o pedido com certeza não foi aceito;
 * quando é false (timeout, erro 500), ele pode ter sido processado.
 */
class DigitoPayException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $rejected = true)
    {
        parent::__construct($message);
    }
}
