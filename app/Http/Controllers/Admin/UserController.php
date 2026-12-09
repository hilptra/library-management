<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = User::where('role', 'member');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $users = $query->latest()
            ->paginate(10)
            ->appends($request->query());

        return view('admin.user.index', compact('users'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Pastikan target user adalah member dan bukan akun admin yang sedang login.
     */
    private function ensureManageableMember(User $user): void
    {
        if ($user->id === Auth::id() || $user->role !== 'member') {
            abort(403, 'Anda tidak memiliki akses untuk mengelola akun ini.');
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        $this->ensureManageableMember($user);

        $user->load('loans.bookCopy.book');

        $loanStats = [
            'total' => $user->loans->count(),
            'borrowed' => $user->loans->where('status', 'borrowed')->count(),
            'returned' => $user->loans->where('status', 'returned')->count(),
            'totalFine' => $user->loans->sum('fine_amount'),
        ];

        return view('admin.user.show', compact('user', 'loanStats'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $this->ensureManageableMember($user);

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        $user->update([
            'name' => $request->name,
            'phone' => $request->phone,
        ]);

        return back()->with('success', 'Data member berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        //
    }

    public function toggleStatus(User $user)
    {
        $this->ensureManageableMember($user);

        $newStatus = $user->status === 'active' ? 'suspended' : 'active';
        $user->status = $newStatus;
        $user->save();

        $message = $newStatus === 'suspended'
            ? 'Member berhasil di-suspend.'
            : 'Member berhasil diaktifkan kembali.';

        return back()->with('success', $message);
    }
}
