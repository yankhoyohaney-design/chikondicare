<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Medicine catalogue (FR-ADM-012, 013; FR-CON-007).
 */
final class Medicine extends Model
{
    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT * FROM medicines WHERE id = ?', [$id]);
    }

    /** Active medicines for the doctor's prescription picker. */
    public static function active(): array
    {
        return self::db()->fetchAll('SELECT * FROM medicines WHERE is_active = 1 ORDER BY name, strength');
    }

    /** "Paracetamol 500mg (Tablet)" - works for catalogue rows and prescription rows. */
    public static function label(array $m): string
    {
        $name = $m['medicine_name'] ?? $m['name'] ?? '';
        return trim($name . ' ' . ($m['strength'] ?? '') . (!empty($m['form']) ? ' (' . $m['form'] . ')' : ''));
    }

    public static function search(string $q, string $status, int $limit, int $offset): array
    {
        [$where, $params] = self::where($q, $status);
        $params['limit']  = $limit;
        $params['offset'] = $offset;
        return self::db()->fetchAll(
            "SELECT m.*, (SELECT COUNT(*) FROM prescriptions rx WHERE rx.medicine_id = m.id) AS times_prescribed
               FROM medicines m $where ORDER BY m.name, m.strength LIMIT :limit OFFSET :offset",
            $params
        );
    }

    public static function count(string $q, string $status): int
    {
        [$where, $params] = self::where($q, $status);
        return (int) self::db()->fetchValue("SELECT COUNT(*) FROM medicines m $where", $params);
    }

    private static function where(string $q, string $status): array
    {
        $clauses = [];
        $params  = [];
        if ($q !== '') {
            $clauses[] = 'm.name LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        if ($status === 'active') {
            $clauses[] = 'm.is_active = 1';
        } elseif ($status === 'inactive') {
            $clauses[] = 'm.is_active = 0';
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    public static function exists(string $name, ?string $form, ?string $strength, ?int $ignoreId = null): bool
    {
        $sql    = 'SELECT COUNT(*) FROM medicines WHERE name = ? AND form <=> ? AND strength <=> ?';
        $params = [$name, $form, $strength];
        if ($ignoreId) {
            $sql .= ' AND id <> ?';
            $params[] = $ignoreId;
        }
        return (int) self::db()->fetchValue($sql, $params) > 0;
    }

    public static function create(array $d): int
    {
        return self::db()->insert(
            'INSERT INTO medicines (name, form, strength) VALUES (?, ?, ?)',
            [$d['name'], $d['form'], $d['strength']]
        );
    }

    public static function update(int $id, array $d): void
    {
        self::db()->execute(
            'UPDATE medicines SET name = ?, form = ?, strength = ? WHERE id = ?',
            [$d['name'], $d['form'], $d['strength'], $id]
        );
    }

    public static function setActive(int $id, bool $active): void
    {
        self::db()->execute('UPDATE medicines SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
    }

    public static function isUsed(int $id): bool
    {
        return (int) self::db()->fetchValue('SELECT COUNT(*) FROM prescriptions WHERE medicine_id = ?', [$id]) > 0;
    }

    /** Hard delete - only allowed when never prescribed (history must stay intact). */
    public static function delete(int $id): void
    {
        self::db()->execute('DELETE FROM medicines WHERE id = ?', [$id]);
    }
}
