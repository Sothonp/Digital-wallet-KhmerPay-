<?php

namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

class UserController extends Controller
{

    private function check($id){
            $admin = $this->getAuthUser();

            if(!$admin->is_admin){
                return response()->json([
                    'message'=> 'unauthorized access. Admin access only',
                ],403);
            }

            $user = User::find($id);
            if(!$user){
                return response()->json([
                    'message'=>'User not found',
                ],404);
            }

            if($user->is_admin){
                return response()->json([
                    'message'=>'cannot freeze an admin account',
                ],403);
            }
            return $user;
    }

    public function freeze($id){
        try{
            $user = $this->check($id);
            if ($user instanceof \Illuminate\Http\JsonResponse) {
            // Means check() failed → return error response immediately
            return $user;
            }
            if ($user->is_frozen) {
            return response()->json(['message' => 'Account is already frozen.'], 400);
            }

            $user->is_frozen = true;
            $user->save();
            return response()->json([
                'message'=>'Account freeze successfully',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email'=>$user->email,
                    'is_frozen'=>$user->is_frozen,
                ],
            ],200);
        // freeze logic
        }catch(\Throwable $e){
            return response()->json([
                'message'=> $e->getMessage(),
            ],500);
        }
    }

    public function unfreeze($id){
        try{
            $user = $this->check($id);
            if ($user instanceof \Illuminate\Http\JsonResponse) {
            // Means check() failed → return error response immediately
            return $user;
            }
            if (!$user->is_frozen) {
            return response()->json(['message' => 'Account is not frozen.'], 400);
            }

            $user->is_frozen = false;
            $user->save();
            return response()->json([
                'message'=>'Account unfrozen successfully',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email'=>$user->email,
                    'is_frozen'=>$user->is_frozen,
                ],
            ],200);
        // freeze logic
        }catch(\Throwable $e){
            return response()->json([
                'message'=> $e->getMessage(),
            ],500);
        }
    }
    public function delete($id){
        try{
            $user = $this->getAuthUser();
            if(!$user->is_admin){
                return response()->json([
                    'message'=> 'Unauthorized access. Admin access only!',
                ],403);
            }
            $user_target = User::find($id);
            if(!$user_target){
                return response()->json([
                    'message'=>'User not found',
                ],404);
            }
            if($user_target->is_admin){
                return response()->json([
                    'message'=>'cannot delete an admin account',
                ],403);
            }
            $user_target->delete();
            return response()->json([
                'message'=>' User ' . $user_target->name . ' account deleted successfully',
            ],200);
        }catch(\Throwable $e){
            return response()->json([
                'message'=> $e->getMessage()
            ],500);
        }

    }
    public function updateProfile(Request $request){
        $user = $this->getAuthUser();

        $validated = $request->validate([
            'name'     => 'sometimes|required|string|max:255',
            'email'    => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => 'sometimes|required|string|min:10|confirmed',
        ], [
            'email.unique'       => 'This email is already taken by another user.',
            'email.email'        => 'Please provide a valid email address.',
            'name.max'           => 'Name cannot exceed 255 characters.',
            'password.min'       => 'Password must be at least 10 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        try{
            DB::beginTransaction();
            if (isset($validated['name'])) {
                $user->name = $validated['name'];
            }
            if (isset($validated['email']) && $user->email !== $validated['email']) {
                $user->email = $validated['email'];
                $user->email_verified_at = null; // Require re-verification
                $user->sendEmailVerificationNotification();
            }
            if (isset($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }
            $user->save();
            DB::commit();
            return response()->json([
                'message' => 'User profile updated successfully.',
                'user'    => $user,
            ],200);
        }catch(\Throwable $e){
            DB::rollback();
            return response()->json([
                'message' => 'Profile update failed, please try again',
                'error'   => $e->getMessage(),
            ],500);
        }
    }
}