<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP Basic Auth for the whole prototype (SPEC §10).
 *
 * - basic_auth.enabled = false: access is open (local development).
 * - enabled, user and password set: credentials are checked.
 * - enabled, user or password empty: fail-closed, every request gets 401.
 */
class BasicAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('basic_auth.enabled')) {
            return $next($request);
        }

        $user = (string) config('basic_auth.user');
        $password = (string) config('basic_auth.password');

        if ($user === '' || $password === '') {
            Log::warning('basic auth enabled but credentials not set');

            return $this->unauthorized();
        }

        // Both comparisons always run, so timing does not reveal which part is wrong.
        $userOk = hash_equals($user, (string) $request->getUser());
        $passwordOk = hash_equals($password, (string) $request->getPassword());

        if (! ($userOk && $passwordOk)) {
            return $this->unauthorized();
        }

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response('Unauthorized', 401, [
            'WWW-Authenticate' => 'Basic realm="'.config('basic_auth.realm').'", charset="UTF-8"',
        ]);
    }
}
