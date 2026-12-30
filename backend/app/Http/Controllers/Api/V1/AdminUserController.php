<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\SessionRevocationService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AdminUserController extends Controller
{
    public function __construct(private readonly SessionRevocationService $sessions) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));
        $paginator = User::query()->with(['roles', 'profile.zone'])->orderBy('id')->paginate($perPage);

        return ApiResponse::success(
            collect($paginator->items())->map(fn (User $user) => UserPayload::from($user, false))->values(),
            200,
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', PasswordRule::min(10)],
            'role' => ['required', Rule::in(['subscriber', 'support_agent', 'analyst', 'supervisor', 'administrator'])],
            'account_kind' => ['nullable', Rule::in(['standard', 'demo'])],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'account_kind' => $validated['account_kind'] ?? 'standard',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $role = Role::query()->where('name', $validated['role'])->firstOrFail();
        $user->roles()->attach($role->id);
        UserProfile::query()->create(['user_id' => $user->id]);

        AuditLogger::record('admin.user_created', $request->user(), User::class, (string) $user->id, [
            'role' => $validated['role'],
        ]);

        return ApiResponse::success(UserPayload::from($user->fresh(['roles', 'profile.zone']), false), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'role' => ['sometimes', Rule::in(['subscriber', 'support_agent', 'analyst', 'supervisor', 'administrator'])],
        ]);

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        if (isset($validated['status'])) {
            $user->status = $validated['status'];
            if ($validated['status'] === 'disabled') {
                $this->sessions->revokeAll($user);
            }
        }

        $user->save();

        if (isset($validated['role'])) {
            $role = Role::query()->where('name', $validated['role'])->firstOrFail();
            $user->roles()->sync([$role->id]);
        }

        AuditLogger::record('admin.user_updated', $request->user(), User::class, (string) $user->id);

        return ApiResponse::success(UserPayload::from($user->fresh(['roles', 'profile.zone']), false));
    }
}
