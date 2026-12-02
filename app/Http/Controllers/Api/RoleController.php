<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const DEFAULT_ROLES = ['super-admin', 'superadmin', 'support-staff', 'station-manager', 'ev-user'];

    public function index()
    {
        return $this->success(
            Role::where('guard_name', 'admin')
                ->withCount('users')
                ->with('permissions:id,name')
                ->orderBy('name')
                ->paginate(50)
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('guard_name', 'admin')],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'admin')],
        ]);

        $role = DB::transaction(function () use ($validated) {
            $role = Role::create(['name' => $validated['name'], 'guard_name' => 'admin']);
            $role->syncPermissions($validated['permissions'] ?? []);

            return $role;
        });

        return $this->success($role->load('permissions:id,name'), 201);
    }

    public function show(Role $role)
    {
        abort_unless($role->guard_name === 'admin', 404);

        return $this->success($role->load('permissions:id,name'));
    }

    public function update(Request $request, Role $role)
    {
        abort_unless($role->guard_name === 'admin', 404);
        $validated = $request->validate([
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('roles')->ignore($role->id)->where('guard_name', 'admin'),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')->where('guard_name', 'admin')],
        ]);

        DB::transaction(function () use ($validated, $role) {
            if (isset($validated['name'])) {
                abort_if(in_array($role->name, self::DEFAULT_ROLES, true) && $validated['name'] !== $role->name, 409);
                $role->name = $validated['name'];
                $role->save();
            }
            if (array_key_exists('permissions', $validated)) {
                $role->syncPermissions($validated['permissions']);
            }
        });

        return $this->success($role->refresh()->load('permissions:id,name'));
    }

    public function destroy(Role $role)
    {
        abort_unless($role->guard_name === 'admin', 404);
        abort_if(in_array($role->name, self::DEFAULT_ROLES, true), 409, 'Default roles cannot be deleted.');
        abort_if($role->users()->exists(), 409, 'Roles assigned to users cannot be deleted.');
        $role->delete();

        return response()->json([
            'success' => true,
            'message' => 'Role deleted.',
            'data' => null,
        ]);
    }

    private function success(mixed $data, int $status = 200)
    {
        return response()->json([
            'success' => true,
            'message' => null,
            'data' => $data,
        ], $status);
    }
}
