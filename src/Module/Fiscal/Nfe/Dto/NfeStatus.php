<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Nfe\Dto;

enum NfeStatus: string
{
    case EM_PROCESSAMENTO = 'EM_PROCESSAMENTO';
    case AUTORIZADA = 'AUTORIZADA';
    case REJEITADA = 'REJEITADA';
    case CANCELADA = 'CANCELADA';
    case ERRO = 'ERRO';
    /** Modo simulação: nada foi enviado à SEFAZ. */
    case SIMULADA = 'SIMULADA';

    /** Converte o status devolvido pelo provedor. Desconhecido vira ERRO, para não autorizar por engano. */
    public static function doProvedor(string $valor): self
    {
        return match (strtolower(trim($valor))) {
            'autorizado', 'autorizada' => self::AUTORIZADA,
            'rejeitado', 'rejeitada' => self::REJEITADA,
            'cancelado', 'cancelada' => self::CANCELADA,
            'processando', 'pendente', 'em_processamento' => self::EM_PROCESSAMENTO,
            default => self::ERRO,
        };
    }
}
