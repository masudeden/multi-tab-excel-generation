<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MemberBrowseController;
use App\Http\Controllers\MemberExportController;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});


Route::middleware(['throttle:60,1'])->group(function () {

    // View (DataTable + filters)
    Route::get('/members', [MemberBrowseController::class, 'index'])->name('members.index');

    // DataTables server-side JSON (pipeline friendly)
    Route::get('/members/data', [MemberBrowseController::class, 'data'])->name('members.data');

    // Upazila list (for selected district) – JSON
    Route::get('/members/upazilas', [MemberBrowseController::class, 'upazilas'])->name('members.upazilas');

    // Excel export flow
    Route::post('/exports/queue', [MemberExportController::class, 'queue'])->name('exports.queue'); // 👈 Missing ছিল
    Route::get('/exports/status', [MemberExportController::class, 'status'])->name('exports.status');
    Route::get('/exports/download/{file}', [MemberExportController::class, 'download'])->name('exports.download');
});




