<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserProfile;
use App\Services\SessionRevocationService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\UserPayload;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private readonly SessionRevocationService $sessions) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)],
            'consent_terms' => ['accepted'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'account_kind' => 'standard',
                'status' => 'active',
            ]);

            $subscriber = Role::query()->where('name', 'subscriber')->firstOrFail();
            $user->roles()->attach($subscriber->id);

            UserProfile::query()->create(['user_id' => $user->id]);
            UserConsent::query()->create([
                'user_id' => $user->id,
                'consent_type' => 'terms',
                'granted' => true,
                'granted_at' => now(),
                'source' => 'register',
            ]);

            return $user;
        });

        event(new Registered($user));
        AuditLogger::record('auth.register', $user, User::class, (string) $user->id);

        return $this->authenticatedResponse($request, $user, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:80'],
            'client' => ['nullable', 'in:mobile,dashboard'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password) || ! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['Identifiants invalides.'],
            ]);
        }

        $client = $validated['client'] ?? ($this->wantsCookieAuth($request) ? 'dashboard' : 'mobile');

        if ($client === 'dashboard' && ! $user->isOperator()) {
            return ApiResponse::error(
                'forbidden',
                'Ce compte n\'a pas accès au dashboard opérateur.',
                403,
            );
        }

        if ($client === 'mobile' && ! $user->isSubscriber() && ! $user->hasRole('administrator')) {
            return ApiResponse::error(
                'forbidden',
                'L\'application mobile est réservée aux comptes abonnés.',
                403,
            );
        }

        $user->forceFill(['last_login_at' => now()])->save();
        AuditLogger::record('auth.login', $user, User::class, (string) $user->id, ['client' => $client]);

        return $this->authenticatedResponse($request, $user, 200, $client);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $this->sessions->revokeCurrentToken($user);
            $bearer = $request->bearerToken();
            if (is_string($bearer) && $bearer !== '') {
                PersonalAccessToken::findToken($bearer)?->delete();
            }
            AuditLogger::record('auth.logout', $user, User::class, (string) $user->id);
        }

        $this->forgetWebSession($request);

        return ApiResponse::success(['logged_out' => true]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->sessions->revokeAll($user);
        AuditLogger::record('auth.logout_all', $user, User::class, (string) $user->id);

        $this->forgetWebSession($request);

        return ApiResponse::success(['logged_out_all' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(UserPayload::from($request->user()));
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        return ApiResponse::success([
            'message' => 'Si un compte existe pour cette adresse, un message de réinitialisation a été préparé.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)],
        ]);

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->sessions->revokeAll($user);
                event(new PasswordReset($user));
                AuditLogger::record('auth.password_reset', $user, User::class, (string) $user->id);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['Le lien de réinitialisation est invalide ou expiré.'],
            ]);
        }

        return ApiResponse::success(['message' => 'Le mot de passe a été réinitialisé. Les sessions précédentes ont été révoquées.']);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::success(['already_verified' => true]);
        }

        $user->sendEmailVerificationNotification();

        return ApiResponse::success(['message' => 'Un message de vérification a été préparé.']);
    }

    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return ApiResponse::error('forbidden', 'Lien de vérification invalide.', 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            AuditLogger::record('auth.email_verified', $user, User::class, (string) $user->id);
        }

        return ApiResponse::success(['email_verified' => true]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken() instanceof PersonalAccessToken
            ? $user->currentAccessToken()->id
            : null;
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        $tokens = $user->tokens()->orderByDesc('last_used_at')->get()->map(fn (PersonalAccessToken $token) => [
            'id' => 'token-'.$token->id,
            'kind' => 'token',
            'name' => $token->name,
            'last_used_at' => optional($token->last_used_at)?->toIso8601String(),
            'created_at' => optional($token->created_at)?->toIso8601String(),
            'current' => $currentTokenId === $token->id,
        ]);

        $cookieSessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($session) => [
                'id' => 'session-'.$session->id,
                'kind' => 'cookie',
                'name' => 'dashboard',
                'last_used_at' => date(DATE_ATOM, (int) $session->last_activity),
                'created_at' => null,
                'current' => $currentSessionId === $session->id,
            ]);

        return ApiResponse::success($tokens->concat($cookieSessions)->values());
    }

    public function revokeSession(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        if (str_starts_with($id, 'token-')) {
            $tokenId = (int) substr($id, 6);
            $deleted = $user->tokens()->where('id', $tokenId)->delete();
            if ($deleted === 0) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
        } elseif (str_starts_with($id, 'session-')) {
            $sessionId = substr($id, 8);
            $deleted = DB::table('sessions')->where('user_id', $user->id)->where('id', $sessionId)->delete();
            if ($deleted === 0) {
                return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
            }
        } else {
            return ApiResponse::error('not_found', 'Cette ressource est introuvable.', 404);
        }

        AuditLogger::record('auth.session_revoked', $user, User::class, (string) $user->id, ['session' => $id]);

        return ApiResponse::success(['revoked' => true]);
    }

    private function authenticatedResponse(Request $request, User $user, int $status, ?string $client = null): JsonResponse
    {
        $client ??= $this->wantsCookieAuth($request) ? 'dashboard' : 'mobile';
        $payload = [
            'user' => UserPayload::from($user->fresh(['roles.permissions', 'profile.zone'])),
            'auth_mode' => $client === 'dashboard' ? 'cookie' : 'token',
        ];

        if ($client === 'dashboard') {
            Auth::guard('web')->login($user);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
        } else {
            $deviceName = $request->string('device_name')->toString() ?: 'mobile';
            $expiration = config('sanctum.expiration');
            $token = $user->createToken(
                $deviceName,
                ['*'],
                $expiration ? now()->addMinutes((int) $expiration) : null,
            );
            $payload['token'] = $token->plainTextToken;
            $payload['token_type'] = 'Bearer';
        }

        return ApiResponse::success($payload, $status);
    }

    private function forgetWebSession(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::forgetGuards();
    }

    private function wantsCookieAuth(Request $request): bool
    {
        if ($request->input('client') === 'dashboard') {
            return true;
        }

        if ($request->input('client') === 'mobile') {
            return false;
        }

        return $request->hasSession() && (
            $request->headers->has('Origin') || $request->headers->has('Referer')
        );
    }
}
