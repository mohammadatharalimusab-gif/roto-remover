<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RotoController;
Route::get('/',[RotoController::class,'index']);
Route::get('/health',[RotoController::class,'health']);
Route::post('/process',[RotoController::class,'process']);
Route::get('/download/{id}/{name}',[RotoController::class,'download']);
