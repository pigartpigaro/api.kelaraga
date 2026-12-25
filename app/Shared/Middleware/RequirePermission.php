<?php

namespace App\Shared\Middleware;

use App\Shared\Services\BusinessContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(private readonly BusinessContext $context)
    {
    }

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! $this->context->hasPermission($permission)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk aksi ini (' . $permission . ').',
            ], 403);
        }

        return $next($request);
    }
}
