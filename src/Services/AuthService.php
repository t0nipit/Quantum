<?php
namespace Quantum\Services;

use Quantum\Http\Request;

class AuthService
{
    /**
     * Very small auth check:
     * - If session 'user' exists -> authenticated
     * - Or header Authorization: Bearer secret -> authenticated
     *
     * Replace with your real auth (JWT, sessions, DB users) in production.
     */
    public function check(Request $request): bool
    {
        // check session (example; ensure session_start() called earlier)
        if (isset($_SESSION['user'])) {
            return true;
        }

        // check simple bearer token header
        $auth = $request->headers['Authorization'] ?? $request->headers['authorization'] ?? null;
        if ($auth && str_starts_with($auth, 'Bearer ')) {
            $token = substr($auth, 7);
            // very small demo: token 'secret' considered valid
            return $token === 'secret';
        }

        return false;
    }

    /**
     * Get the authenticated user info.
     * Returns null if not authenticated.
     */
    public function user(Request $request)
    {
        if (isset($_SESSION['user'])) {
            return $_SESSION['user'];
        }
        $auth = $request->headers['Authorization'] ?? $request->headers['authorization'] ?? null;
        if ($auth && str_starts_with($auth, 'Bearer ') && substr($auth, 7) === 'secret') {
            // demo user
            return (object) ['id' => 1, 'name' => 'Demo User'];
        }
        return null;
    }
}