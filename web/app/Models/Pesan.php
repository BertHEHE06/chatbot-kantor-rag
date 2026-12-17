<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pesan extends Model
{
    protected $table = 'pesan';

    protected $fillable = ['user_id', 'pertanyaan', 'jawaban', 'jenis', 'sumber', 'tabel', 'filter'];

    protected function casts(): array
    {
        return ['sumber' => 'array', 'tabel' => 'array', 'filter' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}