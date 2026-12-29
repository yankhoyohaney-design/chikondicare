<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\ApiController;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\ValidationException;
use App\Models\Medicine;

/**
 * Medicine catalogue (FR-ADM-012, 013). Owner: Sharon.
 *
 *   GET    /api/medicines              list, search, status filter
 *   POST   /api/medicines              add (201)
 *   GET    /api/medicines/{id}
 *   PUT    /api/medicines/{id}
 *   PATCH  /api/medicines/{id}/status  {is_active}
 *   DELETE /api/medicines/{id}         only if never prescribed
 */
final class MedicineController extends ApiController
{
    public function index(): array
    {
        $q      = mb_substr($this->query('q'), 0, 60);
        $status = in_array($this->query('status'), ['active', 'inactive'], true) ? $this->query('status') : '';
        $p      = Paginator::fromRequest(Medicine::count($q, $status));
        $rows   = array_map(fn($m) => $m + ['label' => Medicine::label($m)], Medicine::search($q, $status, $p->perPage, $p->offset));
        return $this->paged($rows, $p);
    }

    public function show(int $id): array
    {
        $m = $this->find($id);
        return ['medicine' => $m, 'used' => Medicine::isUsed($id)];
    }

    public function store(): array
    {
        $d  = $this->validated(null);
        $id = Medicine::create($d);
        $this->status(201);
        return Medicine::find($id) + ['label' => Medicine::label($d)];
    }

    public function update(int $id): array
    {
        $this->find($id);
        Medicine::update($id, $this->validated($id));
        return Medicine::find($id);
    }

    public function setStatus(int $id): array
    {
        $m      = $this->find($id);
        $active = ($this->body()['is_active'] ?? '') === '1';
        Medicine::setActive($id, $active);
        return ['medicine' => Medicine::find($id),
                'message'  => Medicine::label($m) . ($active ? ' available for prescribing again.' : ' hidden from prescribing.')];
    }

    /** Only medicines never prescribed (past prescriptions must keep their medicine). */
    public function destroy(int $id): void
    {
        $this->find($id);
        if (Medicine::isUsed($id)) {
            throw new HttpException(409, 'This medicine appears in patient prescriptions, so it can only be deactivated.');
        }
        Medicine::delete($id);
        $this->status(204);
    }

    private function find(int $id): array
    {
        return Medicine::find($id) ?? throw new HttpException(404, 'Medicine not found.');
    }

    private function validated(?int $id): array
    {
        $d = $this->validate([
            'name'     => 'required|min:2|max:120',
            'form'     => 'nullable|max:40',
            'strength' => 'nullable|max:40',
        ]);
        if (Medicine::exists($d['name'], $d['form'], $d['strength'], $id)) {
            throw new ValidationException(['name' => ['This medicine (same form and strength) is already in the catalogue.']]);
        }
        return $d;
    }
}
