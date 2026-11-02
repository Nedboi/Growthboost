<?php

namespace App\Http\Middleware;

use App\Enums\StatusEnum;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyDomain
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        // Self-hosted / unlicensed mode: no purchase key configured, skip verification.
        if (!env('PURCHASE_KEY')) {
            return $next($request);
        }

        try {

            if(!is_domain_verified()) {
                return $this->unverifiedRedirect('Domain verification failed.');
            }

            return $next($request);

        } catch (\Exception $ex) {

            return $this->unverifiedRedirect('Domain verification failed.');

        }
    }

    /**
     * Redirect to the domain.unverified page if it exists,
     * otherwise fall back to the home page so the app never 500s.
     */
    private function unverifiedRedirect(string $message): Response
    {
        try {
            return redirect()->route('domain.unverified')->with('error', $message);
        } catch (\Throwable $e) {
            return redirect()->to('/')->with('error', $message);
        }
    }
}