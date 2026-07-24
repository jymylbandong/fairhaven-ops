<?php

use Illuminate\Support\Facades\Route;

// This app is the Filament panel — there's no separate public site, so send visitors
// straight there instead of shipping (and requiring an npm build for) Laravel's default
// welcome page.
Route::get('/', fn () => redirect('/admin'));
