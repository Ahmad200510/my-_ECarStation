<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::whereNotIn('name', ['ev-user'])
            ->where('guard_name', 'admin')
            ->withCount('users')
            ->with('permissions')
            ->latest()
            ->paginate(10);

        return view('admin.roles.index', compact('roles'));
    }

    /**
     * عرض نموذج إضافة دور جديد مع الصلاحيات المتاحة مقسمة حسب الموديول
     */
    public function create()
    {
        // جلب الصلاحيات وتجميعها بناءً على الكلمة الأولى قبل النقطة (مثل: users.create -> users)
        $permissions = Permission::where('guard_name', 'admin')
            ->get()
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0] ?? 'general';
            });

        return view('admin.roles.create', compact('permissions'));
    }

    /**
     * حفظ دور جديد في النظام وتعيين الصلاحيات المحددة له
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255|unique:roles,name,NULL,id,guard_name,admin',
            'permissions'   => 'required|array|min:1',
            'permissions.*' => 'exists:permissions,name',
        ]);

        DB::beginTransaction();
        try {
            // 1. إنشاء الدور مع ربطه بـ guard الأدمن
            $role = Role::create([
                'name'       => $validated['name'],
                'guard_name' => 'admin',
            ]);

            // 2. مزامنة الصلاحيات مع الدور
            $role->syncPermissions($validated['permissions']);

            DB::commit();

            return redirect()->route('admin.roles.index')
                ->with('success', 'تم إضافة الدور وتخصيص الصلاحيات بنجاح.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'حدث خطأ أثناء حفظ بيانات الدور.');
        }
    }

    /**
     * عرض نموذج تعديل دور مسمّى مسبقاً
     */
    public function edit(Role $role)
    {
        // حماية: منع تعديل دور ev-user عبر واجهة الإدارة
        if ($role->name === 'ev-user' || $role->guard_name !== 'admin') {
            abort(404);
        }

        // الصلاحيات التي يملكها هذا الدور حالياً
        $rolePermissions = $role->permissions->pluck('name')->toArray();

        // جميع الصلاحيات مقسمة حسب الموديول
        $permissions = Permission::where('guard_name', 'admin')
            ->get()
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0] ?? 'general';
            });

        return view('admin.roles.edit', compact('role', 'permissions', 'rolePermissions'));
    }

    /**
     * تحديث اسم الدور والصلاحيات المنسوبة إليه
     */
    public function update(Request $request, Role $role)
    {
        if ($role->name === 'ev-user' || $role->guard_name !== 'admin') {
            abort(404);
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->ignore($role->id)->where('guard_name', 'admin')
            ],
            'permissions'   => 'required|array|min:1',
            'permissions.*' => 'exists:permissions,name',
        ]);

        if (
            in_array($role->name, ['super-admin', 'superadmin', 'support-staff', 'station-manager', 'ev-user'], true) &&
            $validated['name'] !== $role->name
        ) {
            return back()->with('error', 'Default role names cannot be changed.');
        }

        DB::beginTransaction();
        try {
            // تحديث اسم الدور
            $role->update([
                'name' => $validated['name'],
            ]);

            // إعادة مزامنة الصلاحيات الجديدة
            $role->syncPermissions($validated['permissions']);

            DB::commit();

            return redirect()->route('admin.roles.index')
                ->with('success', 'role is updated successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'error while updating data.');
        }
    }

    /**
     * حذف دور من النظام
     */
    public function destroy(Role $role)
    {
        // 1. حماية: منع حذف الأدوار الأساسية بالنظام
        if (in_array($role->name, ['super-admin', 'superadmin', 'support-staff', 'station-manager', 'ev-user'], true)) {
            return back()->with('error', 'can not delete main roles.');
        }

        // 2. حماية: منع حذف دور لا يزال مسنداً لمستخدمين
        if ($role->users()->count() > 0) {
            return back()->with('error', "you can't delete this role ({$role->users()->count()}) مستخدم.");
        }

        $role->delete();

        return redirect()->route('admin.roles.index')
            ->with('success', 'role delete it successfully.');
    }
}
