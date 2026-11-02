<?php

use Illuminate\Support\Facades\Route;

Route::get('/migrate', function () {
    return response()->json(['message' => 'Migrations work']);
});

Route::get('/hello', function () {
    return response()->json(['message' => 'Hello World']);
});