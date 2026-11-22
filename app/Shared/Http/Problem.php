<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Respostas de erro no formato RFC 9457 (application/problem+json).
 */
final class Problem
{
    public static function fromThrowable(Throwable $e, Request $request): JsonResponse
    {
        $extra = [];
        $headers = [];

        if ($e instanceof ValidationException) {
            $status = 422;
            $title = 'Dados inválidos';
            $detail = 'Um ou mais campos não passaram a validação.';
            $extra['errors'] = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            $title = 'Não autenticado';
            $detail = 'É necessário iniciar sessão.';
        } elseif ($e instanceof AuthorizationException) {
            $status = 403;
            $title = 'Sem permissão';
            $detail = 'Não tens permissão para esta ação.';
        } elseif ($e instanceof ModelNotFoundException) {
            $status = 404;
            $title = 'Não encontrado';
            $detail = 'O recurso pedido não existe.';
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $title = match ($status) {
                404 => 'Não encontrado',
                405 => 'Método não permitido',
                409 => 'Conflito',
                419 => 'Sessão expirada',
                429 => 'Demasiados pedidos',
                default => 'Erro no pedido',
            };
            $detail = $e->getMessage() !== '' ? $e->getMessage() : $title;
            $headers = $e->getHeaders();
        } else {
            $status = 500;
            $title = 'Erro interno';
            $detail = config('app.debug') ? $e->getMessage() : 'Ocorreu um erro inesperado.';
        }

        $body = array_merge([
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getPathInfo(),
            'request_id' => $request->attributes->get('request_id'),
        ], $extra);

        return new JsonResponse(
            $body,
            $status,
            array_merge($headers, ['Content-Type' => 'application/problem+json']),
        );
    }
}
