<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One look at a page of the public website. */
class WebsiteVisit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['visited_at' => 'datetime', 'is_bot' => 'boolean', 'is_staff' => 'boolean'];
    }
}
