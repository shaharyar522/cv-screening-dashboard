<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CvFileController;
use App\Http\Controllers\UploadController;
use App\Livewire;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('login', 'auth.login')->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::view('forgot-password', 'auth.forgot')->name('password.request');
    Route::post('forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:6,1')->name('password.email');
    Route::get('reset-password/{token}', fn (string $token) => view('auth.reset', ['token' => $token, 'email' => request('email')]))->name('password.reset');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::view('account', 'auth.account')->name('account');
    Route::post('account', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');
    Route::get('help/{language}', fn (string $language) => response()->file(base_path($language === 'english' ? 'docs/User Guide - English.html' : 'docs/User Guide - Roman Urdu.html')))
        ->whereIn('language', ['english', 'roman-urdu'])->name('help');

    Route::middleware('can:view cvs')->group(function () {
        Route::get('/', Livewire\Dashboard::class)->name('dashboard');
        Route::get('search', Livewire\SearchPage::class)->name('search');
        Route::get('candidates', Livewire\Candidates::class)->name('candidates');
        Route::get('candidates/{candidate}', Livewire\CandidateProfile::class)->name('candidate')->whereNumber('candidate');
        Route::get('jobs', Livewire\Jobs::class)->name('jobs');
        Route::get('jobs/{jobOpening}', Livewire\JobBoard::class)->name('job')->whereNumber('jobOpening');
        Route::get('review', Livewire\NeedsReview::class)->name('review');

        Route::get('cv/{cvFile}/file', [CvFileController::class, 'inline'])->name('cv.file');
        Route::get('cv/{cvFile}/page/{page}', [CvFileController::class, 'page'])->name('cv.page')->whereNumber('page');
        Route::get('cv/{cvFile}/download', [CvFileController::class, 'download'])->name('cv.download');
        Route::get('exports/{export}', [CvFileController::class, 'export'])->name('export');
    });

    Route::middleware('can:upload cvs')->group(function () {
        Route::get('upload', Livewire\Upload::class)->name('upload');
        Route::get('imports/{batch}', Livewire\ImportReport::class)->name('import')->whereNumber('batch');
        Route::post('uploads/chunk', [UploadController::class, 'chunk'])->name('uploads.chunk');
    });

    Route::get('settings', Livewire\Settings::class)->middleware('can:manage settings')->name('settings');
});
