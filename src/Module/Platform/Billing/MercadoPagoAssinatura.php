<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing;

/**
 * Valida a assinatura (x-signature) das notificações do Mercado Pago.
 *
 * Manifesto: "id:{data.id};request-id:{x-request-id};ts:{ts};", assinado com HMAC-SHA256
 * usando o segredo do webhook. O cabeçalho traz "ts=...,v1=...".
 */
final class MercadoPagoAssinatura
{
    public static function validar(string $cabecalho, string $requestId, string $dataId, string $segredo): bool
    {
        if ($segredo === '' || $cabecalho === '' || $dataId === '') {
            return false;
        }

        $partes = [];
        foreach (explode(',', $cabecalho) as $trecho) {
            [$chave, $valor] = array_pad(explode('=', trim($trecho), 2), 2, '');
            $partes[$chave] = $valor;
        }
        $ts = $partes['ts'] ?? '';
        $v1 = $partes['v1'] ?? '';
        if ($ts === '' || $v1 === '') {
            return false;
        }

        $manifesto = sprintf('id:%s;request-id:%s;ts:%s;', strtolower($dataId), $requestId, $ts);
        $esperado = hash_hmac('sha256', $manifesto, $segredo);

        return hash_equals($esperado, $v1);
    }
}
