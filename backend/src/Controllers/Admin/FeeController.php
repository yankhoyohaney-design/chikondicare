<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\ApiController;
use App\Core\Auth;
use App\Core\HttpException;
use App\Models\FeeSetting;

/**
 * Consultation fee (FR-ADM-014). Owner: Sharon.
 * A fee change is a NEW row with an effective date, so receipts already issued never change.
 *
 *   GET    /api/fees        current fee + history
 *   POST   /api/fees        schedule a new fee (201)
 *   DELETE /api/fees/{id}   remove a fee that has not started yet
 */
final class FeeController extends ApiController
{
    public function index(): array
    {
        return ['current' => FeeSetting::current(), 'history' => FeeSetting::history(), 'today' => date('Y-m-d')];
    }

    public function store(): array
    {
        $d = $this->validate([
            'description'    => 'required|max:100',
            'amount'         => 'required|numeric|min_value:0|max_value:10000000',
            'effective_from' => 'required|date|after_or_today',
        ], ['effective_from' => 'Effective date']);

        FeeSetting::create($d['description'], round((float) $d['amount'], 2), $d['effective_from'], (int) Auth::id());
        $when = $d['effective_from'] === date('Y-m-d') ? 'from today' : 'from ' . date('j M Y', strtotime($d['effective_from']));

        $this->status(201);
        return $this->index() + ['message' => 'New fee of ' . money($d['amount']) . " applies $when."];
    }

    public function destroy(int $id): void
    {
        if (!FeeSetting::deleteFuture($id)) {
            throw new HttpException(409, 'Only fees that have not started yet can be removed.');
        }
        $this->status(204);
    }
}
