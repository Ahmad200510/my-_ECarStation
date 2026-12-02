<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

class AdminUserController extends Controller
{
    public function dashboardIndex()
    {
        $staff = User::role(['support-staff', 'station-manager'], 'admin')
            ->with('roles:id,name')
            ->latest()
            ->paginate(15);

        return view('admin.team.index', compact('staff'));
    }

    public function dashboardStore(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone'],
            'role' => ['required', Rule::in(['station-manager', 'support-staff'])],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $staff = DB::transaction(function () use ($validated) {
            $user = User::create([
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'email_verified_at' => now(),
                'status' => 'active',
            ]);

            $user->assignRole($validated['role']);

            return $user;
        });

        return redirect()->route('admin.team.index')
            ->with('success', __('dashboard.staff_created'));
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,suspended'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $admins = User::whereHas('roles', function ($query) {
            $query->whereIn('name', [
                'super-admin',
                'superadmin',
                'support-staff',
                'station-manager',
            ])->where('guard_name', 'admin');
        })
        ->with('roles:id,name')
        ->when(isset($validated['search']), function ($query) use ($validated) {
            $search = $validated['search'];

            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        })
        ->when(isset($validated['status']), function ($query) use ($validated) {
            $query->where('status', $validated['status']);
        })
        ->latest()
        ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => $admins,
        ]);
    }

    /**
     * Create a new admin account.
     * Admin accounts can only be created by an authorized administrator.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email'     => 'required|email|max:255|unique:users,email',
            'phone'     => 'nullable|string|max:20|unique:users,phone',
            'password' => ['required', 'string', 'min:12'],
            'role' => ['required', Rule::exists('roles', 'name')->where('guard_name', 'admin')],
        ]);

        $admin = DB::transaction(function () use ($validated) {
            $admin = User::create([
                'full_name'         => $validated['full_name'],
                'email'             => $validated['email'],
                'phone'             => $validated['phone'] ?? null,
                'password'          => $validated['password'],
                'email_verified_at' => now(),
                'status'            => 'active',
            ]);

            $admin->assignRole(Role::findByName($validated['role'], 'admin'));

            return $admin;
        });
        return response()->json([
            'success' => true,
            'message' => 'Admin account created and verified.',
            'data' => $admin->load('roles:id,name'),
        ], Response::HTTP_CREATED);
    }

    /**
     * Update the roles assigned to an admin account.
     */
    public function updateRoles(Request $request, $id)
    {
        $admin = User::findOrFail($id);

        // Prevent this API from modifying normal users
        if (!$admin->hasAnyRole([
            'super-admin',
            'superadmin',
            'support-staff',
            'station-manager'
        ])) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You cannot modify the roles of a regular user from this interface.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $validated = $request->validate([
            'roles'   => 'required|array|min:1',
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'admin')],
        ]);

        // Prevent the current Super Admin from removing Super Admin
        // privileges from their own account.
        if (
            $request->user()->id === $admin->id &&
            $admin->hasAnyRole(['super-admin', 'superadmin'], 'admin') &&
            !array_intersect(['super-admin', 'superadmin'], $validated['roles'])
        ) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You cannot remove the Super Admin role from your own account.',
            ], Response::HTTP_FORBIDDEN);
        }

        $rolesUpdated = DB::transaction(function () use ($admin, $validated) {
            foreach (['super-admin', 'superadmin'] as $superAdminRole) {
                if (
                    $admin->hasRole($superAdminRole, 'admin') &&
                    !in_array($superAdminRole, $validated['roles'], true) &&
                    User::role($superAdminRole, 'admin')->lockForUpdate()->count() <= 1
                ) {
                    return false;
                }
            }

            $admin->syncRoles($validated['roles']);

            return true;
        });

        if (!$rolesUpdated) {
            return response()->json([
                'success' => false,
                'message' => 'The last super-admin role cannot be removed.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'success' => true,
            'message' => 'User roles updated successfully.',
            'data' => $admin->load('roles:id,name'),
        ]);
    }

    /**
     * Suspend an admin account.
     */
    public function destroy(Request $request, $id)
    {
        $admin = User::findOrFail($id);

        // Prevent an admin from disabling their own account
        if ($request->user()->id === $admin->id) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You cannot delete or disable your own account.',
            ], Response::HTTP_FORBIDDEN);
        }

        $deleted = DB::transaction(function () use ($admin) {
            foreach (['super-admin', 'superadmin'] as $superAdminRole) {
                if (
                    $admin->hasRole($superAdminRole, 'admin') &&
                    User::role($superAdminRole, 'admin')->lockForUpdate()->count() <= 1
                ) {
                    return false;
                }
            }

            $admin->delete();

            return true;
        });

        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'The last super-admin account cannot be deleted.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'success' => true,
            'message' => 'Admin account soft-deleted.',
        ]);
    }
}
