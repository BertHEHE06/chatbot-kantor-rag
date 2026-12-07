<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Salary extends Model
{
    protected $fillable = ['user_id','amount'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}


