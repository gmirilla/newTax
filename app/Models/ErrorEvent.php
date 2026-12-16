<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErrorEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'fingerprint', 'bucket_at', 'exception_class', 'location', 'message', 'occurrences',
    ];

    protected $casts = [
        'bucket_at'   => 'datetime',
        'occurrences' => 'integer',
    ];
}
