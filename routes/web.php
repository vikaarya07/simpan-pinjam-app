<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages/dashboard')->name('dashboard');

    Route::livewire('meeting', 'pages/meeting')->name('meeting');

    Route::livewire('customer', 'pages/customer/index')->name('customer.index');
    Route::livewire('customer/{customer}', 'pages/customer/show')->name('customer.show');

    Route::livewire('member', 'pages/member')->name('member');

    Route::livewire('loan', 'pages/loan')->name('loan');

    Route::livewire('saving', 'pages/saving')->name('saving');

    Route::livewire('payment', 'pages/payment/index')->name('payment.index');

    Route::livewire('payment/{meeting}', 'pages/payment/show')->name('payment.show');

    Route::livewire('payment/{payment}/detail', 'pages/payment/detail')->name('payment.detail');

    Route::livewire('report/monthly', 'pages/report/monthly')->name('report.monthly');
    Route::livewire('report/customer', 'pages/report/customer')->name('report.customer');
});

require __DIR__ . '/settings.php';
