<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrustDeploymentProxies extends TrustProxies
{
    public function handle(Request $request, Closure $next): Response
    {
        // Config is loaded at request time, including when config:cache is used.
        // '*' is safe only with PHP-FPM/Nginx private and Caddy as the public entry.
        $this->proxies = config('deployment.trust_proxies') ? '*' : [];
        $this->headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO;

        return parent::handle($request, $next);
    }
}
