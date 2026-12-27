<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectoryReport extends Model
{
    public const OPEN = 'open';
    public const DISMISSED = 'dismissed';
    public const ACTIONED = 'actioned';

    protected $fillable = ['storefront_id', 'reason', 'details', 'reporter_hash', 'status', 'item_type', 'item_id'];

    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
