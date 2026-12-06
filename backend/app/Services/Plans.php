<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Free and Pro plans. The only difference is the daily number of AI requests, set by administrators. */
class Plans
{
    public function __construct(private readonly AppSettings $settings) {}

    /** Usage resets at midnight Malaysia time. */
    public static function today(): string
    {
        return now('Asia/Kuala_Lumpur')->toDateString();
    }

    public function isPro(User $user): bool
    {
        return $user->plan === 'pro' && (! $user->plan_renews_at || $user->plan_renews_at->isFuture());
    }

    /** 0 means unlimited. */
    public function dailyLimit(string $plan): int
    {
        return max(0, (int) $this->settings->get("plans.{$plan}_daily_ai", config("services.plans.{$plan}_daily_ai")));
    }

    public function limitFor(User $user): int
    {
        return $user->role === 'admin' ? 0 : $this->dailyLimit($this->isPro($user) ? 'pro' : 'free');
    }

    public function usedToday(User $user): int
    {
        return (int) DB::table('ai_usages')->where('user_id', $user->id)->where('used_on', self::today())->value('count');
    }

    public function hasRemaining(User $user): bool
    {
        $limit = $this->limitFor($user);
        return $limit === 0 || $this->usedToday($user) < $limit;
    }

    public function consume(User $user): int
    {
        $date = self::today();
        DB::table('ai_usages')->insertOrIgnore(['user_id' => $user->id, 'used_on' => $date, 'count' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_usages')->where('user_id', $user->id)->where('used_on', $date)->update(['count' => DB::raw('count + 1'), 'updated_at' => now()]);
        return $this->usedToday($user);
    }

    /** @return array<string, mixed> */
    public function summary(User $user): array
    {
        $limit = $this->limitFor($user);
        $used = $this->usedToday($user);
        return [
            'plan' => $this->isPro($user) ? 'pro' : 'free',
            'status' => $user->subscription_status,
            'renewsAt' => $user->plan_renews_at?->toISOString(),
            'dailyLimit' => $limit,
            'usedToday' => $used,
            'remainingToday' => $limit === 0 ? null : max(0, $limit - $used),
            'limits' => ['free' => $this->dailyLimit('free'), 'pro' => $this->dailyLimit('pro')],
        ];
    }
}
