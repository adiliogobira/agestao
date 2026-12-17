<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Exception;

/** Dados insuficientes para emitir: a mensagem resume, e $errors detalha campo a campo. */
final class NfeValidationException extends \DomainException
{
    /** @param array<string, string> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
