<?php

namespace App\Exceptions;

use App\Enums\BookingStatus;
use Exception;
use Illuminate\Http\JsonResponse;

/**
 * A business-rule failure with a stable machine-readable `code`,
 * so API clients can react without parsing messages.
 */
class ApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }

    public static function slotUnavailable(): self
    {
        return new self('The requested time is not available.', 'slot_unavailable', 409);
    }

    public static function invalidTransition(BookingStatus $from, BookingStatus $to): self
    {
        return new self(
            "A {$from->value} booking cannot become {$to->value}.",
            'invalid_status_transition',
            422,
        );
    }

    public static function cannotCancel(): self
    {
        return new self('This booking can no longer be cancelled.', 'cannot_cancel', 422);
    }

    public static function serviceHasBookings(): self
    {
        return new self(
            'This service has bookings and cannot be deleted. Deactivate it instead.',
            'service_has_bookings',
            409,
        );
    }

    public static function invalidCredentials(): self
    {
        return new self('Invalid email or password.', 'invalid_credentials', 401);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ], $this->status);
    }
}
