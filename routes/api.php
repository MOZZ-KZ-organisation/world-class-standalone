<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\LockerPriceDocumentController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UserProfileController;

// Ограничение по IP — защита от рассылки SMS на чужие номера (лимит по каждому номеру — в PhoneVerificationService).
Route::middleware('throttle:10,1')->group(function () {
    Route::post('login/send-code', [AuthController::class, 'sendLoginCode']);
    Route::post('register/send-code', [AuthController::class, 'sendRegisterCode']);
});
Route::post('auth/verify', [AuthController::class, 'verifyCode'])->middleware('throttle:20,1');

Route::get('/gyms', [GymController::class, 'gymList']);
Route::get('/memberships', [MembershipController::class, 'index']);
Route::get('/memberships/detail', [MembershipController::class, 'detail']);

Route::middleware('auth:sanctum')->group(function () {
	Route::get('/user/profile', [AuthController::class, 'profile']);
    Route::put('/user/profile', [UserProfileController::class, 'update']);
    Route::post('/user/profile/photo', [UserProfileController::class, 'uploadPhoto']);
    Route::post('/change-email', [AuthController::class, 'changeEmail']);
    Route::post('/change-club', [AuthController::class, 'changeClub']);
    Route::post('/device-tokens', [DeviceTokenController::class, 'store']);
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);
    Route::get('/me/locker-price-document', [LockerPriceDocumentController::class, 'myClubDocument']);
    Route::get('/my-membership', [MembershipController::class, 'currentMembership']);
    Route::get('/my-memberships', [MembershipController::class, 'myMemberships']);
    Route::post('/membership/freeze', [MembershipController::class, 'freeze']);
    Route::post('/schedules/{schedule}/book', [ScheduleController::class, 'book']);
    Route::delete('/schedules/{schedule}/book', [ScheduleController::class, 'cancelBooking']);
    Route::post('/instructors/{instructor}/favorite', [InstructorController::class, 'toggleFavorite']);
    Route::post('/schedules/{schedule}/favorite', [ScheduleController::class, 'toggleFavorite']);
});

Route::get('/news', [NewsController::class, 'index']);
Route::get('/news/{news}', [NewsController::class, 'show']);

Route::get('/notifications', [NotificationController::class, 'index']);

Route::get('/instructors', [InstructorController::class, 'index']);
Route::get('/instructors/{instructor}', [InstructorController::class, 'show']);
Route::get('/instructors/{instructor}/schedule', [InstructorController::class, 'schedule']);

Route::get('/schedules', [ScheduleController::class, 'index']);
Route::get('/schedules/{schedule}', [ScheduleController::class, 'show']);