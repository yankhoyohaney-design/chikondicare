<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Consultation fees (FR-ADM-014). Fees are versioned by effective date:
 * a new fee never changes what earlier patients were charged.
 */
final class FeeSetting extends Model
{
    /** The fee in force today (latest effective_from that is not in the future). */
    public static function current(): ?array
    {
        return self::db()->fetch(
            'SELECT * FROM fee_settings WHERE effective_from <= CURDATE() ORDER BY effective_from DESC, id DESC LIMIT 1'
        );
    }

    public static function currentAmount(): float
    {
        return (float) (self::current()['amount'] ?? 0);
    }

    public static function history(): array
    {
        return self::db()->fetchAll(
            "SELECT f.*, CONCAT(s.first_name, ' ', s.last_name) AS created_by_name
               FROM fee_settings f JOIN staff s ON s.id = f.created_by
              ORDER BY f.effective_from DESC, f.id DESC"
        );
    }

    public static function create(string $description, float $amount, string $effectiveFrom, int $staffId): int
    {
        return self::db()->insert(
            'INSERT INTO fee_settings (description, amount, effective_from, created_by) VALUES (?, ?, ?, ?)',
            [$description, $amount, $effectiveFrom, $staffId]
        );
    }

    /** Only fees that have not started yet may be removed (past fees are history). */
    public static function deleteFuture(int $id): bool
    {
        return self::db()->execute('DELETE FROM fee_settings WHERE id = ? AND effective_from > CURDATE()', [$id]) === 1;
    }
}
