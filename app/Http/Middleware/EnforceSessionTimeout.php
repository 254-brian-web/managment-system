<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionTimeout
{
    public const NOTICE = 'Your session has timed out. Please log in again.';

    private const AUTH_MARKER_COOKIE = 'unity_sacco_authenticated';

    public function handle(Request $request, Closure $next): Response
    {
        $now = now()->timestamp;
        $isStatusCheck = $request->route()?->getName() === 'session.status';

        if (Auth::check()) {
            $lastActivity = $request->session()->get('_last_authenticated_activity');
            $lifetime = (int) config('session.lifetime', 30) * 60;
            $activityExpired = is_numeric($lastActivity) && $now - (int) $lastActivity >= $lifetime;
            $rememberedSessionLostItsActivityClock = ! is_numeric($lastActivity)
                && $request->cookie(self::AUTH_MARKER_COOKIE) === '1';

            if ($activityExpired || $rememberedSessionLostItsActivityClock) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $request->session()->flash('timeout_notice', self::NOTICE);

                return $this->expiredResponse($request, $isStatusCheck);
            }

            if (! $isStatusCheck) {
                $request->session()->put('_last_authenticated_activity', $now);
            }
        } elseif ($isStatusCheck) {
            $timedOut = $request->cookie(self::AUTH_MARKER_COOKIE) === '1';
            $message = $timedOut
                ? self::NOTICE
                : 'Your sign-in is no longer active. Please log in again.';

            if ($timedOut) {
                $request->session()->flash('timeout_notice', self::NOTICE);
            }

            return $this->statusResponse($message, $timedOut);
        } elseif ($request->cookie(self::AUTH_MARKER_COOKIE) === '1') {
            $request->session()->flash('timeout_notice', self::NOTICE);

            return $this->expiredResponse($request);
        }

        $response = $next($request);
        if (! str_contains(strtolower($response->headers->get('Cache-Control', '')), 'no-store')) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        if (Auth::check() && ! $isStatusCheck) {
            // Keep the non-auth marker through Laravel's remember-cookie window to recognize restored sessions.
            $response->headers->setCookie(new Cookie(
                self::AUTH_MARKER_COOKIE,
                '1',
                now()->addYears(5),
                config('session.path', '/'),
                config('session.domain'),
                (bool) (config('session.secure') ?? $request->isSecure()),
                (bool) config('session.http_only', true),
                false,
                config('session.same_site', 'lax'),
            ));
        } elseif (! Auth::check()) {
            $response->headers->clearCookie(
                self::AUTH_MARKER_COOKIE,
                config('session.path', '/'),
                config('session.domain'),
            );
        }

        return $response;
    }

    private function expiredResponse(Request $request, bool $statusCheck = false): Response
    {
        if ($request->expectsJson()) {
            $response = $statusCheck
                ? response()->json(['authenticated' => false, 'timed_out' => true, 'message' => self::NOTICE], 401)
                : response()->json(['message' => self::NOTICE], 401);
        } else {
            $response = redirect()->route('login');
        }

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->clearCookie(
            self::AUTH_MARKER_COOKIE,
            config('session.path', '/'),
            config('session.domain'),
        );

        return $response;
    }

    private function statusResponse(string $message, bool $timedOut): Response
    {
        $response = response()->json([
            'authenticated' => false,
            'timed_out' => $timedOut,
            'message' => $message,
        ], 401);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->clearCookie(
            self::AUTH_MARKER_COOKIE,
            config('session.path', '/'),
            config('session.domain'),
        );

        return $response;
    }
}
