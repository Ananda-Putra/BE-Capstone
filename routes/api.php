<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventRegistrationController;
use App\Http\Controllers\Api\JuaraController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\GalleryController;
use App\Http\Controllers\Api\Admin\GalleryController as AdminGalleryController;
use App\Http\Controllers\Api\Admin\BookController as AdminBookController;
use App\Http\Controllers\Api\Admin\CertificateController as AdminCertificateController;
use App\Http\Controllers\Api\Admin\CertificateTemplateController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\EventController as AdminEventController;
use App\Http\Controllers\Api\Admin\NilaiController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\RegistrationController as AdminRegistrationController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Admin\SubjectController;
use App\Http\Controllers\Api\OtpController;
use App\Http\Controllers\Api\ForgotPasswordController;
use Illuminate\Support\Facades\Route;

//Guest
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

Route::post('/forgot-password/send-otp', [ForgotPasswordController::class, 'sendOtp']);
Route::post('/forgot-password/reset', [ForgotPasswordController::class, 'resetPassword']);

Route::get('/events',              [EventController::class, 'index']);
Route::get('/events/{event:slug}', [EventController::class, 'show']);

Route::get('/books',             [BookController::class, 'index']);
Route::get('/books/{book:slug}', [BookController::class, 'show']);

Route::get('/juara', [JuaraController::class, 'index']);
Route::get('/galleries', [GalleryController::class, 'index']);

//Guest
Route::post('/otp/send', [OtpController::class, 'send'])->middleware('throttle:5,1');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// Webhook Midtrans (publik, diamankan lewat signature_key)
Route::post('/midtrans/notification', MidtransWebhookController::class);

//User Login
Route::middleware('auth:sanctum')->group(function () {

    // Akun
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [AuthController::class, 'me']);
    Route::post('/me/email-otp', [AuthController::class, 'sendEmailOtp']);
    Route::put('/me',      [AuthController::class, 'updateProfile']);

    // Alamat
    Route::apiResource('addresses', AddressController::class)->except('show');
    Route::patch('/addresses/{address}/default', [AddressController::class, 'setDefault']);

    // Pendaftaran event
    Route::post('/events/{event:slug}/register',            [EventRegistrationController::class, 'store']);
    Route::get('/registrations',                            [EventRegistrationController::class, 'index']);
    Route::get('/registrations/{registration}',             [EventRegistrationController::class, 'show']);
    Route::post('/registrations/{registration}/pay',        [PaymentController::class, 'payRegistration']);
    Route::get('/registrations/{registration}/certificate', [CertificateController::class, 'download']);

    // Keranjang
    Route::get('/cart',               [CartController::class, 'index']);
    Route::post('/cart',              [CartController::class, 'store']);
    Route::patch('/cart/{cartItem}',  [CartController::class, 'update']);
    Route::delete('/cart/{cartItem}', [CartController::class, 'destroy']);

    // Checkout & pesanan
    Route::post('/checkout',                [OrderController::class, 'store']);
    Route::get('/orders',                   [OrderController::class, 'index']);
    Route::get('/orders/{order}',           [OrderController::class, 'show']);
    Route::post('/orders/{order}/pay',      [PaymentController::class, 'payOrder']);
    Route::post('/orders/{order}/cancel',   [OrderController::class, 'cancel']);
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete']);

    Route::post('/registrations/{registration}/sync-payment', [PaymentController::class, 'syncRegistration']);
    Route::post('/orders/{order}/sync-payment', [PaymentController::class, 'syncOrder']);
});

//Admin
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {

    Route::get('/dashboard', DashboardController::class);

    // Event
    Route::apiResource('events', AdminEventController::class);
    Route::get('/events/{event}/registrations', [AdminRegistrationController::class, 'index']);

    // Nilai & ranking
    Route::get('/events/{event}/nilai',    [NilaiController::class, 'index']);
    Route::post('/events/{event}/nilai',   [NilaiController::class, 'store']);
    Route::post('/events/{event}/ranking', [NilaiController::class, 'hitungRanking']);

    // Sertifikat
    Route::get('/events/{event}/subjects/{subject}/certificate-template',  [CertificateTemplateController::class, 'show']);
    Route::post('/events/{event}/subjects/{subject}/certificate-template', [CertificateTemplateController::class, 'store']);
    Route::get('/events/{event}/subjects/{subject}/certificates', [AdminCertificateController::class, 'index']);
    Route::post('/events/{event}/subjects/{subject}/certificates/generate', [AdminCertificateController::class, 'generate']);

    // Buku
    Route::apiResource('books', AdminBookController::class);

    // Pesanan
    Route::get('/orders',                [AdminOrderController::class, 'index']);
    Route::get('/orders/{order}',        [AdminOrderController::class, 'show']);
    Route::patch('/orders/{order}/ship', [AdminOrderController::class, 'ship']);

    // Mata pelajaran
    Route::get('/events/{event}/subjects',  [SubjectController::class, 'index']);
    Route::post('/events/{event}/subjects', [SubjectController::class, 'store']);
    Route::put('/subjects/{subject}',       [SubjectController::class, 'update']);
    Route::delete('/subjects/{subject}',    [SubjectController::class, 'destroy']);

    // Transaksi
    Route::get('/payments',           [PaymentController::class, 'index']);
    Route::get('/payments/{payment}', [PaymentController::class, 'show']);

    // Pengguna
    Route::get('/users',               [AdminUserController::class, 'index']);
    Route::get('/users/{user}',        [AdminUserController::class, 'show']);
    Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole']);
    Route::delete('/users/{user}',     [AdminUserController::class, 'destroy']);
    Route::apiResource('galleries', AdminGalleryController::class)->only(['index', 'store', 'destroy']);
});
