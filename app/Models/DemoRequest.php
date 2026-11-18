<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A request for a demo from the product website. Platform-level: it belongs to no clinic, so it has no tenant scope. */
class DemoRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['branches' => 'integer', 'notified_at' => 'datetime'];
    }
}
