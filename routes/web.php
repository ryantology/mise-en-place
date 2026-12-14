<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\InviteController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\RecipeArchiveController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\RelaySetupController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsurePasskeyRegistrationAllowed;
use App\Models\Printer;
use App\Models\Recipe;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('login', [SessionController::class, 'create'])
    ->middleware('guest')
    ->name('login');

Route::get('invites/{token}', [InviteController::class, 'accept'])
    ->middleware('throttle:invites')
    ->name('invites.accept');

Route::post('invites/{token}', [InviteController::class, 'switchAccount'])
    ->middleware('throttle:invites')
    ->name('invites.switch');

Route::post('relay-setup/{code}', RelaySetupController::class)
    ->middleware('throttle:relay-setup')
    ->name('relay-setup.redeem');

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('setup-passkey', [InviteController::class, 'setup'])
        ->middleware(EnsurePasskeyRegistrationAllowed::class)
        ->name('passkey.setup');
});

Route::middleware(['auth', 'passkey.setup'])->group(function () {
    Route::get('/', function () {
        return Inertia::render('Home', [
            'recentRecipes' => Recipe::query()
                ->select('id', 'title', 'created_at')
                ->latest()
                ->take(5)
                ->get(),
            'recipeCount' => Recipe::count(),
            'printerCount' => Printer::count(),
        ]);
    });

    Route::middleware('can:admin')->group(function () {
        Route::get('recipes/export', [RecipeArchiveController::class, 'export'])->name('recipes.export');
        Route::post('recipes/import', [RecipeArchiveController::class, 'import'])->name('recipes.import');
    });

    Route::resource('recipes', RecipeController::class)->only([
        'index', 'create', 'store', 'show', 'destroy',
    ]);

    Route::post('recipes/{recipe}/reparse', [RecipeController::class, 'reparse'])
        ->name('recipes.reparse');

    Route::post('recipes/{recipe}/print', [RecipeController::class, 'print'])
        ->name('recipes.print');

    Route::get('printers', [PrinterController::class, 'index'])->name('printers.index');
    Route::post('printers', [PrinterController::class, 'store'])->name('printers.store');
    Route::put('printers/{printer}', [PrinterController::class, 'update'])->name('printers.update');
    Route::delete('printers/{printer}', [PrinterController::class, 'destroy'])->name('printers.destroy');
    Route::patch('printers/{printer}/default', [PrinterController::class, 'setDefault'])->name('printers.setDefault');
    Route::get('printers/{printer}/status', [PrinterController::class, 'status'])->name('printers.status');
    Route::post('printers/{printer}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');

    Route::get('account', [AccountController::class, 'index'])->name('account.index');

    Route::middleware('can:admin')->group(function () {
        Route::post('printers/{printer}/setup-link', [PrinterController::class, 'setupLink'])->name('printers.setupLink');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::post('users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});
