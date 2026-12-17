<?php

use App\Http\Controllers\ScheduleCalendarController;
use App\Http\Controllers\VoyagerNotificationController;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return view('welcome');
});


Route::group(['prefix' => 'admin'], function () {
    Voyager::routes();
});

Route::get('admin/push-recipients/search', [VoyagerNotificationController::class, 'searchUsers'])
    ->middleware('admin.user')
    ->name('voyager.push-recipients.search');

Route::group(['prefix' => 'admin/schedule-calendar', 'middleware' => 'admin.user'], function () {
    Route::get('/', [ScheduleCalendarController::class, 'index'])->name('voyager.schedule-calendar');
    Route::get('/meta', [ScheduleCalendarController::class, 'meta'])->name('voyager.schedule-calendar.meta');
    Route::get('/events', [ScheduleCalendarController::class, 'events'])->name('voyager.schedule-calendar.events');
    Route::post('/', [ScheduleCalendarController::class, 'store'])->name('voyager.schedule-calendar.store');
    Route::put('/{schedule}', [ScheduleCalendarController::class, 'update'])->name('voyager.schedule-calendar.update');
    Route::delete('/{schedule}', [ScheduleCalendarController::class, 'destroy'])->name('voyager.schedule-calendar.destroy');
});

Route::delete('/admin/news-images/{id}', function($id) {
    $img = \App\Models\NewsImage::findOrFail($id);
    Storage::disk('public')->delete($img->path);
    $img->delete();
    return response()->json(['status' => 'ok']);
});