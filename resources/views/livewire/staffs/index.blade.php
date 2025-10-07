<?php

use Livewire\Volt\Component;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;

new class extends Component {
    public $users;
    public $roles;
    public $name;
    public $email;
    public $password;
    public $password_confirmation;
    public $selectedRoles = [];

    // Modal states
    public $showCreateUserModal = false;
    public $showEditUserModal = false;
    public $showViewUserModal = false;
    public $showActivityLogModal = false;
    public $selectedUser = null;
    public $editingUserId = null;
    public $userActivities = [];

    // Search and filters
    public $search = '';
    public $roleFilter = '';

    public function mount()
    {
        $this->users = User::with('roles')->latest()->get();
        $this->roles = Role::all();
    }

    public function getFilteredUsersProperty()
    {
        return User::with('roles')
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', '%' . $this->search . '%')->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->roleFilter, function ($query) {
                $query->whereHas('roles', function ($q) {
                    $q->where('name', $this->roleFilter);
                });
            })
            ->latest()
            ->get();
    }

    public function createUser()
    {
        $this->validate([
            'name' => 'required|min:3|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
            'selectedRoles' => 'required|array|min:1',
        ]);

        $user = User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => Hash::make($this->password),
            'is_active' => true,
        ]);

        $user->syncRoles($this->selectedRoles);

        // Log the user creation activity
        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties([
                'roles' => $this->selectedRoles,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('created');

        $this->resetCreateForm();
        $this->users = User::with('roles')->latest()->get();
        $this->dispatch('user-created');

        flash()->success('User created successfully!', [
            'timeout' => 10000,
            'position' => 'bottom-right',
            'closeButton' => true,
        ]);
    }

    public function editUser($userId)
    {
        $user = User::with('roles')->findOrFail($userId);
        $this->editingUserId = $userId;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->selectedRoles = $user->roles->pluck('name')->toArray();
        $this->showEditUserModal = true;
    }

    public function updateUser()
    {
        $this->validate([
            'name' => 'required|min:3|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($this->editingUserId)],
            'password' => 'nullable|min:8|confirmed',
            'selectedRoles' => 'required|array|min:1',
        ]);

        $user = User::findOrFail($this->editingUserId);
        $oldRoles = $user->roles->pluck('name')->toArray();

        $updateData = [
            'name' => $this->name,
            'email' => $this->email,
        ];

        if ($this->password) {
            $updateData['password'] = Hash::make($this->password);
        }

        $user->update($updateData);
        $user->syncRoles($this->selectedRoles);

        // Log the user update activity
        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties([
                'old_roles' => $oldRoles,
                'new_roles' => $this->selectedRoles,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('updated');

        $this->cancelEdit();
        $this->users = User::with('roles')->latest()->get();
        $this->dispatch('user-updated');

        flash()->success('User updated successfully!', [
            'timeout' => 10000,
            'position' => 'bottom-right',
            'closeButton' => true,
        ]);
    }

    public function viewUser($userId)
    {
        $this->selectedUser = User::with('roles')->findOrFail($userId);
        $this->showViewUserModal = true;
    }

    public function viewActivityLog($userId)
    {
        $this->selectedUser = User::findOrFail($userId);

        // Use get() to return a Collection instead of converting to array
        $this->userActivities = Activity::where('subject_type', User::class)
            ->where('subject_id', $userId)
            ->orWhere(function ($query) use ($userId) {
                $query->where('causer_type', User::class)->where('causer_id', $userId);
            })
            ->with('causer')
            ->latest()
            ->limit(50)
            ->get(); // Remove ->toArray() if you have it

        $this->showActivityLogModal = true;
    }

    public function cancelEdit()
    {
        $this->editingUserId = null;
        $this->reset(['name', 'email', 'password', 'password_confirmation', 'selectedRoles']);
        $this->showEditUserModal = false;
    }

    public function closeCreateModal()
    {
        $this->showCreateUserModal = false;
        $this->reset(['name', 'email', 'password', 'password_confirmation', 'selectedRoles']);
    }

    public function closeViewModal()
    {
        $this->showViewUserModal = false;
        $this->selectedUser = null;
    }

    public function closeActivityLogModal()
    {
        $this->showActivityLogModal = false;
        $this->selectedUser = null;
        $this->userActivities = [];
    }

    public function deleteUser($userId)
    {
        $user = User::findOrFail($userId);

        // Prevent deletion of own account
        if ($user->id === auth()->id()) {
            flash()->error('You cannot delete your own account!', [
                'timeout' => 10000,
                'position' => 'bottom-right',
                'closeButton' => true,
            ]);
            return;
        }

        // Log the user deletion activity before deleting
        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties([
                'deleted_user' => $user->toArray(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('deleted');

        $user->delete();
        $this->users = User::with('roles')->latest()->get();
        $this->dispatch('user-deleted');

        flash()->success('User deleted successfully!', [
            'timeout' => 10000,
            'position' => 'bottom-right',
            'closeButton' => true,
        ]);
    }

    public function resetCreateForm()
    {
        $this->reset(['name', 'email', 'password', 'password_confirmation', 'selectedRoles', 'showCreateUserModal']);
    }

    public function toggleUserStatus($userId)
    {
        $user = User::findOrFail($userId);
        $oldStatus = $user->is_active;
        $newStatus = !$user->is_active;

        $user->update(['is_active' => $newStatus]);

        // Log the status change activity
        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties([
                'old_status' => $oldStatus ? 'Active' : 'Inactive',
                'new_status' => $newStatus ? 'Active' : 'Inactive',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log('status_changed');

        $this->users = User::with('roles')->latest()->get();

        flash()->success('User status updated successfully!', [
            'timeout' => 10000,
            'position' => 'bottom-right',
            'closeButton' => true,
        ]);
    }
}; ?>

<div>
    <div>
        <!-- Flash Messages -->
        @if (session()->has('message'))
            <div class="bg-green-500 text-white p-4 rounded-lg mb-6">
                {{ session('message') }}
            </div>
        @endif

        @if (session()->has('error'))
            <div class="bg-red-500 text-white p-4 rounded-lg mb-6">
                {{ session('error') }}
            </div>
        @endif

        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold dark:text-white">User Management</h1>
            <button wire:click="$set('showCreateUserModal', true)"
                class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                Create User
            </button>
        </div>

        <!-- Search and Filters -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg p-6 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">Search Users</label>
                    <input type="text" wire:model.live="search"
                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Search by name, email, or phone...">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">Filter by
                        Role</label>
                    <select wire:model.live="roleFilter"
                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">All Roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->name }}">{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Users Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg p-6 mb-6">
            <h2 class="text-lg font-semibold mb-4 dark:text-white">Users List</h2>

            @if ($this->filteredUsers->count() > 0)
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-600">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    User
                                </th>
                                {{-- <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Contact Info
                                </th> --}}
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Roles
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Status
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-right text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-600">
                            @foreach ($this->filteredUsers as $user)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="flex-shrink-0 h-10 w-10">
                                                <div
                                                    class="h-10 w-10 rounded-full bg-gray-300 dark:bg-gray-600 flex items-center justify-center">
                                                    <span class="text-gray-600 dark:text-gray-300 font-medium">
                                                        {{ strtoupper(substr($user->name, 0, 1)) }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-gray-900 dark:text-white">
                                                    {{ $user->name }}
                                                </div>
                                                <div class="text-sm text-gray-500 dark:text-gray-400">
                                                    Joined {{ $user->created_at->format('M j, Y') }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    {{-- <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-gray-900 dark:text-white">{{ $user->email }}</div>
                                        @if ($user->phone_number)
                                            <div class="text-sm text-gray-500 dark:text-gray-400">{{ $user->phone_number }}</div>
                                        @endif
                                    </td> --}}

                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($user->roles as $role)
                                                <span
                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100 capitalize">
                                                    {{ $role->name }}
                                                </span>
                                            @endforeach
                                            @if ($user->roles->isEmpty())
                                                <span class="text-sm text-gray-500 dark:text-gray-400">No roles</span>
                                            @endif
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <label class="relative inline-flex items-center cursor-pointer">
                                            <input type="checkbox" wire:change="toggleUserStatus({{ $user->id }})"
                                                class="sr-only peer" {{ $user->is_active ? 'checked' : '' }}>
                                            <div
                                                class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4
                    peer-focus:ring-blue-300 dark:peer-focus:ring-blue-800 rounded-full peer
                    dark:bg-gray-700 peer-checked:after:translate-x-full
                    peer-checked:after:border-white after:content-[''] after:absolute
                    after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300
                    after:border after:rounded-full after:h-5 after:w-5 after:transition-all
                    dark:border-gray-600 peer-checked:bg-blue-600">
                                            </div>
                                            <span class="ml-3 text-sm font-medium text-gray-900 dark:text-gray-300">
                                                {{ $user->is_active ? 'Active' : 'Inactive' }}
                                            </span>
                                        </label>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <div class="flex justify-end space-x-3">
                                            <button wire:click="viewUser({{ $user->id }})"
                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button wire:click="viewActivityLog({{ $user->id }})"
                                                class="text-purple-600 hover:text-green-900 dark:text-purple-400 dark:hover:text-purple-300">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                            </button> <button wire:click="editUser({{ $user->id }})"
                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </button>
                                            @if ($user->id !== auth()->id())
                                                <button wire:click="deleteUser({{ $user->id }})"
                                                    wire:confirm="Are you sure you want to delete this user?"
                                                    class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            @else
                                                <span class="text-gray-400 dark:text-gray-500 cursor-not-allowed">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-8">
                    <p class="text-gray-500 dark:text-gray-400">No users found.</p>
                </div>
            @endif
        </div>

        <!-- Create User Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showCreateUserModal') }" x-show="open" x-on:keydown.escape.window="open = false"
            class="fixed inset-0 z-50 overflow-hidden" style="display: none;">
            <!-- Overlay -->
            <div x-show="open" x-transition:enter="ease-in-out duration-500" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in-out duration-500"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="absolute inset-0 bg-gray-500 dark:bg-gray-900 bg-opacity-75 transition-opacity"
                x-on:click="open = false">
            </div>

            <!-- Modal Panel -->
            <div class="fixed inset-y-0 right-0 pl-10 max-w-full flex">
                <div x-show="open" x-transition:enter="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                    x-transition:leave="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                    class="w-screen max-w-2xl">
                    <div class="h-full flex flex-col bg-white dark:bg-gray-800 shadow-xl">
                        <!-- Header -->
                        <div
                            class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                Create New User
                            </h2>
                            <button wire:click="closeCreateModal"
                                class="text-gray-400 hover:text-gray-500 dark:hover:text-gray-300">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="flex-1 overflow-y-auto">
                            <div class="px-6 py-4">
                                <form wire:submit="createUser">
                                    <div class="space-y-6">
                                        <!-- Basic Information -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Basic
                                                Information</h3>
                                            <div class="grid grid-cols-1 gap-4">
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Full Name *
                                                    </label>
                                                    <input type="text" wire:model="name"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Enter full name">
                                                    @error('name')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Email Address *
                                                    </label>
                                                    <input type="email" wire:model="email"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Enter email address">
                                                    @error('email')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                {{-- <div>
                                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Phone Number
                                                    </label>
                                                    <input type="text" wire:model="phone_number"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Enter phone number">
                                                    @error('phone_number')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div> --}}
                                            </div>
                                        </div>

                                        <!-- Password -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Security
                                            </h3>
                                            <div class="grid grid-cols-1 gap-4">
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Password *
                                                    </label>
                                                    <input type="password" wire:model="password"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Enter password">
                                                    @error('password')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Confirm Password *
                                                    </label>
                                                    <input type="password" wire:model="password_confirmation"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Confirm password">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Roles -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Roles *
                                            </h3>
                                            <div class="space-y-2">
                                                @foreach ($roles as $role)
                                                    <label class="inline-flex items-center">
                                                        <input type="checkbox" wire:model="selectedRoles"
                                                            value="{{ $role->name }}"
                                                            class="form-checkbox dark:bg-gray-700 dark:border-gray-600 text-blue-500">
                                                        <span
                                                            class="ml-2 text-gray-700 dark:text-gray-200">{{ $role->name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error('selectedRoles')
                                                <span class="text-red-500 text-xs">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div
                                        class="flex justify-end space-x-3 pt-6 border-t border-gray-200 dark:border-gray-700 mt-6">
                                        <button type="button" wire:click="closeCreateModal"
                                            class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                                            Cancel
                                        </button>
                                        <button type="submit"
                                            class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                                            Create User
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit User Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showEditUserModal') }" x-show="open" x-on:keydown.escape.window="open = false"
            class="fixed inset-0 z-50 overflow-hidden" style="display: none;">
            <!-- Overlay -->
            <div x-show="open" x-transition:enter="ease-in-out duration-500" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in-out duration-500"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="absolute inset-0 bg-gray-500 dark:bg-gray-900 bg-opacity-75 transition-opacity"
                x-on:click="open = false">
            </div>

            <!-- Modal Panel -->
            <div class="fixed inset-y-0 right-0 pl-10 max-w-full flex">
                <div x-show="open" x-transition:enter="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                    x-transition:leave="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                    class="w-screen max-w-2xl">
                    <div class="h-full flex flex-col bg-white dark:bg-gray-800 shadow-xl">
                        <!-- Header -->
                        <div
                            class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                Edit User
                            </h2>
                            <button wire:click="cancelEdit"
                                class="text-gray-400 hover:text-gray-500 dark:hover:text-gray-300">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="flex-1 overflow-y-auto">
                            <div class="px-6 py-4">
                                <form wire:submit="updateUser">
                                    <div class="space-y-6">
                                        <!-- Basic Information -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Basic
                                                Information</h3>
                                            <div class="grid grid-cols-1 gap-4">
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Full Name *
                                                    </label>
                                                    <input type="text" wire:model="name"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    @error('name')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Email Address *
                                                    </label>
                                                    <input type="email" wire:model="email"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    @error('email')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                {{-- <div>
                                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Phone Number
                                                    </label>
                                                    <input type="text" wire:model="phone_number"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    @error('phone_number')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div> --}}
                                            </div>
                                        </div>

                                        <!-- Password -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Security
                                            </h3>
                                            <div class="grid grid-cols-1 gap-4">
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        New Password (leave blank to keep current)
                                                    </label>
                                                    <input type="password" wire:model="password"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Enter new password">
                                                    @error('password')
                                                        <span class="text-red-500 text-xs">{{ $message }}</span>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                        Confirm New Password
                                                    </label>
                                                    <input type="password" wire:model="password_confirmation"
                                                        class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                        placeholder="Confirm new password">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Roles -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Roles *
                                            </h3>
                                            <div class="space-y-2">
                                                @foreach ($roles as $role)
                                                    <label class="inline-flex items-center">
                                                        <input type="checkbox" wire:model="selectedRoles"
                                                            value="{{ $role->name }}"
                                                            class="form-checkbox dark:bg-gray-700 dark:border-gray-600 text-blue-500">
                                                        <span
                                                            class="ml-2 text-gray-700 dark:text-gray-200">{{ $role->name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error('selectedRoles')
                                                <span class="text-red-500 text-xs">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div
                                        class="flex justify-end space-x-3 pt-6 border-t border-gray-200 dark:border-gray-700 mt-6">
                                        <button type="button" wire:click="cancelEdit"
                                            class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                                            Cancel
                                        </button>
                                        <button type="submit"
                                            class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">
                                            Update User
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- View User Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showViewUserModal') }" x-show="open" x-on:keydown.escape.window="open = false"
            class="fixed inset-0 z-50 overflow-hidden" style="display: none;">
            <!-- Overlay -->
            <div x-show="open" x-transition:enter="ease-in-out duration-500" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in-out duration-500"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="absolute inset-0 bg-gray-500 dark:bg-gray-900 bg-opacity-75 transition-opacity"
                x-on:click="open = false">
            </div>

            <!-- Modal Panel -->
            <div class="fixed inset-y-0 right-0 pl-10 max-w-full flex">
                <div x-show="open" x-transition:enter="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                    x-transition:leave="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                    class="w-screen max-w-2xl">
                    <div class="h-full flex flex-col bg-white dark:bg-gray-800 shadow-xl">
                        <!-- Header -->
                        <div
                            class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                User Details
                            </h2>
                            <button wire:click="closeViewModal"
                                class="text-gray-400 hover:text-gray-500 dark:hover:text-gray-300">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="flex-1 overflow-y-auto">
                            <div class="px-6 py-4">
                                @if ($selectedUser)
                                    <div class="space-y-6">
                                        <!-- User Information -->
                                        <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                            <div class="flex items-center space-x-4 mb-4">
                                                <div class="flex-shrink-0">
                                                    <div
                                                        class="h-16 w-16 rounded-full bg-gray-300 dark:bg-gray-600 flex items-center justify-center">
                                                        <span
                                                            class="text-gray-600 dark:text-gray-300 font-medium text-lg">
                                                            {{ strtoupper(substr($selectedUser->name, 0, 1)) }}
                                                        </span>
                                                    </div>
                                                </div>
                                                <div>
                                                    <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                                        {{ $selectedUser->name }}
                                                    </h3>
                                                    <p class="text-sm text-gray-500 dark:text-gray-400">
                                                        {{ $selectedUser->email }}
                                                    </p>
                                                    {{-- @if ($selectedUser->phone_number)
                                                        <p class="text-sm text-gray-500 dark:text-gray-400">
                                                            {{ $selectedUser->phone_number }}
                                                        </p>
                                                    @endif --}}
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Status</label>
                                                    <p class="text-sm">
                                                        <span
                                                            class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $selectedUser->is_active ? 'bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100' : 'bg-red-100 text-red-800 dark:bg-red-800 dark:text-red-100' }}">
                                                            {{ $selectedUser->is_active ? 'Active' : 'Inactive' }}
                                                        </span>
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Date
                                                        Joined</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedUser->created_at->format('M j, Y') }}
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Last
                                                        Updated</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedUser->updated_at->format('M j, Y') }}
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Email
                                                        Verified</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedUser->email_verified_at ? $selectedUser->email_verified_at->format('M j, Y') : 'Not verified' }}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Roles -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">Assigned
                                                Roles</h3>
                                            @if ($selectedUser->roles->count() > 0)
                                                <div class="flex flex-wrap gap-2">
                                                    @foreach ($selectedUser->roles as $role)
                                                        <span
                                                            class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100 capitalize">
                                                            {{ $role->name }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @else
                                                <p class="text-gray-500 dark:text-gray-400">No roles assigned.</p>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Close Button -->
                                    <div
                                        class="flex justify-end pt-6 border-t border-gray-200 dark:border-gray-700 mt-6">
                                        <button type="button" wire:click="closeViewModal"
                                            class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                                            Close
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Activity Log Modal -->
        <div x-data="{ open: @entangle('showActivityLogModal') }" x-show="open" x-on:keydown.escape.window="open = false"
            class="fixed inset-0 z-50 overflow-hidden" style="display: none;">
            <!-- Overlay -->
            <div x-show="open" x-transition:enter="ease-in-out duration-500" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in-out duration-500"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="absolute inset-0 bg-gray-500 dark:bg-gray-900 bg-opacity-75 transition-opacity"
                x-on:click="open = false">
            </div>

            <!-- Modal Panel -->
            <div class="fixed inset-y-0 right-0 pl-10 max-w-full flex">
                <div x-show="open" x-transition:enter="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                    x-transition:leave="transform transition ease-in-out duration-500 sm:duration-700"
                    x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                    class="w-screen max-w-4xl">
                    <div class="h-full flex flex-col bg-white dark:bg-gray-800 shadow-xl">
                        <!-- Header -->
                        <div
                            class="flex items-center justify-between px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                                Activity Log - {{ $selectedUser->name ?? '' }}
                            </h2>
                            <button wire:click="closeActivityLogModal"
                                class="text-gray-400 hover:text-gray-500 dark:hover:text-gray-300">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Content -->
                        <div class="flex-1 overflow-y-auto">
                            <div class="px-6 py-4">
                                @if (!empty($userActivities) && (is_countable($userActivities) ? count($userActivities) : 0) > 0)
                                    <div class="space-y-4">
                                        @foreach ($userActivities as $activity)
                                            <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                                <div class="flex justify-between items-start mb-2">
                                                    <div class="flex items-center space-x-2">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                    @if ($activity->description == 'created') bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100
                                                    @elseif($activity->description == 'updated') bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100
                                                    @elseif($activity->description == 'deleted') bg-red-100 text-red-800 dark:bg-red-800 dark:text-red-100
                                                    @elseif($activity->description == 'status_changed') bg-yellow-100 text-yellow-800 dark:bg-yellow-800 dark:text-yellow-100
                                                    @else bg-gray-100 text-gray-800 dark:bg-gray-600 dark:text-gray-100 @endif">
                                                            {{ str_replace('_', ' ', ucfirst($activity->description)) }}
                                                        </span>
                                                        @if ($activity->causer)
                                                            <span class="text-sm text-gray-600 dark:text-gray-400">
                                                                by {{ $activity->causer->name }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <span class="text-sm text-gray-500 dark:text-gray-400">
                                                        {{ $activity->created_at->format('M j, Y g:i A') }}
                                                    </span>
                                                </div>

                                                @if ($activity->properties && count($activity->properties) > 0)
                                                    <div class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                                                        @foreach ($activity->properties as $key => $value)
                                                            @if (!in_array($key, ['ip_address', 'user_agent']))
                                                                <div>
                                                                    <strong>{{ str_replace('_', ' ', ucfirst($key)) }}:</strong>
                                                                    @if (is_array($value))
                                                                        {{ implode(', ', $value) }}
                                                                    @else
                                                                        {{ $value }}
                                                                    @endif
                                                                </div>
                                                            @endif
                                                        @endforeach
                                                    </div>
                                                @endif

                                                <div class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                                    IP: {{ $activity->properties['ip_address'] ?? 'N/A' }}
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="text-center py-8">
                                        <p class="text-gray-500 dark:text-gray-400">No activity logs found.</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
