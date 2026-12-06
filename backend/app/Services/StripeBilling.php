<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Stripe Checkout subscriptions through the REST API. Use test-mode keys (sk_test_...) for the sandbox. */
class StripeBilling
{
    public function __construct(private readonly Notifier $notifier) {}

    public function configured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function testMode(): bool
    {
        return str_starts_with((string) config('services.stripe.secret'), 'sk_test_') || str_starts_with((string) config('services.stripe.secret'), 'rk_test_');
    }

    private function api(): PendingRequest
    {
        if (! $this->configured()) throw new RuntimeException('Stripe is not configured. Add STRIPE_SECRET to backend/.env.');
        return Http::baseUrl('https://api.stripe.com/v1')->withToken(config('services.stripe.secret'))->asForm()->acceptJson()->timeout(20);
    }

    private function frontend(string $path): string
    {
        return rtrim((string) config('app.frontend_url'), '/').$path;
    }

    private function customer(User $user): string
    {
        if ($user->stripe_customer_id) return $user->stripe_customer_id;
        $id = $this->api()->post('/customers', ['email' => $user->email, 'name' => $user->name, 'metadata' => ['user_id' => $user->id]])->throw()->json('id');
        $user->forceFill(['stripe_customer_id' => $id])->save();
        return $id;
    }

    public function checkoutUrl(User $user): string
    {
        $price = config('services.stripe.pro_price')
            ? ['price' => config('services.stripe.pro_price')]
            : ['price_data' => ['currency' => config('services.stripe.currency', 'myr'), 'unit_amount' => config('services.stripe.pro_amount', 1500), 'recurring' => ['interval' => 'month'], 'product_data' => ['name' => config('app.name').' Pro']]];
        return $this->api()->post('/checkout/sessions', [
            'mode' => 'subscription',
            'customer' => $this->customer($user),
            'client_reference_id' => (string) $user->id,
            'line_items' => [[...$price, 'quantity' => 1]],
            'subscription_data' => ['metadata' => ['user_id' => $user->id]],
            'metadata' => ['user_id' => $user->id],
            'success_url' => $this->frontend('/student/billing?checkout=success&session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => $this->frontend('/student/billing?checkout=cancelled'),
        ])->throw()->json('url');
    }

    /** Called when the student returns from Checkout, so Pro activates even without a webhook listener. */
    public function confirm(User $user, string $sessionId): void
    {
        $session = $this->api()->get('/checkout/sessions/'.urlencode($sessionId), ['expand' => ['subscription']])->throw()->json();
        abort_unless((string) ($session['client_reference_id'] ?? '') === (string) $user->id, 403, 'This checkout session belongs to another account.');
        if (is_array($session['subscription'] ?? null)) $this->sync($session['subscription']);
    }

    /** Re-read the subscription when its local period has ended, in case a renewal webhook was missed. */
    public function refresh(User $user): void
    {
        if (! $this->configured() || ! $user->stripe_subscription_id || ($user->plan_renews_at && $user->plan_renews_at->isFuture())) return;
        try {
            $this->sync($this->api()->get('/subscriptions/'.$user->stripe_subscription_id)->throw()->json());
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function setCancelAtPeriodEnd(User $user, bool $cancel): void
    {
        abort_unless($user->stripe_subscription_id, 422, 'There is no Stripe subscription on this account.');
        $this->sync($this->api()->post('/subscriptions/'.$user->stripe_subscription_id, ['cancel_at_period_end' => $cancel ? 'true' : 'false'])->throw()->json());
    }

    public function portalUrl(User $user): string
    {
        return $this->api()->post('/billing_portal/sessions', ['customer' => $this->customer($user), 'return_url' => $this->frontend('/student/billing')])->throw()->json('url');
    }

    /** Apply a Stripe subscription object to the matching account and notify on plan changes. */
    public function sync(array $subscription): ?User
    {
        $user = User::find($subscription['metadata']['user_id'] ?? null) ?? User::where('stripe_customer_id', $subscription['customer'] ?? '')->first();
        if (! $user) return null;

        $status = (string) ($subscription['status'] ?? 'canceled');
        $active = in_array($status, ['active', 'trialing', 'past_due'], true);
        $periodEnd = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;
        $wasPro = app(Plans::class)->isPro($user);
        $wasCanceling = $user->subscription_status === 'canceling';
        $user->forceFill([
            'plan' => $active ? 'pro' : 'free',
            'subscription_status' => $active && ! empty($subscription['cancel_at_period_end']) ? 'canceling' : $status,
            'plan_renews_at' => $active && $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null,
            'stripe_subscription_id' => $active ? ($subscription['id'] ?? null) : null,
            'stripe_customer_id' => $user->stripe_customer_id ?: ($subscription['customer'] ?? null),
        ])->save();
        $isPro = app(Plans::class)->isPro($user);

        if (! $wasPro && $isPro) {
            $this->record($user, 'subscription.activated', 'Pro plan activated.');
            $this->notifier->user($user, 'billing', 'Welcome to Pro', 'Your Pro plan is active. Your daily AI limit is now '.$this->limitText('pro').'.', '/student/billing', 'success');
            $this->notifier->admins('billing', 'New Pro subscriber', "{$user->name} ({$user->email}) upgraded to Pro.", '/admin/subscriptions');
        } elseif ($wasPro && ! $isPro) {
            $this->record($user, 'subscription.ended', 'Pro plan ended.');
            $this->notifier->user($user, 'billing', 'Your Pro plan has ended', 'Your account is now on the Free plan with '.$this->limitText('free').' AI requests per day.', '/student/billing', 'warning');
            $this->notifier->admins('billing', 'Pro subscription ended', "{$user->name} ({$user->email}) moved to the Free plan.", '/admin/subscriptions');
        } elseif ($isPro && ! $wasCanceling && $user->subscription_status === 'canceling') {
            $this->record($user, 'subscription.canceling', 'Cancellation scheduled.');
            $this->notifier->user($user, 'billing', 'Pro cancellation scheduled', 'Pro stays active until '.$user->plan_renews_at?->timezone('Asia/Kuala_Lumpur')->format('j M Y').'. You can resume before then.', '/student/billing', 'warning');
        } elseif ($isPro && $wasCanceling && $user->subscription_status !== 'canceling') {
            $this->record($user, 'subscription.resumed', 'Cancellation removed.');
            $this->notifier->user($user, 'billing', 'Pro plan resumed', 'Your Pro plan will renew automatically.', '/student/billing', 'success');
        }
        return $user;
    }

    private function limitText(string $plan): string
    {
        $limit = app(Plans::class)->dailyLimit($plan);
        return $limit === 0 ? 'unlimited' : (string) $limit;
    }

    private function record(?User $user, string $type, string $summary, ?string $eventId = null): bool
    {
        return DB::table('subscription_events')->insertOrIgnore(['user_id' => $user?->id, 'stripe_event_id' => $eventId, 'type' => $type, 'summary' => $summary, 'created_at' => now(), 'updated_at' => now()]) > 0;
    }

    public function verifySignature(string $payload, ?string $header): bool
    {
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '' || ! $header) return false;
        $timestamp = 0;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($name === 't') $timestamp = (int) $value;
            if ($name === 'v1') $signatures[] = $value;
        }
        if (abs(time() - $timestamp) > 300) return false;
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) if (hash_equals($expected, $signature)) return true;
        return false;
    }

