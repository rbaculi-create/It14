<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class EmployeeMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $route = match (Auth::user()->role) {
                'admin', 'hr_admin' => 'dashboard',
                'it_admin' => 'it_admin.dashboard',
                'finance_admin' => 'finance_admin.dashboard',
                'manager' => 'manager.attendance.index',
                default => null,
            };

            if ($route !== null) {
                return redirect()->route($route);
            }
        }

        return $next($request);
    }
}
