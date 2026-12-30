<?php

use App\Livewire\HrOnlyComponent;
use App\Models\Division;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

new #[Title('Karyawan')] class extends HrOnlyComponent {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url(as: 'divisi')]
    public string $divisionId = '';

    /** 'active', 'inactive', or 'all' */
    #[Url]
    public string $status = 'active';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'divisionId', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Employee>
     */
    #[Computed]
    public function employees(): LengthAwarePaginator
    {
        return Employee::query()
            ->with(['user', 'division'])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->whereHas(
                'user',
                fn (Builder $user) => $user->where('name', 'like', '%'.trim($this->search).'%'),
            ))
            ->when($this->divisionId !== '', fn (Builder $query) => $query->where('division_id', (int) $this->divisionId))
            ->when($this->status !== 'all', fn (Builder $query) => $query->whereHas(
                'user',
                fn (Builder $user) => $user->where('is_active', $this->status === 'active'),
            ))
            ->orderBy(User::query()->select('name')->whereColumn('users.id', 'employees.user_id'))
            ->paginate(20);
    }

    /**
     * @return Collection<int, Division>
     */
    #[Computed]
    public function divisions(): Collection
    {
        return Division::query()->orderBy('name')->get();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Karyawan</flux:heading>
            <flux:text>Data karyawan dan akun login mereka.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" :href="route('admin.employees.create')" wire:navigate>Tambah karyawan</flux:button>
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari nama..." aria-label="Cari nama" />

        <flux:select wire:model.live="divisionId" aria-label="Divisi">
            <flux:select.option value="">Semua divisi</flux:select.option>
            @foreach ($this->divisions as $division)
                <flux:select.option :value="$division->id" wire:key="division-{{ $division->id }}">{{ $division->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="status" aria-label="Status">
            <flux:select.option value="active">Aktif</flux:select.option>
            <flux:select.option value="inactive">Nonaktif</flux:select.option>
            <flux:select.option value="all">Semua status</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->employees">
        <flux:table.columns>
            <flux:table.column>Nama</flux:table.column>
            <flux:table.column>Nomor induk</flux:table.column>
            <flux:table.column>Divisi</flux:table.column>
            <flux:table.column>Jabatan</flux:table.column>
            <flux:table.column>Peran</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->employees as $employee)
                <flux:table.row :key="$employee->id">
                    <flux:table.cell variant="strong">
                        {{ $employee->user->name }}
                        <flux:text size="sm">{{ $employee->user->email }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $employee->employee_number }}</flux:table.cell>
                    <flux:table.cell>{{ $employee->division->name }}</flux:table.cell>
                    <flux:table.cell>{{ $employee->position }}</flux:table.cell>
                    <flux:table.cell>{{ $employee->user->role->label() }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($employee->user->is_active)
                            <flux:badge size="sm" color="green">Aktif</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">Keluar {{ $employee->left_at?->format('d/m/Y') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="flex justify-end gap-2">
                        <flux:button size="sm" variant="ghost" :href="route('admin.employees.schedule', $employee)" wire:navigate>Jadwal</flux:button>
                        <flux:button size="sm" variant="ghost" :href="route('admin.employees.edit', $employee)" wire:navigate>Ubah</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">Tidak ada karyawan yang cocok.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
