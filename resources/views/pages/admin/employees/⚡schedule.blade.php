<?php

use App\Livewire\HrOnlyComponent;
use App\Models\Employee;
use App\Models\ScheduleOverride;
use App\Models\Shift;
use App\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Jadwal karyawan')] class extends HrOnlyComponent {
    #[Locked]
    public int $employeeId;

    public string $date = '';

    /** Shift id, or '' for a day off. */
    public string $shiftId = '';

    public function mount(Employee $employee): void
    {
        $this->employeeId = $employee->id;
        $this->date = now()->toDateString();
    }

    public function save(EmployeeService $employees): void
    {
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'shiftId' => ['nullable', Rule::exists('shifts', 'id')],
        ]);

        $employees->setScheduleOverride(
            $this->employee,
            CarbonImmutable::parse($this->date),
            $this->shiftId === '' ? null : (int) $this->shiftId,
        );

        unset($this->overrides);

        Flux::toast(variant: 'success', text: 'Jadwal tanggal '.CarbonImmutable::parse($this->date)->format('d/m/Y').' disimpan.');
    }

    public function remove(int $overrideId, EmployeeService $employees): void
    {
        $override = $this->employee->scheduleOverrides()->findOrFail($overrideId);

        $employees->removeScheduleOverride($override);

        unset($this->overrides);

        Flux::toast(variant: 'success', text: 'Jadwal khusus dihapus. Tanggal itu kembali mengikuti jadwal divisi.');
    }

    #[Computed]
    public function employee(): Employee
    {
        return Employee::query()->with(['user', 'division'])->findOrFail($this->employeeId);
    }

    /**
     * Overrides from 30 days ago onwards.
     *
     * @return Collection<int, ScheduleOverride>
     */
    #[Computed]
    public function overrides(): Collection
    {
        return $this->employee->scheduleOverrides()
            ->with('shift')
            ->where('date', '>=', now()->subDays(30)->toDateString())
            ->orderBy('date')
            ->get();
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return Shift::query()->orderBy('starts_at')->get();
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">Jadwal {{ $this->employee->user->name }}</flux:heading>
        <flux:text>
            Biasanya mengikuti jadwal divisi {{ $this->employee->division->name }}.
            Jadwal khusus di sini berlaku untuk satu tanggal dan mengalahkan jadwal divisi maupun hari libur.
        </flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <flux:input wire:model="date" type="date" label="Tanggal" required />

        <flux:select wire:model="shiftId" label="Shift">
            <flux:select.option value="">Libur</flux:select.option>
            @foreach ($this->shifts as $shift)
                <flux:select.option :value="$shift->id" wire:key="shift-{{ $shift->id }}">
                    {{ $shift->name }} ({{ $shift->starts_at }}-{{ $shift->ends_at }})
                </flux:select.option>
            @endforeach
        </flux:select>

        <flux:button type="submit" variant="primary">Simpan</flux:button>
    </form>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Tanggal</flux:table.column>
            <flux:table.column>Jadwal</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->overrides as $override)
                <flux:table.row :key="$override->id">
                    <flux:table.cell class="whitespace-nowrap">{{ $override->date->translatedFormat('l, j F Y') }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($override->shift)
                            {{ $override->shift->name }} ({{ $override->shift->starts_at }}-{{ $override->shift->ends_at }})
                        @else
                            <flux:badge size="sm" color="zinc">Libur</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:button size="sm" variant="ghost" wire:click="remove({{ $override->id }})">Hapus</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="3">Belum ada jadwal khusus.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:button variant="ghost" icon="arrow-left" :href="route('admin.employees.index')" wire:navigate>Kembali ke daftar karyawan</flux:button>
</section>
