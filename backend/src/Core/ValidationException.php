<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Thrown when request data fails validation. The API answers
 * 422 Unprocessable Entity with the message per field, e.g.
 *   {"error": "Please correct the highlighted fields.", "errors": {"phone": ["Phone is not a valid phone number."]}}
 * and the frontend shows each message under its field.
 */
final class ValidationException extends \RuntimeException
{
    public function __construct(public readonly array $errors, string $message = 'Please correct the highlighted fields.')
    {
        parent::__construct($message, 422);
    }
}
