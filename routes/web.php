<?php

use App\Http\Controllers\PrivateFileController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::livewire('dashboard', 'pages::employee.home')->name('dashboard');

    Route::get('files/attendance/{attendance}/{side}', [PrivateFileController::class, 'attendanceSelfie'])
        ->whereIn('side', ['in', 'out'])
        ->name('attendance.selfie');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
