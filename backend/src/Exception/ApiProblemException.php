<?php

declare(strict_types=1);

namespace App\Exception;

use App\Exception\Ai\AiAccessDeniedException;
use App\Exception\Ai\AiAnswerException;
use App\Exception\Ai\AiConfigurationException;
use App\Exception\Ai\AiException;
use App\Exception\Ai\AiRefusedException;
use App\Exception\Ai\AiUnavailableException;
use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooExternalUserException;
use App\Exception\Odoo\OdooForeignKeyException;
use App\Exception\Odoo\OdooInvalidCredentialsException;
use App\Exception\Odoo\OdooMalformedKeyException;
use App\Exception\Odoo\OdooMissingKeyException;
use App\Exception\Odoo\OdooTwoFactorException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Exception\Odoo\OdooUnreachableException;
use App\Exception\Odoo\OdooWritingDisabledException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An expected error as Problem Details (RFC 9457). The code is stable, clients can choose their own text with it.
 */
final class ApiProblemException extends HttpException
{
    public function __construct(int $status, public readonly string $problemCode, string $detail, ?\Throwable $previous = null)
    {
        parent::__construct($status, $detail, $previous);
    }

    public static function fromOdoo(OdooException $exception): self
    {
        [$status, $code] = match (true) {
            $exception instanceof OdooInvalidCredentialsException => [Response::HTTP_UNAUTHORIZED, 'invalid_credentials'],
            $exception instanceof OdooExternalUserException => [Response::HTTP_FORBIDDEN, 'external_user'],
            $exception instanceof OdooTwoFactorException => [Response::HTTP_FORBIDDEN, 'two_factor_not_supported'],
            $exception instanceof OdooMalformedKeyException => [Response::HTTP_UNPROCESSABLE_ENTITY, 'odoo_key_malformed'],
            $exception instanceof OdooMissingKeyException => [Response::HTTP_UNPROCESSABLE_ENTITY, 'odoo_key_missing'],
            $exception instanceof OdooUnauthorizedException => [Response::HTTP_UNPROCESSABLE_ENTITY, 'odoo_key_rejected'],
            $exception instanceof OdooForeignKeyException => [Response::HTTP_UNPROCESSABLE_ENTITY, 'odoo_key_of_other_user'],
            $exception instanceof OdooWritingDisabledException => [Response::HTTP_FORBIDDEN, 'odoo_writing_disabled'],
            $exception instanceof OdooUnreachableException => [Response::HTTP_SERVICE_UNAVAILABLE, 'odoo_unreachable'],
            $exception instanceof OdooConfigurationException => [Response::HTTP_INTERNAL_SERVER_ERROR, 'odoo_not_configured'],
            default => [Response::HTTP_BAD_GATEWAY, 'odoo_error'],
        };

        // The message of an unexpected Odoo error is only meant for the log.
        $detail = 'odoo_error' === $code ? 'Odoo answered with an error.' : $exception->getMessage();

        return new self($status, $code, $detail, $exception);
    }

    public static function fromAi(AiException $exception): self
    {
        [$status, $code] = match (true) {
            $exception instanceof AiConfigurationException => [Response::HTTP_SERVICE_UNAVAILABLE, 'ai_not_configured'],
            $exception instanceof AiUnavailableException => [Response::HTTP_SERVICE_UNAVAILABLE, 'ai_unavailable'],
            $exception instanceof AiAccessDeniedException => [Response::HTTP_BAD_GATEWAY, 'ai_access_denied'],
            $exception instanceof AiRefusedException => [Response::HTTP_BAD_GATEWAY, 'ai_refused'],
            $exception instanceof AiAnswerException => [Response::HTTP_BAD_GATEWAY, 'ai_answer_invalid'],
            default => [Response::HTTP_BAD_GATEWAY, 'ai_error'],
        };

        // The message of an unexpected error is only meant for the log.
        $detail = 'ai_error' === $code ? 'The AI answered with an error.' : $exception->getMessage();

        return new self($status, $code, $detail, $exception);
    }

    public function toResponse(): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$this->getStatusCode()] ?? 'Error',
            'status' => $this->getStatusCode(),
            'code' => $this->problemCode,
            'detail' => $this->getMessage(),
        ], $this->getStatusCode(), ['Content-Type' => 'application/problem+json']);
    }
}
