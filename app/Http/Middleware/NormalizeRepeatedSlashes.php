<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeRepeatedSlashes
{
    public function handle(Request $request, Closure $next): Response
    {
        [$path, $query] = array_pad(explode('?', $request->getRequestUri(), 2), 2, null);

        if (! str_contains($path, '//')) {
            return $next($request);
        }

        $normalizedPath = preg_replace('#/{2,}#', '/', $path);
        $queryString = $query === null ? '' : '?'.$query;

        return redirect()->to(
            $normalizedPath.$queryString,
            $request->isMethodSafe() ? 301 : 308,
        );
    }
}
