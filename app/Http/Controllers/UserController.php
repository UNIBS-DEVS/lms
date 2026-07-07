<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete course');
        }

        $users = User::orderBy('created_at', 'desc')->get();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete course');
        }

        return view('users.create');
    }

    public function store(Request $request, EmailService $emailService)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete course');
        }

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'mobile'   => 'nullable|string|max:15|unique:users,mobile',
            'password' => 'required|min:8|confirmed',
            'role'     => 'required',
            'status'   => 'required',
        ]);

        $plainPassword = $request->password;

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'mobile'   => $request->mobile,
            'password' => bcrypt($request->password),
            'role'     => $request->role,
            'status'   => $request->status,
        ]);

        $mailData = [
            'name'     => $user->name,
            'email'    => $user->email,
            'password' => $plainPassword,
        ];

        $html = view('emails.welcome_user', $mailData)->render();

        $emailService->send(
            $user->email,
            'Welcome to UNIBS LMS',
            $html
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'User created successfully & email sent.');
    }

    public function show(User $user)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete course');
        }

        return view('users.show', compact('user'));
    }

    public function edit(string $id)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can edit users');
        }

        $user = User::findOrFail($id);
        return view('users.edit', compact('user'));
    }

    public function update(Request $request, string $id, EmailService $emailService)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can edit users');
        }

        $user = User::findOrFail($id);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email,' . $user->id,
            'mobile'   => 'nullable|string|max:15|unique:users,mobile,' . $user->id,
            'role'     => 'required',
            'status'   => 'required',
        ]);

        $emailChanged = $request->email !== $user->email;
        $passwordChanged = filled($request->password);

        $oldEmail = $user->email;
        $newPassword = $request->password;

        $user->update([
            'name'     => $request->name,
            'email'    => $request->email,
            'mobile'   => $request->mobile,
            'role'     => $request->role,
            'status'   => $request->status,
            'password' => $passwordChanged ? Hash::make($newPassword) : $user->password,
        ]);

        // ✅ Email Changed
        if ($emailChanged) {
            $mailData = [
                'name'      => $user->name,
                'old_email' => $oldEmail,
                'new_email' => $user->email,
            ];

            $html = view('emails.email_changed', $mailData)->render();

            $emailService->send(
                $user->email,
                'Email Changed',
                $html
            );
        }

        // ✅ Password Changed
        if ($passwordChanged) {
            $mailData = [
                'name'         => $user->name,
                'email'        => $user->email,
                'new_password' => $newPassword,
            ];

            $html = view('emails.password_changed', $mailData)->render();

            $emailService->send(
                $user->email,
                'Password Changed',
                $html
            );
        }

        return redirect()
            ->route('users.index')
            ->with('success', 'User updated successfully & email sent.');
    }

    public function destroy(User $user, EmailService $emailService)
    {
        if (auth()->user()->role !== 'admin') {
            abort(403, 'Only admin can delete users');
        }

        if (Auth::id() === $user->id) {
            return redirect()->back()
                ->with('error', 'You cannot delete your own account.');
        }

        $mailData = [
            'name'  => $user->name,
            'email' => $user->email,
        ];

        $email = $user->email;

        $user->delete();

        $html = view('emails.account_deleted', $mailData)->render();

        $emailService->send(
            $email,
            'Account Deleted',
            $html
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'User deleted successfully & email sent.');
    }
}
