<?php

namespace App\Services\Security;

use App\Models\SecurityAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditLogger
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'accesstoken',
        'refreshtoken',
        'secret',
        'key_secret',
        'webhook_secret',
        'otp',
        'cvv',
        'card',
        'cardnumber',
        'bank_details',
        'bankdetails',
        'accountnumber',
        'upiid',
        'razorpaysignature',
        'razorpay_signature',
        'authorization',
        'x-api-key',
    ];

    public static function log(
        string $eventType,
        string $outcome = 'success',
        ?User $actor = null,
        ?string $resourceType = null,
        ?string $resourceId = null,
        array $metadata = [],
        ?Request $request = null
    ): void {
        $req = $request ?? request();
        $resolvedActor = $actor ?? ($req?->user('sanctum') ?? $req?->user());
        $correlationId = $req?->attributes?->get('correlation_id') ?? $req?->header('X-Request-Id');
        $sanitized = self::redact($metadata);

        try {
            SecurityAuditLog::create([
                'event_type' => $eventType,
                'actor_id' => $resolvedActor?->id,
                'actor_role' => $resolvedActor?->role,
                'ip_address' => $req?->ip(),
                'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
                'correlation_id' => is_string($correlationId) ? substr($correlationId, 0, 64) : null,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
                'outcome' => $outcome,
                'metadata' => $sanitized,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Security audit log persistence failed', [
                'event_type' => $eventType,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function redact(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (in_array($normalizedKey, self::REDACTED_KEYS, true)) {
                $result[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $result[$key] = self::redact($value);
                continue;
            }
            $result[$key] = $value;
        }
        return $result;
    }
}
