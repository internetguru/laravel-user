<?php

namespace InternetGuru\LaravelUser\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use InternetGuru\LaravelCommon\Exceptions\ShownHttpException;
use InternetGuru\LaravelCommon\Support\SafeMode;
use Symfony\Component\HttpFoundation\Response;

class PauseInSafeMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! SafeMode::active()) {
            return $next($request);
        }

        $message = (string) __('ig-user::messages.safe-mode.paused');
        if ($request->expectsJson()) {
            throw new ShownHttpException(403, $message);
        }

        return back()->withErrors($message);
    }
}
