<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:hr,owner'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('employees', 'pages::admin.employees.index')->name('employees.index');
    Route::livewire('employees/create', 'pages::admin.employees.form')->name('employees.create');
    Route::livewire('employees/{employee}/edit', 'pages::admin.employees.form')->name('employees.edit');
    Route::livewire('employees/{employee}/schedule', 'pages::admin.employees.schedule')->name('employees.schedule');

    Route::livewire('settings/divisions', 'pages::admin.settings.divisions')->name('settings.divisions');
    Route::livewire('settings/locations', 'pages::admin.settings.locations')->name('settings.locations');
    Route::livewire('settings/shifts', 'pages::admin.settings.shifts')->name('settings.shifts');
    Route::livewire('settings/holidays', 'pages::admin.settings.holidays')->name('settings.holidays');
});
