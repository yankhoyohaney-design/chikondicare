<?php
declare(strict_types=1);

namespace App\Core;

/**
 * REST router with role-based access control built in.
 *
 * Each module registers its endpoints in its own file under /routes, e.g.
 *
 *   $router->get('/patients',         [PatientController::class, 'index'],  [$H, $R, $M]);
 *   $router->post('/patients',        [PatientController::class, 'store'],  [$H, $M]);
 *   $router->put('/patients/{id}',    [PatientController::class, 'update'], [$H, $M]);
 *
 * The HTTP method says WHAT happens, the path says to WHICH resource:
 *   GET = read, POST = create, PUT = replace/update, PATCH = change part, DELETE = remove.
 *
 * Third argument:
 *   null      -> public endpoint (login, session check, waiting-room display)
 *   []        -> any logged-in staff member
 *   ['a','b'] -> only those role codes (FR-AUTH-007 / 008)
 *
 * Every non-GET request must carry the session's CSRF token in the
 * X-CSRF-Token header. Every response is JSON (or a file for reports).
 */
final class Router
{
    private array $routes = [];
    public static ?Router $current = null;

    public function __construct()
    {
        self::$current = $this;
    }

    public function get(string $path, array $handler, ?array $roles = []): void    { $this->add('GET', $path, $handler, $roles); }
    public function post(string $path, array $handler, ?array $roles = []): void   { $this->add('POST', $path, $handler, $roles); }
    public function put(string $path, array $handler, ?array $roles = []): void    { $this->add('PUT', $path, $handler, $roles); }
    public function patch(string $path, array $handler, ?array $roles = []): void  { $this->add('PATCH', $path, $handler, $roles); }
    public function delete(string $path, array $handler, ?array $roles = []): void { $this->add('DELETE', $path, $handler, $roles); }

    private function add(string $method, string $path, array $handler, ?array $roles): void
    {
        // {id}, {away_id} ... match numbers only
        $pattern = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[0-9]+)', rtrim($path, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'path', 'pattern', 'handler', 'roles');
    }

    /** Load every routes/*.php file (one per module). */
    public function loadRouteFiles(string $dir): void
    {
        $router = $this;
        foreach (glob(rtrim($dir, '/') . '/*.php') as $file) {
            require $file;
        }
    }

    /** All registered endpoints (shown by GET /api for documentation). */
    public function endpoints(): array
    {
        return array_map(fn($r) => [
            'method' => $r['method'],
            'path'   => '/api' . $r['path'],
            'access' => $r['roles'] === null ? 'public' : ($r['roles'] === [] ? 'any staff' : implode(', ', $r['roles'])),
        ], $this->routes);
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = $this->normalisePath($uri);

        // FR-AUTH-006: inactivity timeout, checked before anything else.
        // Automatic background requests (live dashboard, waiting-room screen) don't count as activity,
        // otherwise a screen left open would keep the session alive forever.
        $passive  = in_array($path, ['/dashboard', '/consultations/queue', '/display', '/session'], true) && $method === 'GET';
        $timedOut = Auth::enforceTimeout(!$passive);

        $allowedMethods = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }
            $params = array_map('intval', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
            $this->runRoute($route, $params, $timedOut);
            return;
        }

        if ($allowedMethods) {
            header('Allow: ' . implode(', ', array_unique($allowedMethods)));
            throw new HttpException(405);
        }
        throw new HttpException(404, 'No API endpoint ' . $method . ' /api' . $path . '.');
    }

    private function runRoute(array $route, array $params, bool $timedOut): void
    {
        $roles = $route['roles'];

        if ($roles !== null) {
            // FR-AUTH-008: not logged in -> 401; the frontend shows the login screen
            if (!Auth::check()) {
                throw $timedOut
                    ? new HttpException(401, 'You were logged out after a period of inactivity.', 'session_timeout')
                    : new HttpException(401, 'Please log in to continue.', 'unauthenticated');
            }

            // FR-AUTH-005: forced password change on first login
            $allowedBeforeChange = ['/session', '/session/password'];
            if (Auth::mustChangePassword() && !in_array($route['path'], $allowedBeforeChange, true)) {
                throw new HttpException(403, 'You must change your password before continuing.', 'password_change_required');
            }

            // FR-AUTH-007: role check
            if ($roles !== [] && !Auth::hasRole(...$roles)) {
                throw new HttpException(403);
            }
        }

        // CSRF: every request that changes something must prove it came from our own frontend.
        // (403 with code "csrf" - Apache does not accept non-standard codes such as 419.)
        if ($route['method'] !== 'GET' && !Csrf::verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            throw new HttpException(403, 'Your session security token expired. Reload the page and try again.', 'csrf');
        }

        [$class, $action] = $route['handler'];
        $controller = new $class();
        $result     = $controller->$action(...array_values($params));

        // Reports stream their own file and exit; everything else is JSON.
        $status = $controller instanceof ApiController ? $controller->responseStatus() : 200;
        http_response_code($status);
        if ($status === 204) {
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($result ?? new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * "/chikondicare/backend/public/api/patients/7" -> "/patients/7".
     * Works whatever folder the project sits in (index.php's folder is the base).
     */
    private function normalisePath(string $uri): string
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = preg_replace('#^/index\.php#', '', $path, 1);
        $path = '/' . trim((string) $path, '/');
        if ($path !== '/api' && !str_starts_with($path, '/api/')) {
            throw new HttpException(404, 'API endpoints start with /api.');
        }
        return '/' . trim(substr($path, 4), '/');
    }
}
