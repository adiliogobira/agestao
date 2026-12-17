<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Dto;

final readonly class NfeResult
{
    public function __construct(
        public NfeStatus $status,
        public ?string $chave = null,
        public ?string $protocolo = null,
        public ?string $xml = null,
        public ?string $mensagem = null,
    ) {}

    public static function erro(string $mensagem): self
    {
        return new self(NfeStatus::ERRO, null, null, null, $mensagem);
    }
}
