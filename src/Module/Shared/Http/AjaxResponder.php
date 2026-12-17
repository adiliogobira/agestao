<?php
namespace App\Module\Shared\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Padroniza as respostas JSON usadas pelos formulários AJAX (data-ajax no front).
 *
 * Sucesso: {ok: true, message: "...", ...dados}
 * Erro:    {ok: false, message: "...", errors: {campo: "mensagem"}}
 */
final class AjaxResponder
{
    public static function isAjax(Request $request): bool
    {
        return $request->isXmlHttpRequest();
    }

    public static function success(string $message, array $data = []): JsonResponse
    {
        return new JsonResponse(['ok' => true, 'message' => $message] + $data);
    }

    public static function error(string $message, int $status = 422, array $errors = []): JsonResponse
    {
        return new JsonResponse(['ok' => false, 'message' => $message, 'errors' => $errors], $status);
    }
}
