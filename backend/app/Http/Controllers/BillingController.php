<?php

namespace App\Http\Controllers;

use App\Services\Plans;
use App\Services\StripeBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingController extends Controller
{
    public function __construct(private readonly StripeBilling $stripe, private readonly Plans $plans) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->stripe->refresh($user);
        return response()->json($this->state($user->refresh()));
    }

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->role !== 'student', 403, 'Only student accounts have plans.');
        abort_if($this->plans->isPro($user), 422, 'This account already has Pro.');
        return response()->json(['url' => $this->stripeCall(fn () => $this->stripe->checkoutUrl($user))]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate(['session_id' => ['required', 'string', 'max:255', 'starts_with:cs_']]);
        $this->stripeCall(fn () => $this->stripe->confirm($request->user(), $validated['session_id']));
        return response()->json($this->state($request->user()->refresh()));
    }

    public function cancel(Request $request): JsonResponse
    {
        $this->stripeCall(fn () => $this->stripe->setCancelAtPeriodEnd($request->user(), true));
        return response()->json($this->state($request->user()->refresh()));
    }

    public function resume(Request $request): JsonResponse
    {
        $this->stripeCall(fn () => $this->stripe->setCancelAtPeriodEnd($request->user(), false));
        return response()->json($this->state($request->user()->refresh()));
    }

    public function portal(Request $request): JsonResponse
    {
        abort_unless($request->user()->stripe_customer_id, 422, 'There is no Stripe customer on this account yet.');
        try {
            return response()->json(['url' => $this->stripe->portalUrl($request->user())]);
        } catch (\Illuminate\Http\Client\RequestException $exception) {
            abort(422, 'The Stripe customer portal is not available. In test mode, save the portal settings once at dashboard.stripe.com/test/settings/billing/portal.');
        }
    }

    public function webhook(Request $request): JsonResponse
    {
        abort_unless($this->stripe->verifySignature($request->getContent(), $request->header('Stripe-Signature')), 400, 'Invalid signature.');
        $this->stripe->handleEvent($request->json()->all());
        return response()->json(['received' => true]);
    }

    /** Turn Stripe API errors (invalid key, unknown session, ...) into a readable 422 instead of a server error. */
    private function stripeCall(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Illuminate\Http\Client\RequestException $exception) {
            report($exception);
            abort(422, 'Stripe could not complete the request: '.($exception->response->json('error.message') ?? 'unknown error').'.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    private function state($user): array
    {
        return [
            ...$this->plans->summary($user),
            'stripeConfigured' => $this->stripe->configured(),
            'testMode' => $this->stripe->testMode(),
            'price' => ['amount' => config('services.stripe.pro_amount'), 'currency' => strtoupper((string) config('services.stripe.currency')), 'interval' => 'month'],
            'hasCustomer' => filled($user->stripe_customer_id),
            'history' => DB::table('subscription_events')->where('user_id', $user->id)->where('type', 'like', 'subscription.%')->latest('id')->limit(10)->get(['type', 'summary', 'created_at']),
        ];
    }
}
