<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $fillable = ['sale_date', 'product', 'quantity', 'unit_price', 'total', 'team', 'user_id'];

    protected function casts(): array
    {
        return ['sale_date' => 'date:Y-m-d'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}