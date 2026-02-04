<?php

namespace App\Http\Middleware;

use Closure;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    private $allowedOrigins = [
        'http://localhost:3000',
        'http://localhost:8081',
        'https://erp-backend.codencode.ae',
        // ... other allowed origins
    ];

    public function handle($request, Closure $next)
    {
        $response = $next($request);

        // The correct way to set headers for a streamed response or any other type of response.
        $headers = [
            'Access-Control-Allow-Origin' => $this->getAllowedOrigin($request),
            'Access-Control-Allow-Methods' => 'POST, GET, OPTIONS, PUT, DELETE',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Auth-Token, Origin, Authorization, Accept, Accept-Language, X-Requested-With',
        ];

        // For preflight OPTIONS requests, create a new response with the headers.
        if ($request->getMethod() === "OPTIONS") {
            return response('', 200)->withHeaders($headers);
        }

        // For non-StreamedResponse responses, use the withHeaders method to ensure compatibility.
        if (!$response instanceof Response) {
            return $response->withHeaders($headers);
        }

        // For StreamedResponse, set headers directly.
        foreach ($headers as $key => $value) {
            $response->headers->set($key, $value);
        }

        return $response;
    }

    private function getAllowedOrigin($request)
    {
        $origin = $request->headers->get('Origin');
        return in_array($origin, $this->allowedOrigins) ? $origin : '';
    }
}
