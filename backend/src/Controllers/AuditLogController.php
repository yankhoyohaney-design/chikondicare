<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiController;
use App\Core\Paginator;
use App\Models\AuditLog;

/**
 * FR-ADM-015: the login / logout audit trail (administrator only). Owner: Yankho.
 *
 *   GET /api/audit-logs   search by username, action, dates
 */
final class AuditLogController extends ApiController
{
    public function index(): array
    {
        $action  = $this->query('action');
        $filters = [
            'username'  => $this->query('username'),
            'action'    => array_key_exists($action, AuditLog::LABELS) ? $action : '',
            'date_from' => $this->queryDate('date_from'),
            'date_to'   => $this->queryDate('date_to'),
        ];
        $p    = Paginator::fromRequest(AuditLog::count($filters));
        $rows = array_map(function ($l) {
            [$label, $colour] = AuditLog::LABELS[$l['action']];
            return $l + ['action_label' => $label, 'action_colour' => $colour];
        }, AuditLog::search($filters, $p->perPage, $p->offset));

        $actions = [];
        foreach (AuditLog::LABELS as $code => [$label]) {
            $actions[] = ['code' => $code, 'label' => $label];
        }
        return $this->paged($rows, $p, ['actions' => $actions]);
    }
}
