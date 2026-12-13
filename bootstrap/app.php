<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'it_admin' => \App\Http\Middleware\ItAdminMiddleware::class,
            'finance_admin' => \App\Http\Middleware\FinanceAdminMiddleware::class,
            'employee' => \App\Http\Middleware\EmployeeMiddleware::class,
            'manager' => \App\Http\Middleware\ManagerMiddleware::class,
            'payroll_access' => \App\Http\Middleware\PayrollAccessMiddleware::class,
            'superadmin.auth' => \App\Http\Middleware\SuperadminAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
