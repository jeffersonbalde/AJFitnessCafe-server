<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Mail\EmailVerificationOtpMail;
use App\Models\User;
use App\Services\AdminPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a storefront customer account (not for admin provisioning).
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $email = strtolower(trim($data['email']));

        /** @var User|null $existing */
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null && ! $existing->hasVerifiedEmail()) {
            $existing->fill([
                'name' => $data['name'],
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'is_admin' => false,
                'role' => 'customer',
                'signed_up_with_google' => false,
            ]);
            $existing->save();
            $user = $existing->fresh();
        } else {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'is_admin' => false,
                'role' => 'customer',
                'signed_up_with_google' => false,
            ]);
        }

        $user->tokens()->delete();

        $this->issueEmailVerificationOtp($user);

        return response()->json([
            'message' => 'Check your email for a 6-digit verification code.',
            'email' => $user->email,
            'requires_email_verification' => true,
        ], 201);
    }

    /**
     * Issue a Sanctum personal access token (Bearer API auth for SPA).
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = strtolower(trim($credentials['email']));

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]);
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            if (! $user->is_admin && $user->signed_up_with_google) {
                return response()->json([
                    'message' => 'This email is linked to a Google sign-in. Use the Google button below instead of email and password.',
                    'use_google_sign_in' => true,
                ], 422);
            }

            throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]);
        }

        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended. Contact support if you need help.',
                'account_suspended' => true,
            ], 403);
        }

        if ($user->is_admin) {
            $user->tokens()->delete();
            $token = $user->createToken('spa', ['*']);

            return response()->json([
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in_minutes' => (int) config('sanctum.expiration', 0),
                'user' => $this->userPayload($user),
                'requires_email_verification' => ! $user->hasVerifiedEmail(),
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Please verify your email before signing in. Use the code we sent, or open the verification page.',
                'email' => $user->email,
                'requires_email_verification' => true,
            ], 403);
        }

        $user->tokens()->delete();
        $token = $user->createToken('spa', ['*']);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => (int) config('sanctum.expiration', 0),
            'user' => $this->userPayload($user),
            'requires_email_verification' => false,
        ]);
    }

    /**
     * Sign in / sign up with Firebase Google ID token.
     */
    public function google(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        $apiKey = (string) config('services.firebase.web_api_key');
        if ($apiKey === '') {
            return response()->json(['message' => 'Google auth is not configured.'], 503);
        }

        $verifyResponse = Http::timeout(10)->post(
            "https://identitytoolkit.googleapis.com/v1/accounts:lookup?key={$apiKey}",
            ['idToken' => $data['id_token']]
        );

        if (! $verifyResponse->successful()) {
            return response()->json(['message' => 'Invalid Google token.'], 422);
        }

        $payload = $verifyResponse->json();
        $googleUser = $payload['users'][0] ?? null;
        if (! is_array($googleUser) || empty($googleUser['email'])) {
            return response()->json(['message' => 'Google account email is missing.'], 422);
        }

        $email = strtolower(trim((string) $googleUser['email']));
        $name = trim((string) ($googleUser['displayName'] ?? ''));
        $emailVerified = (bool) ($googleUser['emailVerified'] ?? false);
        $phone = trim((string) ($googleUser['phoneNumber'] ?? ''));
        $phone = $phone !== '' ? $phone : null;

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = User::query()->create([
                'name' => $name !== '' ? $name : Str::before($email, '@'),
                'email' => $email,
                'phone' => $phone,
                'password' => Str::random(48),
                'is_admin' => false,
                'role' => 'customer',
                'signed_up_with_google' => true,
            ]);
        } else {
            $dirty = false;
            if (($user->name === null || trim($user->name) === '') && $name !== '') {
                $user->name = $name;
                $dirty = true;
            }
            if (($user->phone === null || trim((string) $user->phone) === '') && $phone !== null) {
                $user->phone = $phone;
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
        }

        if ($emailVerified && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        if ($user->is_admin) {
            $user->tokens()->delete();
            $token = $user->createToken('spa', ['*']);

            return response()->json([
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in_minutes' => (int) config('sanctum.expiration', 0),
                'user' => $this->userPayload($user),
                'requires_email_verification' => ! $user->hasVerifiedEmail(),
            ]);
        }

        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended. Contact support if you need help.',
                'account_suspended' => true,
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->tokens()->delete();
            $this->issueEmailVerificationOtp($user);

            return response()->json([
                'message' => 'Please verify your email with the code we sent.',
                'email' => $user->email,
                'requires_email_verification' => true,
            ], 200);
        }

        $user->tokens()->delete();
        $token = $user->createToken('spa', ['*']);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => (int) config('sanctum.expiration', 0),
            'user' => $this->userPayload($user),
            'requires_email_verification' => false,
        ]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        return $this->sendEmailOtp($request);
    }

    /**
     * Send or resend the 6-digit email verification OTP (authenticated).
     */
    public function sendEmailOtp(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }
        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended.',
                'account_suspended' => true,
            ], 403);
        }
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email already verified.']);
        }

        $this->issueEmailVerificationOtp($user);

        return response()->json(['message' => 'Verification code sent to your email.']);
    }

    /**
     * Verify email with OTP (authenticated). Issues a session token after success.
     */
    public function verifyEmailOtp(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }
        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended.',
                'account_suspended' => true,
            ], 403);
        }
        if ($user->hasVerifiedEmail()) {
            $user->tokens()->delete();
            $token = $user->createToken('spa', ['*']);

            return response()->json([
                'message' => 'Email already verified.',
                'verified' => true,
                'user' => $this->userPayload($user),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in_minutes' => (int) config('sanctum.expiration', 0),
            ]);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $this->assertValidEmailOtp($user, $data['code']);

        $user->markEmailAsVerified();
        Cache::forget($this->emailOtpCacheKey($user->id));
        Cache::forget('email_verify_attempts:'.$user->id);

        $user->refresh();

        $user->tokens()->delete();
        $token = $user->createToken('spa', ['*']);

        return response()->json([
            'message' => 'Email verified successfully.',
            'verified' => true,
            'user' => $this->userPayload($user),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => (int) config('sanctum.expiration', 0),
        ]);
    }

    /**
     * Resend OTP using email only (user is not logged in yet).
     */
    public function sendEmailOtpGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc'],
        ]);

        $email = strtolower(trim($data['email']));
        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->hasVerifiedEmail() || $user->is_admin) {
            return response()->json([
                'message' => 'If an unverified account exists for this email, a code has been sent.',
            ]);
        }

        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'If an unverified account exists for this email, a code has been sent.',
            ]);
        }

        $this->issueEmailVerificationOtp($user);

        return response()->json([
            'message' => 'If an unverified account exists for this email, a code has been sent.',
        ]);
    }

    /**
     * Verify OTP using email only; returns API token once email is verified.
     */
    public function verifyEmailOtpGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $email = strtolower(trim($data['email']));
        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired code.'],
            ]);
        }

        if ($user->is_admin) {
            return response()->json(['message' => 'Use staff sign-in.'], 403);
        }

        if (! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended.',
                'account_suspended' => true,
            ], 403);
        }

        if ($user->hasVerifiedEmail()) {
            $user->tokens()->delete();
            $token = $user->createToken('spa', ['*']);

            return response()->json([
                'message' => 'Email already verified.',
                'verified' => true,
                'user' => $this->userPayload($user),
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_in_minutes' => (int) config('sanctum.expiration', 0),
            ]);
        }

        $this->assertValidEmailOtp($user, $data['code']);

        $user->markEmailAsVerified();
        Cache::forget($this->emailOtpCacheKey($user->id));
        Cache::forget('email_verify_attempts:'.$user->id);
        $user->refresh();

        $user->tokens()->delete();
        $token = $user->createToken('spa', ['*']);

        return response()->json([
            'message' => 'Email verified successfully.',
            'verified' => true,
            'user' => $this->userPayload($user),
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => (int) config('sanctum.expiration', 0),
        ]);
    }

    public function verificationStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'verified' => $user?->hasVerifiedEmail() === true,
        ]);
    }

    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::query()->find($id);
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            return response()->json(['message' => 'Invalid verification link.'], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json([
            'message' => 'Email verified successfully.',
            'verified' => true,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user !== null && ! $user->is_admin && $user->isStorefrontSuspended()) {
            return response()->json([
                'message' => 'This account has been suspended.',
                'account_suspended' => true,
            ], 403);
        }

        return response()->json([
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->validated('email')));

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return response()->json([
                'message' => 'If an account exists for this email, a reset link has been sent.',
            ]);
        }

        if ($user->is_admin) {
            return response()->json(['message' => 'Use staff password reset.'], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Please verify your email before resetting your password.',
                'requires_email_verification' => true,
                'email' => $user->email,
            ], 403);
        }

        if ($user->signed_up_with_google) {
            return response()->json([
                'message' => 'This email is linked to a Google sign-in. Use Google sign-in instead of resetting a password.',
                'use_google_sign_in' => true,
            ], 422);
        }

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json([
                'message' => 'Could not send reset link right now. Please try again later.',
            ], 500);
        }

        return response()->json([
            'message' => 'If an account exists for this email, a reset link has been sent.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $email = strtolower(trim((string) $data['email']));

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();
        if ($user !== null) {
            if ($user->is_admin) {
                return response()->json(['message' => 'Use staff password reset.'], 403);
            }
            if (! $user->hasVerifiedEmail()) {
                return response()->json([
                    'message' => 'Please verify your email before resetting your password.',
                    'requires_email_verification' => true,
                    'email' => $user->email,
                ], 403);
            }
            if ($user->signed_up_with_google) {
                return response()->json([
                    'message' => 'This email is linked to a Google sign-in. Use Google sign-in instead.',
                    'use_google_sign_in' => true,
                ], 422);
            }
        }

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'token' => (string) $data['token'],
                'password' => (string) $data['password'],
                'password_confirmation' => (string) ($data['password_confirmation'] ?? $request->input('password_confirmation', '')),
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'signed_up_with_google' => false,
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired reset link.'],
            ]);
        }

        return response()->json([
            'message' => 'Password has been reset. You can now sign in.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_admin' => (bool) $user->is_admin,
            'role' => $user->role,
            'permissions' => AdminPermissions::forRole((string) $user->role),
            'email_verified' => $user->hasVerifiedEmail(),
            'account_suspended' => ! $user->is_admin && $user->isStorefrontSuspended(),
        ];
    }

    private function emailOtpCacheKey(int $userId): string
    {
        return 'email_verify_otp:'.$userId;
    }

    /**
     * @throws ValidationException
     */
    private function assertValidEmailOtp(User $user, string $code): void
    {
        $attemptsKey = 'email_verify_attempts:'.$user->id;
        $attempts = (int) Cache::get($attemptsKey, 0);
        if ($attempts >= 10) {
            throw ValidationException::withMessages([
                'code' => ['Too many incorrect attempts. Request a new code.'],
            ]);
        }

        $cacheKey = $this->emailOtpCacheKey($user->id);
        $expectedHash = Cache::get($cacheKey);
        if ($expectedHash === null || ! hash_equals($expectedHash, hash('sha256', $code))) {
            Cache::put($attemptsKey, $attempts + 1, now()->addMinutes(15));

            throw ValidationException::withMessages([
                'code' => ['Invalid or expired code.'],
            ]);
        }
    }

    private function issueEmailVerificationOtp(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $otp = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        Cache::put(
            $this->emailOtpCacheKey($user->id),
            hash('sha256', $otp),
            now()->addMinutes(15)
        );
        Cache::forget('email_verify_attempts:'.$user->id);

        Mail::to($user->email)->send(new EmailVerificationOtpMail($user, $otp));
    }
}
