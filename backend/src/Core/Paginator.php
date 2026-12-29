<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Pagination for any list (FR-SRCH-007..011).
 *
 *   $p = Paginator::fromRequest($totalRows);         // reads ?page= & ?per_page=
 *   $rows = $db->fetchAll("... LIMIT :limit OFFSET :offset",
 *                         [... 'limit' => $p->perPage, 'offset' => $p->offset]);
 *   // in the view:
 *   <?= View::partial('partials/pagination', ['p' => $p]) ?>
 */
final class Paginator
{
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    public readonly int $page;
    public readonly int $perPage;
    public readonly int $total;
    public readonly int $lastPage;
    public readonly int $offset;

    public function __construct(int $total, int $page = 1, int $perPage = 10)
    {
        $this->total    = max(0, $total);
        $this->perPage  = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::PER_PAGE_OPTIONS[0];
        $this->lastPage = max(1, (int) ceil($this->total / $this->perPage));
        $this->page     = min(max(1, $page), $this->lastPage);
        $this->offset   = ($this->page - 1) * $this->perPage;
    }

    public static function fromRequest(int $total): self
    {
        return new self(
            $total,
            (int) ($_GET['page'] ?? 1),
            (int) ($_GET['per_page'] ?? self::PER_PAGE_OPTIONS[0])
        );
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : $this->offset + 1;
    }

    public function to(): int
    {
        return min($this->offset + $this->perPage, $this->total);
    }

    /** Current URL with a different page, keeping all other filters. */
    public function urlFor(int $page): string
    {
        $query = $_GET;
        unset($query['r']);
        $query['page'] = $page;
        $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
        return $path . '?' . http_build_query($query);
    }

    /** Page numbers to show, with null as a "..." gap. */
    public function pages(int $window = 2): array
    {
        $pages = [];
        for ($i = 1; $i <= $this->lastPage; $i++) {
            if ($i === 1 || $i === $this->lastPage || abs($i - $this->page) <= $window) {
                $pages[] = $i;
            } elseif (end($pages) !== null) {
                $pages[] = null;
            }
        }
        return $pages;
    }
}
