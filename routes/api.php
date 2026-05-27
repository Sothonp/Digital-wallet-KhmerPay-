<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WalletController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Wallet
    Route::post('/wallets', [WalletController::class, 'store']);
    Route::get('/wallets', [WalletController::class, 'index']);
    // Transaction
    Route::post('/deposits', [TransactionController::class, 'deposit']);
    Route::post('/withdrawal', [TransactionController::class, 'withdrawal']);
    Route::get('/history', [TransactionController::class, 'history']);
    Route::post('transaction/{id}/transfer', [TransactionController::class, 'transfer']);
    // User
    Route::post('users/{id}/freeze', [UserController::class, 'freeze']);
    Route::post('users/{id}/unfreeze', [UserController::class, 'unfreeze']);
    Route::delete('users/{id}', [UserController::class, 'delete']);
    Route::put('/profile', [UserController::class, 'updateProfile']);
    // ID upload
    Route::post('/upload-id-proof', [AuthController::class, 'uploadIdProof']);
    // Resend verification
    Route::post('/email/resend', function (Request $request) {
        $request->user()->sendEmailVerificationNotification();
        return response()->json(['message' => 'Verification link sent.'], 200);
    })->middleware('throttle:6,1');
});

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Email verification
Route::get('/email/verify', function () {
    return response()->json(['message' => 'Please verify your email address first.'], 403);
})->name('verification.notice');

Route::get('/email/verify/{id}/{hash}', function (Request $request, $id, $hash) {
    $user = \App\Models\User::findOrFail($id);
    if (!hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
        return response()->json(['message' => 'Invalid verification link.'], 403);
    }
    if ($user->hasVerifiedEmail()) {
        return response()->json(['message' => 'Email already verified.'], 200);
    }
    $user->markEmailAsVerified();
    return response()->json(['message' => 'Email verified successfully.'], 200);
})->middleware('signed')->name('verification.verify');