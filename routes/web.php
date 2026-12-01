<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/docs');

// Interactive API documentation (Swagger UI reading public/openapi.yaml)
Route::view('/docs', 'docs');
