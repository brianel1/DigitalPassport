<?php

namespace App\Http\Middleware;

use App\Services\Notifier;
use App\Services\Plans;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Counts one AI request per successful call and blocks calls once the plan's daily limit is used. */
class EnforceAiQuota
{
    public function __construct(private readonly Plans $plans, private readonly Notifier $notifier) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->role === 'admin') return $next($request);

        $limit = $this->plans->limitFor($user);
        if (! $this->plans->hasRemaining($user)) {
            return response()->json([
                'message' => "You have used today's {$limit} AI requests on the ".($this->plans->isPro($user) ? 'Pro' : 'Free').' plan. The limit resets at midnight'.($this->plans->isPro($user) ? '.' : ', or upgrade to Pro for more.'),
                'quota' => $this->plans->summary($user),
            ], 429);
        }

        $response = $next($request);
        if ($response->getStatusCode() < 400) {
            $used = $this->plans->consume($user);
            if ($limit > 0 && $used >= $limit && Cache::add("quota-reached:{$user->id}:".Plans::today(), true, now()->addDay())) {
                $this->notifier->user($user, 'billing', 'Daily AI limit reached', "You have used all {$limit} AI requests for today. The limit resets at midnight.".($this->plans->isPro($user) ? '' : ' Pro gives you a higher daily limit.'), '/student/billing', 'warning');
            }
        }
        return $response;
    }
}
