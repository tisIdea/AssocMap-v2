<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

final class DevelopmentCsrfToken extends ValidateCsrfToken
{
    // Ports share cookies. AssocMap forms and fetch requests send the session token explicitly.
    protected $addHttpCookie = false;
}
