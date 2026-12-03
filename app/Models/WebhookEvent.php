<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider',
        'event_id',
        'event_type',
        'payload',
        'status',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * Check if this event was already processed.
     */
    public static function hasBeenProcessed(string $provider, string $eventId): bool
    {
        return static::where('provider', $provider)
            ->where('event_id', $eventId)
            ->exists();
    }

    /**
     * Record a webhook event.
     */
    public static function record(string $provider, string $eventId, ?string $eventType, array $payload, string $status = 'processed'): self
    {
        return static::create([
            'provider' => $provider,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => $payload,
            'status' => $status,
            'processed_at' => now(),
        ]);
    }
}
