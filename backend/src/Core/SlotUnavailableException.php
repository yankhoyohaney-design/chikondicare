<?php
declare(strict_types=1);

namespace App\Core;

/** The chosen appointment slot cannot be booked. Answered as 409 Conflict. */
final class SlotUnavailableException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(409, $message, 'slot_taken');
    }
}
