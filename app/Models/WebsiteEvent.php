<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A tap on a call, WhatsApp or directions button. */
class WebsiteEvent extends Model
{
    public $timestamps = false;

    public const TYPES = ['call' => 'Calls', 'whatsapp' => 'WhatsApp', 'directions' => 'Directions', 'email' => 'E-mails'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
