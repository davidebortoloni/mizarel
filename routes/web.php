<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ScopeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConnectController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MemoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/invito/{token}', [InviteController::class, 'show'])->name('invite.show');
    Route::post('/invito/{token}', [InviteController::class, 'accept'])->middleware('throttle:20,1')->name('invite.accept');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', HomeController::class)->name('home');
    Route::get('/cerca', SearchController::class)->name('search');
    Route::get('/attivita', ActivityController::class)->name('activity');
    Route::get('/da-rivedere', [ReviewController::class, 'index'])->name('review');
    Route::get('/mappa', MapController::class)->name('map');
    Route::post('/anteprima', PreviewController::class)->middleware('role:writer')->name('preview');

    // Memory
    Route::get('/voci', [MemoryController::class, 'index'])->name('memory.index');
    Route::middleware('role:writer')->group(function () {
        Route::get('/voci/nuova', [MemoryController::class, 'create'])->name('memory.create');
        Route::post('/voci', [MemoryController::class, 'store'])->name('memory.store');
        Route::get('/voci/{scope}/{name}/modifica', [MemoryController::class, 'edit'])->name('memory.edit');
        Route::put('/voci/{scope}/{name}', [MemoryController::class, 'update'])->name('memory.update');
        Route::post('/voci/{scope}/{name}/archivio', [MemoryController::class, 'archive'])->name('memory.archive');
        Route::post('/voci/{scope}/{name}/confermata', [ReviewController::class, 'confirm'])->name('memory.confirm');
    });
    Route::get('/voci/{scope}/{name}', [MemoryController::class, 'show'])->name('memory.show');

    // Documents
    Route::get('/documenti', [DocumentController::class, 'index'])->name('documents.index');
    Route::middleware('role:writer')->group(function () {
        Route::get('/documenti/nuovo', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('/documenti', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documenti/{scope}/{slug}/modifica', [DocumentController::class, 'edit'])->name('documents.edit');
        Route::put('/documenti/{scope}/{slug}', [DocumentController::class, 'update'])->name('documents.update');
        Route::post('/documenti/{scope}/{slug}/archivio', [DocumentController::class, 'archive'])->name('documents.archive');
    });
    Route::get('/documenti/{scope}/{slug}/file', [DocumentController::class, 'download'])->name('documents.download');
    Route::get('/documenti/{scope}/{slug}/righe', [DocumentController::class, 'rows'])->name('documents.rows');
    Route::get('/documenti/{scope}/{slug}/vedi', [DocumentController::class, 'inline'])->name('documents.inline');
    Route::get('/documenti/{scope}/{slug}', [DocumentController::class, 'show'])->name('documents.show');

    // Scopes: everyone sees them, whoever writes manages them (to reorganize the entries)
    Route::get('/ambiti', [ScopeController::class, 'index'])->name('scopes');
    Route::middleware('role:writer')->group(function () {
        Route::post('/ambiti', [ScopeController::class, 'store'])->name('scopes.store');
        Route::put('/ambiti/{scope}', [ScopeController::class, 'update'])->name('scopes.update');
        Route::delete('/ambiti/{scope}', [ScopeController::class, 'destroy'])->name('scopes.destroy');
    });

    // Connecting an agent, and your own account
    Route::get('/collega', [ConnectController::class, 'show'])->name('connect');
    Route::post('/collega/chiave', [ConnectController::class, 'token'])->name('connect.token');
    Route::delete('/collega/chiave', [ConnectController::class, 'revoke'])->name('connect.revoke');
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');

    // Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/utenti', [UserController::class, 'index'])->name('users');
        Route::post('/utenti', [UserController::class, 'store'])->name('users.store');
        Route::put('/utenti/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/utenti/{user}/invito', [UserController::class, 'invite'])->name('users.invite');
    });
    Route::middleware('role:admin')->post('/documenti/{scope}/{slug}/natura', [DocumentController::class, 'nature'])->name('documents.nature');
});
