<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Todos los POST exigen el token _token, también en las pruebas automáticas y
 * aunque el navegador mande Sec-Fetch-Site. Sin cookie extra XSRF-TOKEN: no hay JavaScript que la use.
 */
class VerificarCsrf extends PreventRequestForgery
{
    protected $addHttpCookie = false;

    protected function runningUnitTests()
    {
        return false;
    }

    protected function hasValidOrigin($request)
    {
        return false;
    }
}
