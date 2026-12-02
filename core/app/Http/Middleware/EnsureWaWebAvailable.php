<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWaWebAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = getParentUser();

        if (!$user || !$user->wa_web_available) {
            $message = 'WhatsApp Web is not enabled in your current subscription plan. Please upgrade your plan to continue.';

            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('wa_web_unavailable', 'error', [$message]);
            }

            return responseManager('subscription_required', $message);
        }

        return $next($request);
    }
}
