<?php

namespace App\Shared\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Custom domain exception handler for the PingKita application.
 *
 * All domain-specific exceptions should extend this class or be handled
 * through this exception handler to ensure consistent error responses.
 */
class DomainException extends \LogicException
{
    protected int $code = 400;
    protected ?string $errorCode = null;

    public function __construct(string $message = "", int $code = 400, ?string $errorCode = null, Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->code = $code;
        $this->errorCode = $errorCode;
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }
}

/**
 * Exception for when a resource is not found.
 */
class NotFoundException extends DomainException
{
    public function __construct(string $message = "Resource not found", string $errorCode = "not_found", Throwable $previous = null)
    {
        parent::__construct($message, 404, $errorCode, $previous);
    }
}

/**
 * Exception for validation errors.
 */
class ValidationException extends DomainException
{
    protected array $validationErrors;

    public function __construct(string $message = "Validation failed", array $validationErrors = [], int $code = 422, Throwable $previous = null)
    {
        parent::__construct($message, $code, $errorCode, $previous);
        $this->validationErrors = $validationErrors;
    }

    public function validationErrors(): array
    {
        return $this->validationErrors;
    }
}

/**
 * Exception for unauthorized access.
 */
class UnauthorizedException extends DomainException
{
    public function __construct(string $message = "Unauthorized", string $errorCode = "unauthorized", Throwable $previous = null)
    {
        parent::__construct($message, 401, $errorCode, $previous);
    }
}

/**
 * Exception for forbidden access (IDOR prevention).
 */
class ForbiddenException extends DomainException
{
    public function __construct(string $message = "Forbidden", string $errorCode = "forbidden", Throwable $previous = null)
    {
        parent::__construct($message, 403, $errorCode, $previous);
    }
}

/**
 * Exception for when rate limit is exceeded.
 */
class RateLimitedException extends DomainException
{
    public function __construct(string $message = "Too many requests", string $errorCode = "rate_limited", Throwable $previous = null)
    {
        parent::__construct($message, 429, $errorCode, $previous);
    }
}

/**
 * Exception for SSRF attempt detection.
 */
class SsrfAttemptException extends DomainException
{
    public function __construct(string $message = "Suspicious request detected", string $errorCode = "ssrf_attempt", Throwable $previous = null)
    {
        parent::__construct($message, 400, $errorCode, $previous);
    }
}

/**
 * Exception for when incident already exists (idempotency guard).
 */
class IncidentAlreadyExistsException extends DomainException
{
    public function __construct(string $message = "Incident already exists for this monitor", string $errorCode = "incident_exists", Throwable $previous = null)
    {
        parent::__construct($message, 409, $errorCode, $previous);
    }
}

/**
 * Exception for when monitor is paused.
 */
class MonitorPausedException extends DomainException
{
    public function __construct(string $message = "Monitor is paused", string $errorCode = "monitor_paused", Throwable $previous = null)
    {
        parent::__construct($message, 409, $errorCode, $previous);
    }
}