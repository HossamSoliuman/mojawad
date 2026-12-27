<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserRoleRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('roles')
            ->when($request->search, fn ($q) => $q->where(fn ($sub) => $sub
                ->whereLike('name', '%'.$request->search.'%')
                ->orWhereLike('email', '%'.$request->search.'%')))
            ->when($request->role, fn ($q) => $q->whereHas('roles', fn ($sub) => $sub->where('name', $request->role)))
            ->latest()
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();
        $roles = Role::query()->orderBy('id')->get();

        return view('admin.users.index', compact('users', 'roles'));
    }

    public function create()
    {
        $roles = Role::query()->orderBy('id')->get();

        return view('admin.users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => 'required|exists:roles,name',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $user->assignRole($request->role);

        return redirect()->route('admin.users.index')->with('success', 'User created successfully.');
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user)
    {
        $user->syncRoles([$request->role]);

        return back()->with('success', 'Role updated for '.$user->name.'.');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        return back()->with('success', 'User deleted successfully.');
    }
}
