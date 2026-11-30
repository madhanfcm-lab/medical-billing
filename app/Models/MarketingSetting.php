<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One editable website setting (platform-level, no tenant scope). */
class MarketingSetting extends Model
{
    protected $guarded = ['id'];
}
