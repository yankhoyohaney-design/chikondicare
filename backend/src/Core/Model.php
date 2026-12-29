<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Base model. Models hold the SQL for one table / concept.
 * Static methods keep call sites short: Staff::find(3).
 */
abstract class Model
{
    protected static function db(): Database
    {
        return Database::getInstance();
    }
}
