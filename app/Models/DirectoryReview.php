<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A customer's review of a shop, tied to one completed online order. */
class DirectoryReview extends Model
{
    public const PENDING = 'pending';
    public const PUBLISHED = 'published';
    public const HIDDEN = 'hidden';

    protected $fillable = ['storefront_id', 'storefront_order_id', 'customer_hash', 'author', 'rating', 'body', 'status',
        'hidden_reason', 'published_at', 'reply', 'replied_at'];

    protected $casts = ['rating' => 'integer', 'published_at' => 'datetime', 'replied_at' => 'datetime'];

    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** "Ada Obi" becomes "Ada O.", so a full name is never published. */
    public static function publicName(string $name): string
    {
        $words = preg_split('/\s+/', trim(strip_tags($name)), -1, PREG_SPLIT_NO_EMPTY);
        // People sometimes type a phone number or email as their name.
        if (! $words || preg_match('/[\d@]/', $words[0])) {
            return 'A customer';
        }
        $last = count($words) > 1 ? mb_strtoupper(mb_substr(end($words), 0, 1)) : '';

        return Str::limit($words[0], 40, '') . ($last !== '' && preg_match('/\p{L}/u', $last) ? " {$last}." : '');
    }

    /** Recognises a repeat customer without storing the address again. */
    public static function customerHash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }
}
