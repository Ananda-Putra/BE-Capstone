<?php

use Illuminate\Support\Facades\Route;

Route::view('/docs', 'swagger');

Route::get('/', function () {
    return view('welcome');
});
