<?php

/*
| Paisa Pilot API, contract 1.0.0 (finance-manager/docs/paisa-integration/03-api-contract.md). No session, no cookie, no
| clinic middleware: its own gate and its own bearer tokens.
*/

use App\PaisaPilot\Http\AccountController;
use App\PaisaPilot\Http\AuthController;
use App\PaisaPilot\Http\Authenticate;
use App\PaisaPilot\Http\ExpenseController;
use App\PaisaPilot\Http\Gate;
use App\PaisaPilot\Http\HouseholdController;
use App\PaisaPilot\Http\ImportController;
use App\PaisaPilot\Http\InvitationController;
use App\PaisaPilot\Http\NotificationController;
use App\PaisaPilot\Http\ReceiptController;
use App\PaisaPilot\Http\SyncController;
use Illuminate\Support\Facades\Route;

Route::middleware(Gate::class)->group(function () {
    Route::get('config', [AuthController::class, 'config'])->name('config');
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/recover', [AuthController::class, 'recover']);

    Route::middleware(Authenticate::class)->group(function () {
        Route::post('auth/logout', [AccountController::class, 'logout']);
        Route::post('auth/logout-all', [AccountController::class, 'logoutAll']);
        Route::post('auth/recovery-codes', [AccountController::class, 'recoveryCodes']);
        Route::put('auth/password', [AccountController::class, 'password']);
        Route::get('me', [AccountController::class, 'me']);
        Route::patch('me', [AccountController::class, 'update']);
        Route::delete('me', [AccountController::class, 'destroy']);
        Route::get('devices', [AccountController::class, 'devices']);
        Route::delete('devices/{id}', [AccountController::class, 'revokeDevice'])->whereNumber('id');

        Route::get('sync/changes', [SyncController::class, 'changes']);
        Route::post('sync/mutations', [SyncController::class, 'mutations']);
        Route::get('sync/export', [SyncController::class, 'export']);
        Route::delete('sync/data', [SyncController::class, 'destroy']);

        Route::post('sync/imports', [ImportController::class, 'start']);
        Route::put('sync/imports/{id}/chunks/{n}', [ImportController::class, 'chunk'])->whereUuid('id')->whereNumber('n');
        Route::post('sync/imports/{id}/commit', [ImportController::class, 'commit'])->whereUuid('id');
        Route::delete('sync/imports/{id}', [ImportController::class, 'abandon'])->whereUuid('id');

        Route::post('users/search', [HouseholdController::class, 'search']);
        Route::get('households', [HouseholdController::class, 'index']);
        Route::post('households', [HouseholdController::class, 'store']);
        Route::prefix('households/{h}')->whereUuid('h')->group(function () {
            Route::patch('/', [HouseholdController::class, 'update']);
            Route::delete('/', [HouseholdController::class, 'destroy']);
            Route::patch('members/{u}', [HouseholdController::class, 'role'])->whereNumber('u');
            Route::delete('members/{u}', [HouseholdController::class, 'removeMember'])->whereNumber('u');
            Route::post('invitations', [InvitationController::class, 'store']);
            Route::get('invitations', [InvitationController::class, 'index']);
            Route::delete('invitations/{id}', [InvitationController::class, 'cancel'])->whereUuid('id');
            Route::get('changes', [HouseholdController::class, 'changes']);
            Route::put('expenses/{id}', [ExpenseController::class, 'put'])->where('id', '[a-f0-9]{64}');
            Route::delete('expenses/{id}', [ExpenseController::class, 'remove'])->where('id', '[a-f0-9]{64}');
            Route::put('budgets/{id}', [ExpenseController::class, 'putBudget'])->where('id', '[A-Za-z0-9._-]+');
            Route::delete('budgets/{id}', [ExpenseController::class, 'removeBudget'])->where('id', '[A-Za-z0-9._-]+');
        });
        Route::get('invitations', [InvitationController::class, 'received']);
        Route::post('invitations/{id}/accept', [InvitationController::class, 'accept'])->whereUuid('id');
        Route::post('invitations/{id}/decline', [InvitationController::class, 'decline'])->whereUuid('id');
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'read']);

        // GET also answers HEAD ("does the server have it").
        Route::get('receipts/{sha}', [ReceiptController::class, 'show'])->where('sha', '[a-f0-9]{64}');
        Route::put('receipts/{sha}', [ReceiptController::class, 'store'])->where('sha', '[a-f0-9]{64}');
    });

    // Anything else under /api/pp answers in this API's own error shape.
    Route::any('{any?}', [AuthController::class, 'notFound'])->where('any', '.*');
});
