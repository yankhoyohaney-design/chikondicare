<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Throw to stop a request with an HTTP error, e.g. throw new HttpException(404, 'Patient not found.').
 * The front controller turns it into a JSON body: {"error": "...", "code": "..."}.
 */
final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '', public readonly ?string $errorCode = null)
    {
        parent::__construct($message ?: match ($status) {
            401     => 'Please log in to continue.',
            403     => 'You do not have permission to do that.',
            404     => 'Not found.',
            405     => 'That method is not allowed on this resource.',
            409     => 'That conflicts with the current state of the record.',
            default => 'Something went wrong.',
        }, $status);
    }
}
