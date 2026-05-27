<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'sender_user_id', 'receiver_user_id', 'amount','type', 'currency', 'status'
    ];
    public function sender()
{
    return $this->belongsTo(User::class, 'sender_user_id');
}

public function receiver()
{
    return $this->belongsTo(User::class, 'receiver_user_id');
}
}
