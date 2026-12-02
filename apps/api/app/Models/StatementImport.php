<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatementImport extends Model
{
    public const STATUS_EXTRACTED = 'extracted';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CONFIRMED = 'confirmed';

    protected $fillable = [
        'user_id',
        'original_filename',
        'storage_path',
        'file_size',
        'status',
        'error_message',
        'extracted_holdings',
        'confirmed_holdings',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'extracted_holdings' => 'array',
            'confirmed_holdings' => 'array',
            'confirmed_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
