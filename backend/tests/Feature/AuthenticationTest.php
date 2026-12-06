<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_change_password_and_other_sessions_are_signed_out(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->create(['password' => 'old-password-1']);
        $other = $user->createToken('web-app')->plainTextToken;
        $current = $user->createToken('web-app')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$current];

        $this->putJson('/api/auth/password', ['current_password' => 'wrong', 'password' => 'new-password-2', 'password_confirmation' => 'new-password-2'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->putJson('/api/auth/password', ['current_password' => 'old-password-1', 'password' => 'short', 'password_confirmation' => 'short'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/auth/password', ['current_password' => 'old-password-1', 'password' => 'old-password-1', 'password_confirmation' => 'old-password-1'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/auth/password', ['current_password' => 'old-password-1', 'password' => 'new-password-2', 'password_confirmation' => 'different'], $headers)
            ->assertStatus(422);

        $this->putJson('/api/auth/password', ['current_password' => 'old-password-1', 'password' => 'new-password-2', 'password_confirmation' => 'new-password-2'], $headers)
            ->assertOk()->assertJsonPath('message', 'Password updated. Other devices have been signed out.');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-password-2', $user->refresh()->password));
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($other));
        $this->assertNotNull(\Laravel\Sanctum\PersonalAccessToken::findToken($current));
        \Illuminate\Support\Facades\Notification::assertSentTo($user, \App\Notifications\AppNotification::class, fn ($n) => $n->title === 'Password changed');
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'new-password-2'])->assertOk();
        app('auth')->forgetGuards();
        $this->putJson('/api/auth/password', [])->assertUnauthorized();
    }

    public function test_student_can_register_and_receive_an_api_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Aina Rahman',
            'email' => 'aina@student.utem.edu.my',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'programme' => 'BITC',
            'matric_no' => 'B032610001',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.matricNo', 'B032610001')
            ->assertJsonPath('user.isActive', true)
            ->assertJsonStructure(['user', 'token']);

        $this->assertDatabaseHas('users', [
            'email' => 'aina@student.utem.edu.my',
            'role' => 'student',
        ]);
    }

    public function test_user_can_login_read_profile_and_logout(): void
    {
        User::factory()->create([
            'email' => 'student@student.utem.edu.my',
            'password' => 'password123',
            'programme' => 'BITS',
            'matric_no' => 'B032610002',
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'student@student.utem.edu.my',
            'password' => 'password123',
        ])->assertOk();

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('matricNo', 'B032610002');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_login_rejects_an_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'student@student.utem.edu.my',
            'password' => 'password123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'student@student.utem.edu.my',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    public function test_repeated_failed_logins_are_rate_limited(): void
    {
        $attempt = fn () => $this->postJson('/api/auth/login', ['email' => 'student@student.utem.edu.my', 'password' => 'wrong-password']);
        foreach (range(1, 10) as $i) $attempt()->assertUnprocessable();
        $attempt()->assertTooManyRequests();
    }

    public function test_a_previous_browser_token_expires_after_two_hours(): void
    {
        $user=User::factory()->create();
        $token=$user->createToken('web-app')->plainTextToken;
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->travel(121)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }
}
