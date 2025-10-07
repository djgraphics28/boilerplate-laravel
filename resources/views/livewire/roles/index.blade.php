<?php

use Livewire\Volt\Component;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Validation\Rule;

new class extends Component {
    public $roles;
    public $permissions;
    public $name;
    public $selectedPermissions = [];
    public $search = '';
    public $editingRoleId = null;
    public $editName = '';
    public $editSelectedPermissions = [];
    public $permissionName = '';
    public $permissionGroup = '';
    public $showPermissionModal = false;
    public $selectedRoleForPermissions = null;
    public $editSearch = '';

    // Modal states
    public $showCreateRoleModal = false;
    public $showEditRoleModal = false;
    public $showViewRoleModal = false;
    public $selectedRole = null;

    public function mount()
    {
        $this->roles = Role::with('permissions')->get();
        $this->permissions = Permission::all();
    }

    public function getGroupedPermissionsProperty()
    {
        return $this->permissions
            ->filter(function ($permission) {
                return str_contains(strtolower($permission->name), strtolower($this->search));
            })
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0] ?? 'Other';
            });
    }

    public function getEditGroupedPermissionsProperty()
    {
        return $this->permissions
            ->filter(function ($permission) {
                return str_contains(strtolower($permission->name), strtolower($this->editSearch));
            })
            ->groupBy(function ($permission) {
                return explode('.', $permission->name)[0] ?? 'Other';
            });
    }

    public function createRole()
    {
        $this->validate([
            'name' => 'required|min:3|unique:roles,name',
            'selectedPermissions' => 'required|array|min:1',
        ]);

        $role = Role::create(['name' => $this->name]);
        $role->syncPermissions($this->selectedPermissions);

        $this->reset(['name', 'selectedPermissions', 'showCreateRoleModal']);
        $this->roles = Role::with('permissions')->get();
        $this->dispatch('role-created');

        session()->flash('message', 'Role created successfully!');
    }

    public function editRole($roleId)
    {
        $role = Role::with('permissions')->findOrFail($roleId);
        $this->editingRoleId = $roleId;
        $this->editName = $role->name;
        $this->editSelectedPermissions = $role->permissions->pluck('name')->toArray();
        $this->editSearch = '';
        $this->showEditRoleModal = true;
    }

    public function updateRole()
    {
        $this->validate([
            'editName' => ['required', 'min:3', Rule::unique('roles', 'name')->ignore($this->editingRoleId)],
            'editSelectedPermissions' => 'required|array|min:1',
        ]);

        $role = Role::findOrFail($this->editingRoleId);
        $role->update(['name' => $this->editName]);
        $role->syncPermissions($this->editSelectedPermissions);

        $this->cancelEdit();
        $this->roles = Role::with('permissions')->get();
        $this->dispatch('role-updated');

        flash()->success('Role updated successfully!', [
            'timeout' => 10000, // Display for 10 seconds
            'position' => 'bottom-right',
            'closeButton' => true,
        ]);
    }

    public function viewRole($roleId)
    {
        $this->selectedRole = Role::with('permissions')->findOrFail($roleId);
        $this->showViewRoleModal = true;
    }

    public function cancelEdit()
    {
        $this->editingRoleId = null;
        $this->editName = '';
        $this->editSelectedPermissions = [];
        $this->editSearch = '';
        $this->showEditRoleModal = false;
    }

    public function closeCreateModal()
    {
        $this->showCreateRoleModal = false;
        $this->reset(['name', 'selectedPermissions']);
    }

    public function closeViewModal()
    {
        $this->showViewRoleModal = false;
        $this->selectedRole = null;
    }

    public function deleteRole($roleId)
    {
        $role = Role::findOrFail($roleId);

        // Prevent deletion of admin role
        if ($role->name === 'admin') {
            session()->flash('error', 'Cannot delete admin role!');
            return;
        }

        $role->delete();
        $this->roles = Role::with('permissions')->get();
        $this->dispatch('role-deleted');

        session()->flash('message', 'Role deleted successfully!');
    }

    public function createPermission()
    {
        $this->validate([
            'permissionName' => 'required|min:3|unique:permissions,name',
            'permissionGroup' => 'required|min:2',
        ]);

        $permissionName = strtolower($this->permissionGroup) . '.' . strtolower($this->permissionName);

        Permission::create(['name' => $permissionName]);

        $this->reset(['permissionName', 'permissionGroup', 'showPermissionModal']);
        $this->permissions = Permission::all();
        $this->dispatch('permission-created');

        session()->flash('message', 'Permission created successfully!');
    }

    public function deletePermission($permissionId)
    {
        $permission = Permission::findOrFail($permissionId);
        $permission->delete();

        $this->permissions = Permission::all();
        $this->dispatch('permission-deleted');

        session()->flash('message', 'Permission deleted successfully!');
    }

    public function selectAllEditPermissions($group)
    {
        $groupPermissions = $this->permissions
            ->filter(function ($permission) use ($group) {
                $permissionGroup = explode('.', $permission->name)[0] ?? 'Other';
                return $permissionGroup === $group;
            })
            ->pluck('name')
            ->toArray();

        // Merge with existing selected permissions, avoiding duplicates
        $this->editSelectedPermissions = array_unique(array_merge($this->editSelectedPermissions, $groupPermissions));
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
            <h1 class="text-2xl font-bold dark:text-white">Advanced Role Management</h1>
            <div class="flex space-x-3">
                <button wire:click="$set('showPermissionModal', true)"
                    class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:ring-2 focus:ring-green-500">
                    Create Permission
                </button>
                <button wire:click="$set('showCreateRoleModal', true)"
                    class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                    Create Role
                </button>
            </div>
        </div>

        <!-- Roles Table -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg p-6 mb-6">
            <h2 class="text-lg font-semibold mb-4 dark:text-white">Roles List</h2>

            @if ($roles->count() > 0)
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-600">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Role Name
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Permissions Count
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Permissions
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-200 uppercase tracking-wider">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-600">
                            @foreach ($roles as $role)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900 dark:text-white">
                                            {{ $role->name }}
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full
                                            {{ $role->permissions->count() > 0 ? 'bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800 dark:text-yellow-100' }}">
                                            {{ $role->permissions->count() }} permissions
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1 max-w-md">
                                            @foreach ($role->permissions->take(3) as $permission)
                                                <span
                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100">
                                                    {{ $permission->name }}
                                                </span>
                                            @endforeach
                                            @if ($role->permissions->count() > 3)
                                                <span
                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-600 dark:text-gray-200">
                                                    +{{ $role->permissions->count() - 3 }} more
                                                </span>
                                            @endif
                                            @if ($role->permissions->count() === 0)
                                                <span class="text-sm text-gray-500 dark:text-gray-400">No
                                                    permissions</span>
                                            @endif
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <div class="flex space-x-2">
                                            <button wire:click="viewRole({{ $role->id }})"
                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                View
                                            </button>
                                            <button wire:click="editRole({{ $role->id }})"
                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                Edit
                                            </button>
                                            @if ($role->name !== 'admin')
                                                <button wire:click="deleteRole({{ $role->id }})"
                                                    wire:confirm="Are you sure you want to delete this role?"
                                                    class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                    Delete
                                                </button>
                                            @else
                                                <span
                                                    class="text-gray-400 dark:text-gray-500 cursor-not-allowed">Delete</span>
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
                    <p class="text-gray-500 dark:text-gray-400">No roles found. Create your first role above.</p>
                </div>
            @endif
        </div>

        <!-- Permission Management -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-lg p-6">
            <h2 class="text-lg font-semibold mb-4 dark:text-white">Permission Management</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($this->groupedPermissions as $group => $permissions)
                    <div class="border dark:border-gray-600 rounded-lg p-4">
                        <h3 class="font-bold text-gray-700 dark:text-gray-200 mb-3 flex justify-between items-center">
                            <span>{{ ucfirst($group) }}</span>
                            <span
                                class="text-xs bg-gray-200 dark:bg-gray-600 px-2 py-1 rounded">{{ $permissions->count() }}</span>
                        </h3>
                        <div class="space-y-2">
                            @foreach ($permissions as $permission)
                                <div class="flex justify-between items-center p-2 border dark:border-gray-600 rounded">
                                    <span
                                        class="text-sm text-gray-700 dark:text-gray-200">{{ $permission->name }}</span>
                                    {{-- <button wire:click="deletePermission({{ $permission->id }})"
                                        wire:confirm="Are you sure you want to delete this permission?"
                                        class="text-red-500 hover:text-red-700 text-xs">
                                        Delete
                                    </button> --}}
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Create Role Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showCreateRoleModal') }" x-show="open" x-on:keydown.escape.window="open = false"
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
                                Create New Role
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
                                <form wire:submit="createRole">
                                    <div class="space-y-6">
                                        <!-- Role Name -->
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                Role Name
                                            </label>
                                            <input type="text" wire:model="name"
                                                class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="Enter role name">
                                            @error('name')
                                                <span class="text-red-500 text-xs">{{ $message }}</span>
                                            @enderror
                                        </div>

                                        <!-- Permissions Search -->
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                Search Permissions
                                            </label>
                                            <input type="text" wire:model.live="search"
                                                class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 mb-4"
                                                placeholder="Search permissions...">

                                            <div class="space-y-4 max-h-96 overflow-y-auto">
                                                @foreach ($this->groupedPermissions as $group => $permissions)
                                                    <div class="border dark:border-gray-600 rounded-lg p-4">
                                                        <div class="flex justify-between items-center mb-2">
                                                            <h3 class="font-bold text-gray-700 dark:text-gray-200">
                                                                {{ ucfirst($group) }}</h3>
                                                            <button type="button"
                                                                wire:click="selectAllPermissions('{{ $group }}')"
                                                                class="text-xs bg-blue-500 text-white px-2 py-1 rounded hover:bg-blue-600">
                                                                Select All
                                                            </button>
                                                        </div>
                                                        <div
                                                            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                                            @foreach ($permissions as $permission)
                                                                <label
                                                                    class="inline-flex items-center p-2 border dark:border-gray-600 rounded hover:bg-gray-50 dark:hover:bg-gray-600">
                                                                    <input type="checkbox"
                                                                        wire:model="selectedPermissions"
                                                                        value="{{ $permission->name }}"
                                                                        class="form-checkbox dark:bg-gray-700 dark:border-gray-600 text-blue-500">
                                                                    <span
                                                                        class="ml-2 text-gray-700 dark:text-gray-200 text-sm">{{ $permission->name }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @error('selectedPermissions')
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
                                            Create Role
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Role Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showEditRoleModal') }" x-show="open" x-on:keydown.escape.window="open = false"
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
                                Edit Role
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
                                <form wire:submit="updateRole">
                                    <div class="space-y-6">
                                        <!-- Role Name -->
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                Role Name
                                            </label>
                                            <input type="text" wire:model="editName"
                                                class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="Enter role name">
                                            @error('editName')
                                                <span class="text-red-500 text-xs">{{ $message }}</span>
                                            @enderror
                                        </div>

                                        <!-- Permissions Search -->
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-2">
                                                Search Permissions
                                            </label>
                                            <input type="text" wire:model.live="editSearch"
                                                class="w-full shadow-sm border dark:border-gray-600 rounded-md px-3 py-2 text-gray-700 dark:text-gray-200 dark:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 mb-4"
                                                placeholder="Search permissions...">

                                            <div class="space-y-4 max-h-96 overflow-y-auto">
                                                @foreach ($this->editGroupedPermissions as $group => $permissions)
                                                    <div class="border dark:border-gray-600 rounded-lg p-4">
                                                        <div class="flex justify-between items-center mb-2">
                                                            <h3 class="font-bold text-gray-700 dark:text-gray-200">
                                                                {{ ucfirst($group) }}</h3>
                                                            <button type="button"
                                                                wire:click="selectAllEditPermissions('{{ $group }}')"
                                                                class="text-xs bg-blue-500 text-white px-2 py-1 rounded hover:bg-blue-600">
                                                                Select All
                                                            </button>
                                                        </div>
                                                        <div
                                                            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                                            @foreach ($permissions as $permission)
                                                                <label
                                                                    class="inline-flex items-center p-2 border dark:border-gray-600 rounded hover:bg-gray-50 dark:hover:bg-gray-600">
                                                                    <input type="checkbox"
                                                                        wire:model="editSelectedPermissions"
                                                                        value="{{ $permission->name }}"
                                                                        class="form-checkbox dark:bg-gray-700 dark:border-gray-600 text-blue-500">
                                                                    <span
                                                                        class="ml-2 text-gray-700 dark:text-gray-200 text-sm">{{ $permission->name }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @error('editSelectedPermissions')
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
                                            Update Role
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- View Role Modal - Right Side Panel -->
        <div x-data="{ open: @entangle('showViewRoleModal') }" x-show="open" x-on:keydown.escape.window="open = false"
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
                                Role Details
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
                                @if ($selectedRole)
                                    <div class="space-y-6">
                                        <!-- Role Information -->
                                        <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Role
                                                        Name</label>
                                                    <p class="text-lg font-semibold text-gray-900 dark:text-white">
                                                        {{ $selectedRole->name }}
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Created
                                                        At</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedRole->created_at->format('M j, Y g:i A') }}
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Last
                                                        Updated</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedRole->updated_at->format('M j, Y g:i A') }}
                                                    </p>
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-sm font-medium text-gray-500 dark:text-gray-400">Total
                                                        Permissions</label>
                                                    <p class="text-sm text-gray-900 dark:text-white">
                                                        {{ $selectedRole->permissions->count() }} permissions
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Permissions List -->
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
                                                Assigned Permissions
                                            </h3>
                                            @if ($selectedRole->permissions->count() > 0)
                                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                                    @foreach ($selectedRole->permissions->groupBy(function ($permission) {
        return explode('.', $permission->name)[0] ?? 'Other';
    }) as $group => $permissions)
                                                        <div class="border dark:border-gray-600 rounded-lg p-4">
                                                            <h4
                                                                class="font-bold text-gray-700 dark:text-gray-200 mb-2">
                                                                {{ ucfirst($group) }}</h4>
                                                            <div class="space-y-2">
                                                                @foreach ($permissions as $permission)
                                                                    <div
                                                                        class="text-sm text-gray-700 dark:text-gray-200 p-2 border dark:border-gray-600 rounded">
                                                                        {{ $permission->name }}
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @else
                                                <div class="text-center py-8">
                                                    <p class="text-gray-500 dark:text-gray-400">No permissions assigned
                                                        to this role.</p>
                                                </div>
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

        <!-- Create Permission Modal -->
        @if ($showPermissionModal)
            <div class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl p-6 w-full max-w-md">
                    <h2 class="text-lg font-semibold mb-4 dark:text-white">Create New Permission</h2>
                    <form wire:submit="createPermission">
                        <div class="mb-4">
                            <label class="block text-gray-700 dark:text-gray-200 text-sm font-bold mb-2">Group</label>
                            <input type="text" wire:model="permissionGroup"
                                class="shadow appearance-none border dark:border-gray-600 rounded w-full py-2 px-3 text-gray-700 dark:text-gray-200 dark:bg-gray-700 leading-tight focus:outline-none focus:ring-2 focus:ring-blue-500"
                                placeholder="e.g., user, product, order">
                            @error('permissionGroup')
                                <span class="text-red-500 text-xs">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="mb-4">
                            <label class="block text-gray-700 dark:text-gray-200 text-sm font-bold mb-2">Permission
                                Name</label>
                            <input type="text" wire:model="permissionName"
                                class="shadow appearance-none border dark:border-gray-600 rounded w-full py-2 px-3 text-gray-700 dark:text-gray-200 dark:bg-gray-700 leading-tight focus:outline-none focus:ring-2 focus:ring-blue-500"
                                placeholder="e.g., create, edit, delete">
                            @error('permissionName')
                                <span class="text-red-500 text-xs">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button type="button" wire:click="$set('showPermissionModal', false)"
                                class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                                Cancel
                            </button>
                            <button type="submit"
                                class="bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">
                                Create Permission
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
