<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'programme' => ['required', 'string', 'max:100'],
            'matric_no' => ['required', 'string', 'max:40', 'unique:users,matric_no'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'password' => $validated['password'],
            'role' => 'student',
            'is_active' => true,
            'programme' => $validated['programme'],
            'matric_no' => strtoupper($validated['matric_no']),
        ]);

        $notifier = app(\App\Services\Notifier::class);
        $notifier->user($user, 'account', 'Welcome to '.config('app.name'), 'Your account is ready. Start by adding your skills, projects and certifications so an administrator can verify them.', '/student/dashboard', 'success');
        $notifier->admins('account', 'New student registered', "{$user->name} ({$user->matric_no}, {$user->programme}) created an account.", '/admin/users');

        return response()->json([
            'user' => self::userData($user),
            'token' => $user->createToken('web-app')->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The email or password is incorrect.',
            ], 422);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'This account is inactive. Contact an administrator.',
            ], 403);
        }

        $user->tokens()->where('name', 'web-app')->delete();

        return response()->json([
            'user' => self::userData($user),
            'token' => $user->createToken('web-app')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'current_password' => ['required', 'string', function ($attribute, $value, $fail) use ($user) {
                if (! Hash::check($value, $user->password)) $fail('The current password is incorrect.');
            }],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ], ['password.different' => 'Choose a password that is different from your current one.']);

        $user->forceFill(['password' => $validated['password']])->save();
        // Keep this browser signed in; every other session must sign in again with the new password.
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        app(\App\Services\Notifier::class)->user($user, 'account', 'Password changed', 'Your password was changed and other devices were signed out. If this was not you, contact an administrator immediately.', null, 'warning');

        return response()->json(['message' => 'Password updated. Other devices have been signed out.']);
    }

    /** @return array<string, mixed> */
    public static function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'isActive' => (bool) $user->is_active,
            'programme' => $user->programme,
            'matricNo' => $user->matric_no,
            'plan' => app(\App\Services\Plans::class)->isPro($user) ? 'pro' : 'free',
            'emailNotifications' => (bool) ($user->email_notifications ?? true),
            'createdAt' => $user->created_at?->toISOString(),
        ];
    }
}
