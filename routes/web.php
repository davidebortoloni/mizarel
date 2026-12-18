<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ScopeController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConnectController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MemoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/invite/{token}', [InviteController::class, 'show'])->middleware('throttle:30,1')->name('invite.show');
    Route::post('/invite/{token}', [InviteController::class, 'accept'])->middleware('throttle:20,1')->name('invite.accept');
});

// The language picked on the login page, before there is an account to save it in.
Route::post('/locale', [AccountController::class, 'guestLocale'])->middleware('throttle:30,1')->name('locale');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', HomeController::class)->name('home');
    Route::get('/search', SearchController::class)->name('search');
    Route::get('/activity', ActivityController::class)->name('activity');
    Route::get('/review', [ReviewController::class, 'index'])->name('review');
    Route::get('/map', MapController::class)->name('map');
    Route::post('/preview', PreviewController::class)->middleware('role:writer')->name('preview');

    // Memory
    Route::get('/entries', [MemoryController::class, 'index'])->name('memory.index');
    Route::middleware('role:writer')->group(function () {
        Route::get('/entries/new', [MemoryController::class, 'create'])->name('memory.create');
        Route::post('/entries', [MemoryController::class, 'store'])->name('memory.store');
        Route::get('/entries/{scope}/{name}/edit', [MemoryController::class, 'edit'])->name('memory.edit');
        Route::put('/entries/{scope}/{name}', [MemoryController::class, 'update'])->name('memory.update');
        Route::post('/entries/{scope}/{name}/archive', [MemoryController::class, 'archive'])->name('memory.archive');
        Route::post('/entries/{scope}/{name}/confirm', [ReviewController::class, 'confirm'])->name('memory.confirm');
    });
    Route::get('/entries/{scope}/{name}', [MemoryController::class, 'show'])->name('memory.show');

    // Documents
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::middleware('role:writer')->group(function () {
        Route::get('/documents/new', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{scope}/{slug}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
        Route::put('/documents/{scope}/{slug}', [DocumentController::class, 'update'])->name('documents.update');
        Route::post('/documents/{scope}/{slug}/archive', [DocumentController::class, 'archive'])->name('documents.archive');
    });
    Route::get('/documents/{scope}/{slug}/file', [DocumentController::class, 'download'])->name('documents.download');
    Route::get('/documents/{scope}/{slug}/rows', [DocumentController::class, 'rows'])->name('documents.rows');
    Route::get('/documents/{scope}/{slug}/view', [DocumentController::class, 'inline'])->name('documents.inline');
    Route::get('/documents/{scope}/{slug}', [DocumentController::class, 'show'])->name('documents.show');

    // Scopes: everyone sees them, whoever writes manages them (to reorganize the entries)
    Route::get('/scopes', [ScopeController::class, 'index'])->name('scopes');
    Route::middleware('role:writer')->group(function () {
        Route::post('/scopes', [ScopeController::class, 'store'])->name('scopes.store');
        Route::put('/scopes/{scope}', [ScopeController::class, 'update'])->name('scopes.update');
        Route::delete('/scopes/{scope}', [ScopeController::class, 'destroy'])->name('scopes.destroy');
    });

    // Projects and tasks
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects');
    Route::get('/projects/{key}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/tasks/{address}', [TaskController::class, 'show'])->name('tasks.show');
    Route::middleware('role:writer')->group(function () {
        Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::put('/projects/{key}', [ProjectController::class, 'update'])->name('projects.update');
        Route::post('/projects/{key}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
        Route::post('/projects/{key}/tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::put('/tasks/{address}', [TaskController::class, 'update'])->name('tasks.update');
        Route::post('/tasks/{address}/notes', [TaskController::class, 'note'])->name('tasks.note');
        Route::post('/tasks/{address}/archive', [TaskController::class, 'archive'])->name('tasks.archive');
    });

    // Connecting an agent, and your own account
    Route::get('/connect', [ConnectController::class, 'show'])->name('connect');
    Route::post('/connect/key', [ConnectController::class, 'token'])->name('connect.token');
    Route::delete('/connect/key', [ConnectController::class, 'revoke'])->name('connect.revoke');
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');
    Route::put('/account/locale', [AccountController::class, 'locale'])->name('account.locale');

    // Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings');
    });
    Route::middleware('role:admin')->post('/documents/{scope}/{slug}/nature', [DocumentController::class, 'nature'])->name('documents.nature');
});
