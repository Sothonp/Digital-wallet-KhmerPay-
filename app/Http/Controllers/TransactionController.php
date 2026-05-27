<?php

namespace App\Http\Controllers;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\WithdrawalRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class TransactionController extends Controller
{
    public function deposit(DepositRequest $request)
    {
    try{
        $user = $this->getAuthUser();
        if (!$user->hasVerifiedEmail()) {
            return response()->json([
            'message' => 'Please verify your email before making transactions.',
            ], 403);
        }
        if($user->is_frozen){
            throw new \Exception("User account is frozen");
        }
        DB::beginTransaction();
        $wallet = Wallet::where('user_id',$user->id)->where('currency',$request->currency)->lockForUpdate()->first();
        if(!$wallet){
            throw new \Exception("Wallet not found for this currency.");
        }
        $wallet->balance += $request->amount;
        $transaction = Transaction::create([
                'sender_user_id' => $user->id, // null because it's a deposit from outside
                'receiver_user_id' => $user->id,
                'amount' => $request->amount,
                'type'=>'deposit',
                'currency' => $request->currency,
                'status' => 'completed'

        ]);
        $wallet->save();
        DB::commit();
        return response()->json([
            "message"=>"deposit successfull",
            "data"=> "New balance : " .$wallet->balance,
            "transaction"=>$transaction,
        ],200);
        }catch(Throwable $e){
            DB::rollback();
            return response()->json([
                "Error"=> $e->getMessage(),
            ],500);
        };
    }
    public function withdrawal(WithdrawalRequest $request)
    {
        try{
            $user = $this->getAuthUser();
            if (!$user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Please verify your email before making transactions.',
                ], 403);
                }
            if($user->is_frozen){
            throw new \Exception("User account is frozen");
            }
            DB::beginTransaction();
            $wallet = Wallet::where("user_id",$user->id)->where('currency',$request->currency)->lockForUpdate()->first();
            if(!$wallet){
                DB::rollback();
                return response()->json([
                    'message'=>'Wallet not found',
                ],400 );
            }
            if($wallet->balance < $request->amount){
                DB::rollback();
                return response()->json([
                    'message'=>'Insufficient funds. You cannot withdraw more than your balance.',
                    'Balance' => $wallet->balance,
                ],400 );
            }
            $wallet->balance -= $request->amount;
            $transaction = Transaction::create([
                    'sender_user_id' => $user->id,
                    'receiver_user_id' => $user->id, // null because it's a withdrawal to outside
                    'amount' => $request->amount,
                    'type'=> 'withdrawal',
                    'currency' => $request->currency,
                    'status' => 'completed'
            ]);
            $wallet->save();
            DB::commit();
            return response()->json([
                "message"=>"withdrawal successfull",
                "data"=> "New balance : " .$wallet->balance,
                "transaction"=>$transaction,
            ],200);
        }catch(Throwable $e){
            DB::rollback();
            return response()->json([
                "Error"=> $e->getMessage(),
            ],500);
        }
    }
    public function history()
    {
        $user = $this->getAuthUser();
        $users = User::with('wallets:user_id,currency,balance,status')->where('is_admin', false)->paginate(10);
        if($user->is_admin){
            $data = [];
            $userIds = $users->pluck('id');
            $allTransactions = Transaction::whereIn('sender_user_id', $userIds)->get()->groupBy('sender_user_id');
            foreach($users as $u){
                if($u->is_admin) continue;
                $transaction = $allTransactions->get($u->id, collect());
                $data[]=[
                        "name"=> $u->name,
                        'transaction' => $transaction->map(fn($t)=>[
                        "account"=>$t->currency,
                        "type" => $t->type,
                        "Time"=>$t->updated_at,
                        "amount"=> $t->amount,
                        ]),
                    ];
            }
            return response()->json([
                "message" =>"retrieve transaction sucessfully",
                "Transaction" => $data,
            ],200);
        }
        $transactions = Transaction::where('sender_user_id', $user->id)
                                    ->orWhere('receiver_user_id', $user->id)
                                    ->get();
        return response()->json([
        'message'      => 'Transactions retrieved successfully',
        'transactions' => $transactions->map(fn($t) => [
            'account' => $t->currency,
            'type'    => $t->type,
            'time'    => $t->updated_at,
            'amount'  => $t->amount,
            'status'  => $t->status,
        ]),
        ],200);
    }
    public function transfer(Request $request,$id)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1.00',
            'currency' => 'required|string|in:USD,KHR',
        ]);

        try{
            $user = $this->getAuthUser();
            if ($user->id == $id) {
                return response()->json(['message' => 'You cannot transfer money to yourself.'], 400);
            }
            if (!$user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Please verify your email before making transactions.',
                ], 403);
            }
            if ($user->is_frozen) {
                return response()->json(['message' => 'Your account is frozen.'], 403);
            }

            DB::beginTransaction();
            $receiver = User::find($id);
            if(!$receiver){
                DB::rollBack();
                return response()->json([
                    'message'=>'User not found',
                ],404);
            }
            $wallet_sender = Wallet::where('user_id',$user->id)
                    ->where('currency', $validated['currency'])
                    ->lockForUpdate()
                    ->first();
            if(!$wallet_sender){
                DB::rollBack();
                return response()->json([
                    'message'=>'Wallet not found',
                ],404);
            }
            if($wallet_sender->balance < $validated['amount']){
                DB::rollBack();
                return response()->json([
                    'message'=>'Insufficient funds. You cannot transfer more than your balance.',
                    'Balance' => $wallet_sender->balance,
                ],400 );
            }
            $wallet_receiver= Wallet::where('user_id', $receiver->id)
                    ->where('currency', $validated['currency'])
                    ->lockForUpdate()
                    ->first();
            if (!$wallet_receiver) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Receiver does not have a ' . $validated['currency'] . ' wallet.',
                ], 404);
            }
            $wallet_sender->balance -= $validated['amount'];
            $wallet_sender->save();
            $wallet_receiver->balance += $validated['amount'];
            $wallet_receiver->save();
            $transaction = Transaction::create([
                    'sender_user_id' => $user->id, // null because it's a deposit from outside
                    'receiver_user_id' => $receiver->id,
                    'amount' => $validated['amount'],
                    'type'=>'transfer',
                    'currency' => $validated['currency'],
                    'status' => 'completed'
            ]);
            DB::commit();
            return response()->json([
                'message'=> 'Transfer successfully',
                'Transaction'=> $transaction,
            ],200);

        }catch(Throwable $e){
            DB::rollback();
            return response()->json([
                'message'=> $e->getMessage(),
            ],500);
        }
    }
}