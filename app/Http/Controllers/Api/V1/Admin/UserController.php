<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    public function __construct(private AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $users = User::with(['roles', 'candidateProfile.profession', 'candidateProfile.specialty'])
            ->when($request->filled('search'), fn($q) =>
                $q->where(function ($q) use ($request) {
                    $q->where('name',  'like', "%{$request->search}%")
                      ->orWhere('email', 'like', "%{$request->search}%")
                      ->orWhere('phone', 'like', "%{$request->search}%");
                })
            )
            ->when($request->filled('role'), fn($q) => $q->role($request->role))
            ->when($request->filled('active'), fn($q) => $q->where('active', $request->active))
            ->orderByDesc('created_at')
            ->paginate(25);

        return $this->success(
            UserResource::collection($users),
            'Users retrieved',
            200,
            [
                'total'        => $users->total(),
                'last_page'    => $users->lastPage(),
                'current_page' => $users->currentPage(),
                'per_page'     => $users->perPage(),
            ]
        );
    }

    public function show(User $user): JsonResponse
    {
        return $this->success(new UserResource(
            $user->load('candidateProfile.profession', 'roles', 'activeSubscription.plan')
        ));
    }

    public function toggleActive(Request $request, User $user): JsonResponse
    {
        $user->update(['active' => ! $user->active]);
        $this->audit->log('admin.user.toggled_active', $request->user()->id, $user,
            ['active' => ! $user->active], ['active' => $user->active]);

        return $this->success(['active' => $user->active], 'User status updated');
    }

    public function assignRole(Request $request, User $user): JsonResponse
    {
        $request->validate(['role' => ['required', 'string', 'exists:roles,name']]);

        $user->syncRoles([$request->role]);
        $this->audit->log('admin.user.role_assigned', $request->user()->id, $user,
            [], ['role' => $request->role]);

        return $this->success(null, 'Role assigned');
    }
}
