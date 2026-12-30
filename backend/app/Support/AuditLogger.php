<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $action,
        ?User $actor = null,
        ?string $auditableType = null,
        ?string $auditableId = null,
        array $metadata = [],
        ?Request $request = null,
    ): void {
        $request ??= request();

        AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request instanceof Request ? $request->ip() : null,
            'request_id' => ApiResponse::requestId(),
        ]);
    }
}
