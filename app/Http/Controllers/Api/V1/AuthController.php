<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Services\EmailVerification;
use App\Domain\Accounts\Services\Registration;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Support\ValidationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign-in for both clients on one guard.
 *
 * A browser on a stateful origin gets a session cookie and no token in
 * JavaScript. Anything else - the mobile app - sends device_name and gets a
 * bearer token back. Sanctum treats both the same from here on.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly Registration $registration,
        private readonly EmailVerification $verification,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', ValidationRules::email(), 'max:180', 'unique:users,email'],
            'password' => ['required', 'confirmed', ValidationRules::password()],
            'locale' => ['sometimes', 'string', 'in:hy,en,ru'],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ]);

        $user = $this->registration->register(
            $data['name'],
            $data['email'],
            $data['password'],
            $data['locale'] ?? null,
        );

        return $this->signedIn($request, $user, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:180'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ]);

        $this->throttle($request, $data['email']);

        $user = User::query()->where('email', $data['email'])->first();

        // One message for a wrong address and a wrong password alike, or this
        // endpoint tells a stranger which addresses have accounts.
        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        if ($user->isBanned()) {
            throw ValidationException::withMessages(['email' => 'This account is suspended.']);
        }

        RateLimiter::clear($this->throttleKey($request, $data['email']));

        if ($request->filled('device_name')) {
            return $this->signedIn($request, $user);
        }

        $this->startSession($request, $user, (bool) ($data['remember'] ?? false));

        return response()->json(['data' => new UserResource($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        // A session caller carries a TransientToken, which is not a row.
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new UserResource($request->user())]);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);

        return response()->json(['data' => new UserResource($this->verification->verify($data['token']))]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $this->verification->resend($request->user());

        return response()->json(['message' => 'Confirmation email sent.']);
    }

    /**
     * A token client is answered with its token; a browser is answered with the
     * user and a session, so no credential is ever readable from JavaScript.
     */
    private function signedIn(Request $request, User $user, int $status = 200): JsonResponse
    {
        if ($request->filled('device_name')) {
            return response()->json([
                'data' => new UserResource($user),
                'token' => $user->createToken($request->string('device_name')->toString())->plainTextToken,
            ], $status);
        }

        $this->startSession($request, $user);

        return response()->json(['data' => new UserResource($user)], $status);
    }

    /**
     * Only a request from a stateful origin has a session to start. Anything
     * else has to say what device it is, or there is nowhere to put the login.
     */
    private function startSession(Request $request, User $user, bool $remember = false): void
    {
        if (! $request->hasSession()) {
            throw ValidationException::withMessages([
                'device_name' => 'Send device_name to receive an API token, or sign in from an allowed web origin.',
            ]);
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
    }

    /** Per address and per IP, so neither a password spray nor one guessed account gets far. */
    private function throttle(Request $request, string $email): void
    {
        $key = $this->throttleKey($request, $email);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => "Too many sign-in attempts. Try again in {$this->seconds($key)} seconds.",
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'login:'.sha1(mb_strtolower($email).'|'.$request->ip());
    }

    private function seconds(string $key): int
    {
        return RateLimiter::availableIn($key);
    }
}
