<?php

namespace App\Shared\Services;

use App\Modules\Dashboard\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogger
{
    public static function log(
        string $action,
        ?int $businessId = null,
        ?int $branchId = null,
        ?int $userId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $properties = [],
        ?Request $request = null
    ): ActivityLog {
        return ActivityLog::create([
            'business_id' => $businessId,
            'branch_id' => $branchId,
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'properties' => $properties,
            'ip_address' => $request?->ip() ?? request()?->ip(),
        ]);
    }
}
