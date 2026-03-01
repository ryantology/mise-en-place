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
Route::delete('printers/{printAgent}', [PrinterController::class, 'destroy'])->name('printers.destroy');
Route::patch('printers/{printAgent}/default', [PrinterController::class, 'setDefault'])->name('printers.setDefault');
Route::post('printers/{printAgent}/test-print', [PrinterController::class, 'testPrint'])->name('printers.testPrint');
