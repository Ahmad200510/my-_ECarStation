<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminPermissionController extends Controller
{
    public function index()
    {
        $roles = Role::with('permissions')->get();
        $permissions = Permission::all();
        $users = User::with('roles')->paginate(10);

        return view('admin.roles.index', compact('roles', 'permissions', 'users'));
    }

    /**
     * تخزين دور جديد وصلاحياته
     */
    public function storeRole(Request $request)
    {
        $request->validate([
            'name' => 'required|unique:roles,name',
            'permissions' => 'array',
        ]);

        $role = Role::create(['name' => $request->name]);

        if ($request->has('permissions')) {
            $role->syncPermissions($request->permissions);
        }

        return redirect()->back()->with('success', 'تم إنشاء الدور وتعيين الصلاحيات بنجاح.');
    }

    /**
     * تحديث صلاحيات دور موجود
     */
    public function updateRole(Request $request, Role $role)
    {
        $request->validate([
            'permissions' => 'array',
        ]);

        $role->syncPermissions($request->permissions ?? []);

        return redirect()->back()->with('success', 'تم تحديث صلاحيات الدور بنجاح.');
    }

    /**
     * تعيين دور لمستخدم محدد
     */
    public function assignRole(Request $request, User $user)
    {
        $request->validate([
            'role' => 'required|exists:roles,name',
        ]);

        $user->syncRoles([$request->role]);

        return redirect()->back()->with('success', 'تم تحديث دور المستخدم بنجاح.');
    }
}
