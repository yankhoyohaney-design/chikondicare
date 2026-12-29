<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Cross-Site Request Forgery protection. One token per session; every
 * POST form must include csrf_field(), and the Router checks it.
 */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf_token');
        if (!$token) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf_token', $token);
        }
        return $token;
    }

    public static function verify(?string $submitted): bool
    {
        $token = Session::get('_csrf_token');
        return is_string($submitted) && is_string($token) && hash_equals($token, $submitted);
    }
}
