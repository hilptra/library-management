<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMemberRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = User::members();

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
     * Display the specified resource.
     */
    public function show(User $user)
    {
        Gate::authorize('manageMember', $user);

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
    public function update(UpdateMemberRequest $request, User $user)
    {
        Gate::authorize('manageMember', $user);

        $user->update($request->validated());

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
        Gate::authorize('manageMember', $user);

        $newStatus = $user->status === 'active' ? 'suspended' : 'active';
        $user->status = $newStatus;
        $user->save();

        Log::info('Status akun member diubah oleh admin.', [
            'target_user_id' => $user->id,
            'new_status' => $newStatus,
            'actor_id' => Auth::id(),
        ]);

        $message = $newStatus === 'suspended'
            ? 'Member berhasil di-suspend.'
            : 'Member berhasil diaktifkan kembali.';

        return back()->with('success', $message);
    }
}
