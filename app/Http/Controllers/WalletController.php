<?php

namespace App\Http\Controllers;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class WalletController extends Controller
{
    public function store(Request $request){
        $validated = $request->validate([
            'currency'=>'required|string|in:USD,KHR',
        ]);

    try{

        DB::beginTransaction();
        $userId = Auth::id();
        if (!$userId) {
            return response()->json([
                'message' => 'Unauthorized. Please provide a valid token.'
            ], 401);
        }

        $existingWallet = Wallet::where('user_id', $userId)
                                ->where('currency',$validated['currency'])
                                ->first();
        if($existingWallet){
            return response()->json([
                'message'=> 'you already have an active '. $validated['currency'] . ' wallet'
            ],409);
        }
        $wallet = new Wallet();
        $wallet->user_id = $userId;
        $wallet->currency = $validated['currency'];
        $wallet->balance = 0;
        $wallet->save();

        DB::commit();

        return response()->json([
            'message'=> 'Wallet created successfully',
            'data'=>[
                'id'=> $wallet->id,
                'currency'=> $wallet->currency,
                'balance'=> $wallet->balance,
                'status'=> $wallet->status,
            ]
        ],201);
    }catch(Throwable $e){
        DB::rollBack();
        Log::error($e->getMessage());
        return response()->json([
            'message'=>'something went wrong',
            'Error'=>$e->getMessage()
        ],500);
    }

    }
    public function index(Request $request){
        try{
            $userId = Auth::id();
            $user = User::find($userId);
            if(!$user){
                return response()->json([
                    'message'=>'Unauthorized or User not found.',
                ],404);
            }
            //Admin view
            if($user->is_admin){
                // join table and display user with it relation ID
                $users = User::with('wallets:id,user_id,currency,balance,status')->where('is_admin', false)->paginate(10);
                $data = [];
                foreach ($users as $u){
                    $data[] = [
                    'name'=> $u->name,
                    'email' => $u->email,
                    'wallets'=> $u->wallets,
                    ];
                }
                return response()->json([
                    'message' => 'Wallets retrieved successfully',
                    'users' => $data,
                ],200);
            }
            // regular person view
            $wallets = Wallet::where('user_id', $userId)
                                ->select('currency', 'balance', 'status')
                                ->get();
            if($wallets->isEmpty()){
                return response()->json([
                'message' => 'Please register your KHR or USD wallet first',
            ],200);
            }
            return response()->json([
                'message' => 'Wallets retrieved successfully',
                'name'=> $user->name,
                'email' => $user->email,
                'wallets'=> $wallets,

            ],200);
        }catch(\Throwable $e){
            return response()->json([
                'message'=>'something went wrong',
                'error'=> $e->getMessage()
            ],500);
        }
    }
}
