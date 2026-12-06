<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AiClient;
use App\Services\AppSettings;
use App\Services\Notifier;
use App\Services\Plans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminSettingsController extends Controller
{
    public function __construct(private readonly AiClient $ai, private readonly AppSettings $settings, private readonly Plans $plans) {}

    /** Current choices plus the models each provider reports right now. */
    public function show(Request $request): JsonResponse
    {
        $fresh = $request->boolean('refresh');
        $providers = collect(AiClient::PROVIDERS)->map(function (string $name) use ($fresh) {
            $driver = $this->ai->driver($name);
            $models = $driver->models($fresh);
            return [
                'id' => $name, 'label' => $driver->label(), 'available' => count($models) > 0, 'models' => $models,
                'model' => $this->ai->modelName($name), 'chatModel' => $this->ai->chatModelName($name),
                'hint' => $name === 'ollama'
                    ? 'Start `ollama serve` to list local models.'
                    : 'Install Antigravity and sign in once with the `agy` command. Requests use the plan signed in on this computer.',
            ];
        });
        return response()->json([
            'provider' => $this->ai->provider(),
            'providers' => $providers,
            'plans' => ['freeDailyAi' => $this->plans->dailyLimit('free'), 'proDailyAi' => $this->plans->dailyLimit('pro')],
        ]);
    }

    public function update(Request $request, Notifier $notifier): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(AiClient::PROVIDERS)],
            'model' => ['required', 'string', 'max:160'],
            'chat_model' => ['nullable', 'string', 'max:160'],
            'free_daily_ai' => ['required', 'integer', 'min:0', 'max:100000'],
            'pro_daily_ai' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $provider = $validated['provider'];
        $before = $this->ai->engine();
        $this->settings->put([
            'ai.provider' => $provider,
            "ai.$provider.model" => $validated['model'],
            "ai.$provider.chat_model" => $validated['chat_model'] ?? null,
            'plans.free_daily_ai' => $validated['free_daily_ai'],
            'plans.pro_daily_ai' => $validated['pro_daily_ai'],
        ]);
        if ($before !== $this->ai->engine()) {
            app(\App\Services\SystemEventLog::class)->record('ai', 'completed', 'AI provider changed to '.$this->ai->engine().'.');
            $notifier->admins('system', 'AI settings changed', $request->user()->name.' switched AI to '.$this->ai->driver()->label().' ('.$this->ai->modelName().').', '/admin/settings', 'info', $request->user()->id);
        }
        return $this->show($request);
    }

    /** Send a tiny structured prompt through the chosen provider and model. */
    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate(['provider' => ['required', Rule::in(AiClient::PROVIDERS)], 'model' => ['required', 'string', 'max:160']]);
        $schema = ['type' => 'object', 'required' => ['status', 'message'], 'properties' => ['status' => ['type' => 'string'], 'message' => ['type' => 'string']]];
        $started = microtime(true);
        try {
            $raw = $this->ai->driver($validated['provider'])->complete($validated['model'], 'Reply with a JSON object {"status":"ok","message":"<one short friendly sentence confirming you are ready>"}.', null, $schema, 80);
            $start = strpos($raw, '{');
            $decoded = $start === false ? null : json_decode(substr($raw, $start, strrpos($raw, '}') - $start + 1), true);
            return response()->json([
                'ok' => is_array($decoded),
                'message' => is_array($decoded) ? (string) ($decoded['message'] ?? 'Ready.') : 'The model answered, but not with valid JSON.',
                'seconds' => round(microtime(true) - $started, 1),
            ]);
        } catch (\Throwable $exception) {
            return response()->json(['ok' => false, 'message' => mb_substr($exception->getMessage(), 0, 300), 'seconds' => round(microtime(true) - $started, 1)]);
        }
    }

    public function subscriptions(): JsonResponse
    {
        $pro = User::where('role', 'student')->where('plan', 'pro')->orderByDesc('plan_renews_at')->get()
            ->filter(fn (User $u) => $this->plans->isPro($u))->values()
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->subscription_status,
                'renewsAt' => $u->plan_renews_at?->toISOString(), 'source' => $u->stripe_subscription_id ? 'stripe' : 'manual',
                'usedToday' => $this->plans->usedToday($u),
            ]);
        return response()->json([
            'proCount' => $pro->count(),
            'studentCount' => User::where('role', 'student')->count(),
            'subscribers' => $pro,
            'events' => DB::table('subscription_events')->leftJoin('users', 'users.id', '=', 'subscription_events.user_id')
                ->latest('subscription_events.id')->limit(30)
                ->get(['subscription_events.id', 'subscription_events.type', 'subscription_events.summary', 'subscription_events.created_at', 'users.name']),
        ]);
    }

    /** Manual grant or removal, e.g. for demonstrations without a payment. */
    public function setPlan(Request $request, User $user, Notifier $notifier): JsonResponse
    {
        abort_unless($user->role === 'student', 404);
        $validated = $request->validate(['plan' => ['required', Rule::in(['free', 'pro'])]]);
        abort_if($user->stripe_subscription_id && $validated['plan'] === 'free', 422, 'This student pays through Stripe. Cancel the subscription in Stripe instead.');
        $pro = $validated['plan'] === 'pro';
        $user->forceFill(['plan' => $validated['plan'], 'subscription_status' => $pro ? 'manual' : null, 'plan_renews_at' => null])->save();
        DB::table('subscription_events')->insert(['user_id' => $user->id, 'type' => 'subscription.manual', 'summary' => ucfirst($validated['plan']).' set by '.$request->user()->name.'.', 'created_at' => now(), 'updated_at' => now()]);
        $notifier->user($user, 'billing', $pro ? 'Pro plan granted' : 'Plan changed to Free', $pro ? 'An administrator gave your account the Pro plan.' : 'An administrator moved your account to the Free plan.', '/student/billing', $pro ? 'success' : 'info');
        return $this->subscriptions();
    }
}
