<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\AiClient;
use App\Services\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationsBillingAiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_registration_notifies_student_and_admins_by_database_broadcast_and_mail(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->postJson('/api/auth/register', ['name' => 'Aina', 'email' => 'aina@example.com', 'password' => 'password123', 'password_confirmation' => 'password123', 'programme' => 'BITS', 'matric_no' => 'B0322'])->assertCreated();
        $student = User::where('email', 'aina@example.com')->first();
        Notification::assertSentTo($student, AppNotification::class, fn ($n, $channels) => $n->category === 'account' && $channels === ['database', 'broadcast', 'mail']);
        Notification::assertSentTo($admin, AppNotification::class, fn ($n) => $n->title === 'New student registered');
    }

    public function test_notification_inbox_read_and_email_preference(): void
    {
        $student = User::factory()->create();
        $student->notify(new AppNotification('review', 'Project verified', 'Your project was verified.', '/student/projects', 'success'));
        Sanctum::actingAs($student);
        $summary = $this->getJson('/api/notifications/summary')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('latest.0.title', 'Project verified');
        $this->postJson('/api/notifications/'.$summary->json('latest.0.id').'/read')->assertOk()->assertJsonPath('unread', 0);
        $this->getJson('/api/notifications?filter=unread')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson('/api/notifications/preferences', ['email_notifications' => false])->assertOk();
        $this->assertNotContains('mail', (new AppNotification('x', 'y', 'z'))->via($student->refresh()));
        $other = User::factory()->create();
        $foreign = $other->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => AppNotification::class, 'data' => ['title' => 'x']]);
        $this->postJson('/api/notifications/'.$foreign->id.'/read')->assertNotFound();
    }

    public function test_review_decision_notifies_the_owner(): void
    {
        Notification::fake();
        $student = User::factory()->create();
        $skill = $student->skills()->create(['name' => 'Laravel', 'category' => 'framework', 'proficiency' => 'beginner', 'status' => 'pending']);
        Sanctum::actingAs($this->admin());
        $this->putJson("/api/admin/reviews/skill/{$skill->id}", ['decision' => 'rejected', 'remarks' => 'Add evidence'])->assertOk();
        Notification::assertSentTo($student, AppNotification::class, fn ($n) => $n->title === 'Skill needs changes' && str_contains($n->body, 'Add evidence'));
    }

    public function test_free_plan_daily_ai_quota_blocks_after_limit_and_pro_gets_more(): void
    {
        app(AppSettings::class)->put(['plans.free_daily_ai' => 1, 'plans.pro_daily_ai' => 3]);
        $student = User::factory()->create();
        Sanctum::actingAs($student);
        $this->postJson('/api/student/job-recommendations')->assertCreated();
        $this->postJson('/api/student/job-recommendations')->assertStatus(429)->assertJsonPath('quota.plan', 'free');
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $student->id]);
        $student->forceFill(['plan' => 'pro'])->save();
        $this->postJson('/api/student/job-recommendations')->assertCreated();
        $this->getJson('/api/billing')->assertOk()->assertJsonPath('plan', 'pro')->assertJsonPath('usedToday', 2)->assertJsonPath('remainingToday', 1);
    }

    public function test_admin_switches_provider_and_detects_models(): void
    {
        config()->set('services.antigravity.binary', __FILE__);
        Process::fake(['*models*' => Process::result("Fetching available models...\ngemini-4-hydrogen-medium\tGemini 4 Hydrogen (Medium)\ngemini-4-carbon-high\tGemini 4 Carbon (High)\n")]);
        Http::fake(['*/api/tags' => Http::response(['models' => [['name' => 'qwen3:4b']]])]);
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/admin/settings?refresh=1')->assertOk()
            ->assertJsonPath('providers.0.models.0.id', 'qwen3:4b')
            ->assertJsonPath('providers.1.models.0.id', 'gemini-4-hydrogen-medium');
        $this->putJson('/api/admin/settings', ['provider' => 'antigravity', 'model' => 'gemini-4-hydrogen-medium', 'chat_model' => 'gemini-4-carbon-high', 'free_daily_ai' => 10, 'pro_daily_ai' => 0])
            ->assertOk()->assertJsonPath('provider', 'antigravity')->assertJsonPath('plans.proDailyAi', 0);
        $ai = app(AiClient::class);
        $this->assertSame('antigravity:gemini-4-carbon-high', $ai->engine(true));
        $this->assertSame('gemini-4-hydrogen-medium', $ai->modelName());
    }

    public function test_antigravity_driver_uses_headless_cli_and_removes_its_conversation(): void
    {
        config()->set('services.antigravity.binary', __FILE__);
        app(AppSettings::class)->put(['ai.provider' => 'antigravity', 'ai.antigravity.model' => 'gemini-4-hydrogen-low']);
        Process::fake([
            '*conversations*' => Process::result('Deleted 1 conversation(s)'),
            '*' => Process::result(implode("\n", [
                '{"event":"init","conversation_id":"c1"}',
                '{"event":"result","result":{"conversation_id":"c1","status":"SUCCESS","response":"{\"answer\":\"Tokyo\"}\n"}}',
            ])),
        ]);
        $result = app(AiClient::class)->generateJson('Capital of Japan?', ['type' => 'object', 'required' => ['answer'], 'properties' => ['answer' => ['type' => 'string']]]);
        $this->assertSame(['answer' => 'Tokyo'], $result);
        Process::assertRan(fn ($process) => in_array('--model', $process->command, true) && in_array('gemini-4-hydrogen-low', $process->command, true)
            && in_array('--sandbox', $process->command, true) && str_contains($process->input, 'Capital of Japan?'));
        Process::assertRan(fn ($process) => in_array('clean', $process->command, true) && in_array('c1', $process->command, true));
    }

    public function test_stripe_webhook_requires_signature_and_activates_pro_once(): void
    {
        Notification::fake();
        Http::preventStrayRequests();
        config()->set('services.stripe.webhook_secret', 'whsec_test');
        config()->set('services.stripe.secret', 'sk_test_x');
        $admin = $this->admin();
        $student = User::factory()->create(['stripe_customer_id' => 'cus_1']);
        $payload = json_encode(['id' => 'evt_1', 'type' => 'customer.subscription.updated', 'data' => ['object' => [
            'id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'active', 'cancel_at_period_end' => false,
            'metadata' => ['user_id' => (string) $student->id], 'items' => ['data' => [['current_period_end' => now()->addMonth()->timestamp]]],
        ]]]);
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=bad', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $signature = 't='.time().',v1='.hash_hmac('sha256', time().'.'.$payload, 'whsec_test');
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->assertSame('pro', $student->refresh()->plan);
        $this->assertSame('sub_1', $student->stripe_subscription_id);
        Notification::assertSentToTimes($student, AppNotification::class, 1);
        Notification::assertSentTo($admin, AppNotification::class, fn ($n) => $n->title === 'New Pro subscriber');
    }

    public function test_checkout_session_and_return_confirmation(): void
    {
        config()->set('services.stripe.secret', 'sk_test_x');
        $student = User::factory()->create();
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_9']),
            'api.stripe.com/v1/checkout/sessions/cs_test_1*' => Http::response(['id' => 'cs_test_1', 'client_reference_id' => (string) $student->id, 'subscription' => [
                'id' => 'sub_9', 'customer' => 'cus_9', 'status' => 'active', 'current_period_end' => now()->addMonth()->timestamp, 'metadata' => ['user_id' => (string) $student->id],
            ]]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);
        Sanctum::actingAs($student);
        $this->postJson('/api/billing/checkout')->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_test_1');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions') && $request['mode'] === 'subscription' && $request['client_reference_id'] === (string) $student->id);
        $this->postJson('/api/billing/confirm', ['session_id' => 'cs_test_1'])->assertOk()->assertJsonPath('plan', 'pro');
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->postJson('/api/billing/confirm', ['session_id' => 'cs_test_1'])->assertForbidden();
    }
}