    public function handleEvent(array $event): void
    {
        $object = $event['data']['object'] ?? [];
        $customer = User::where('stripe_customer_id', $object['customer'] ?? '')->first();
        // Each Stripe event is processed once.
        if (! $this->record($customer, (string) ($event['type'] ?? 'unknown'), 'Stripe webhook received.', $event['id'] ?? null)) return;

        match ($event['type'] ?? null) {
            'checkout.session.completed' => ! empty($object['subscription']) ? $this->sync($this->api()->get('/subscriptions/'.$object['subscription'])->throw()->json()) : null,
            'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted' => $this->sync($object),
            'invoice.payment_failed' => $this->paymentFailed($customer),
            'invoice.paid' => $customer && ($object['billing_reason'] ?? '') === 'subscription_cycle'
                ? $this->notifier->user($customer, 'billing', 'Pro renewed', 'Your Pro payment was received and your plan has been renewed.', '/student/billing', 'success') : null,
            default => null,
        };
    }

    private function paymentFailed(?User $user): void
    {
        if (! $user) return;
        $this->notifier->user($user, 'billing', 'Payment failed', 'Stripe could not take your Pro payment. Update your payment method to keep Pro.', '/student/billing', 'error');
        $this->notifier->admins('billing', 'Subscription payment failed', "Payment failed for {$user->name} ({$user->email}).", '/admin/subscriptions', 'warning');
    }
}
