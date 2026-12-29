<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Auth;
use App\Models\Patient;

/**
 * Type-ahead patient search for the Ctrl+K command palette. Owner: Yankho.
 *
 *   GET /api/search/patients?q=   up to 6 matches by name, number or phone.
 * A doctor only finds patients they have checked in or seen.
 */
final class SearchController extends ApiController
{
    public function patients(): array
    {
        $q    = $this->query('q');
        $rows = mb_strlen($q) < 2 ? [] : Patient::quickFind(
            mb_substr($q, 0, 60),
            Auth::hasRole(Auth::ROLE_DOCTOR) ? (int) Auth::doctorId() : null
        );
        return ['data' => array_map(fn($p) => $p + ['age' => Patient::age($p['date_of_birth'])], $rows)];
    }
}
