<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Base class for every REST controller.
 *
 * A controller method reads the request (body(), query()), calls the models,
 * and returns an array. The Router sends that array to the browser as JSON
 * with status 200 - or the status set with status() (201 Created, 204 No Content).
 * Errors are thrown: HttpException (404, 403, 409...) or ValidationException (422).
 */
abstract class ApiController
{
    protected Database $db;
    private int $status = 200;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function responseStatus(): int
    {
        return $this->status;
    }

    /** e.g. $this->status(201) after creating a record. */
    protected function status(int $code): void
    {
        $this->status = $code;
    }

    /**
     * The request body. The frontend sends JSON (Content-Type: application/json);
     * a normal form post also works. Scalars are turned into strings so the
     * validator treats "5" and 5 the same way.
     */
    protected function body(): array
    {
        static $body = null;
        if ($body === null) {
            $raw  = file_get_contents('php://input') ?: '';
            $type = $_SERVER['CONTENT_TYPE'] ?? '';
            $data = str_contains($type, 'application/json') ? json_decode($raw, true) : $_POST;
            if (!is_array($data)) {
                throw new HttpException(400, 'The request body is not valid JSON.');
            }
            $body = self::stringify($data);
        }
        return $body;
    }

    private static function stringify(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::stringify($v);
            } elseif (is_bool($v)) {
                $data[$k] = $v ? '1' : '0';
            } elseif (is_int($v) || is_float($v)) {
                $data[$k] = (string) $v;
            }
        }
        return $data;
    }

    /** One query-string value, trimmed; '' when missing. */
    protected function query(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    /** A YYYY-MM-DD query value, or '' if missing or malformed. */
    protected function queryDate(string $key): string
    {
        $v = $this->query($key);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    }

    /** Validate the body (or $data). Throws 422 with per-field messages on failure. */
    protected function validate(array $rules, array $labels = [], ?array $data = null): array
    {
        $v = Validator::make($data ?? $this->body(), $rules, $labels);
        if ($v->fails()) {
            throw new ValidationException($v->errors());
        }
        return $v->validated();
    }

    /** Pagination metadata the frontend's pager needs. */
    protected function meta(Paginator $p): array
    {
        return [
            'page'      => $p->page,
            'per_page'  => $p->perPage,
            'total'     => $p->total,
            'last_page' => $p->lastPage,
            'from'      => $p->from(),
            'to'        => $p->to(),
        ];
    }

    /** Standard shape for a paged list: {"data": [...], "meta": {...}}. */
    protected function paged(array $rows, Paginator $p, array $extra = []): array
    {
        return ['data' => $rows, 'meta' => $this->meta($p)] + $extra;
    }
}
