<?php

use App\Http\Controllers\Desk;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [Desk::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->controller(Desk::class)->group(function () {
    Route::post('/logout', 'logout');
    Route::get('/', 'index')->name('home');
    Route::get('/csv', 'csv');
    Route::get('/new', 'create');
    Route::post('/projects', 'store');
    Route::get('/projects/{project}', 'edit')->whereNumber('project');
    Route::put('/projects/{project}', 'update')->whereNumber('project');
    Route::get('/projects/{project}/{kind}', 'paper')
        ->whereNumber('project')
        ->whereIn('kind', ['quote', 'invoice']);
});
