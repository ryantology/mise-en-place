<?php

use App\Http\Controllers\PrinterController;
use App\Http\Controllers\RecipeController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home');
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
Route::post('printers/{printer}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');
