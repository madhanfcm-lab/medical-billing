<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a visitor sent through the website. Platform-level and never public. */
class SiteEnquiry extends Model
{
    protected $table = 'marketing_enquiries';

    protected $guarded = ['id'];

    public const TYPES = [
        'general' => 'General enquiry', 'contact_sales' => 'Contact sales', 'demo_request' => 'Demo request',
        'pricing_enquiry' => 'Pricing enquiry', 'product_enquiry' => 'Product enquiry',
    ];

    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'converted' => 'Converted', 'closed' => 'Closed'];

    protected function casts(): array
    {
        return ['branches' => 'integer', 'notified_at' => 'datetime', 'follow_up_on' => 'date'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(SiteEnquiryEvent::class, 'enquiry_id')->orderByDesc('id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
