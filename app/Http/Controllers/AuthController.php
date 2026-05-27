<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

class AuthController extends Controller
{
    public function register(RegisterRequest $request){
        try {
        DB::beginTransaction();
        $user = new User();
        $user->name = $request->name;
        $user->email = $request->email;
        $user->password = Hash::make($request->password);
        $user->is_admin = false; // Never allow a user to make themselves admin during registration
        $user->id_proof_url = $request->id_proof_url ?? null;
        $user->save();
        DB::commit();

        // Send verification email
        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'User created successfully. Please check your email to verify your account.',
            'user'    => $user,
        ], 200);

    } catch (Throwable $e) {
        DB::rollback();
        return response()->json([
            'message' => 'Registration failed, please try again',
            'error'   => $e->getMessage(),
        ], 500);
    }
    }
    public function login(LoginRequest $request){
        $user = User::where('email', $request->email)->first();
        if(!$user || !Hash::check($request->password, $user->password)){
            return response()->json([
                'message'=>'Invalid credentials',
            ],401);
        }

        $message = 'successfully logged in';
        
        // Automatically resend verification email if not verified yet
        if (!$user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
            $message = 'Logged in successfully, but your email is not verified. A new verification link has been sent!';
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        return response()->json([
            'token'=>$token,
            'message'=> $message,
        ],200);
    }
    public function uploadIdProof(Request $request)
    {
        $request->validate([
            'id_proof' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        try {
            $user = User::find(Auth::id());
            if ($user->id_proof_url) {
                return response()->json([
                    'message' => 'ID proof already uploaded.',
                ], 400);
            }
            $path = $request->file('id_proof')->store('id_proofs', 'public');
            $user->id_proof_url = $path;
            $user->save();
            return response()->json([
                'message'      => 'ID proof uploaded successfully.',
                'id_proof_url' => asset('storage/' . $path),
            ], 200);
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
