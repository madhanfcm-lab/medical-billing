<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An indicative pricing plan shown on the website. It is not a real subscription plan. */
class MarketingPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'highlight' => 'boolean', 'published' => 'boolean', 'demo_amount' => 'integer'];
    }
}
