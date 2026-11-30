<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingFaq extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }
}
