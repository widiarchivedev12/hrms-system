<?php

use App\Livewire\HrOnlyComponent;
use App\Models\Division;
use App\Models\Shift;
use App\Services\MasterDataService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;

new #[Title('Divisi')] class extends HrOnlyComponent {
    /** ISO weekday => Indonesian day name. */
    public const WEEKDAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public bool $isActive = true;

    /** @var array<int, string> ISO weekday => shift id, '' = Libur */
    public array $weekdays = [];

    public function mount(): void
    {
        $this->resetForm();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $divisionId): void
    {
        $division = Division::query()->with('schedules')->findOrFail($divisionId);

        $this->resetForm();
        $this->editingId = $division->id;
        $this->name = $division->name;
        $this->isActive = $division->is_active;

        foreach ($division->schedules as $schedule) {
            $this->weekdays[$schedule->weekday] = (string) $schedule->shift_id;
        }

        $this->showForm = true;
    }

    public function save(MasterDataService $masterData): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('divisions', 'name')->ignore($this->editingId)],
            'isActive' => ['boolean'],
            'weekdays' => ['array'],
            'weekdays.*' => ['nullable', Rule::exists('shifts', 'id')],
        ]);

        $shiftIdsByWeekday = [];

        foreach (array_keys(self::WEEKDAYS) as $weekday) {
            $shiftId = $this->weekdays[$weekday] ?? '';
            $shiftIdsByWeekday[$weekday] = $shiftId === '' ? null : (int) $shiftId;
        }

        $masterData->saveDivision(
            $this->editingId === null ? null : Division::query()->findOrFail($this->editingId),
            $this->name,
            $this->isActive,
            $shiftIdsByWeekday,
        );

        $this->showForm = false;
        $this->resetForm();
        unset($this->divisions);

        Flux::toast(variant: 'success', text: 'Divisi disimpan.');
    }

    /**
     * @return Collection<int, Division>
     */
    #[Computed]
    public function divisions(): Collection
    {
        return Division::query()->with('schedules.shift')->withCount('employees')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return Shift::query()->orderBy('starts_at')->get();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->isActive = true;
        $this->weekdays = array_fill_keys(array_keys(self::WEEKDAYS), '');
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Divisi</flux:heading>
            <flux:text>Divisi dan jadwal kerja mingguannya.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">Tambah divisi</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nama</flux:table.column>
            @foreach (self::WEEKDAYS as $dayName)
                <flux:table.column>{{ $dayName }}</flux:table.column>
            @endforeach
            <flux:table.column>Karyawan</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->divisions as $division)
                @php($schedulesByWeekday = $division->schedules->keyBy('weekday'))
                <flux:table.row :key="$division->id">
                    <flux:table.cell variant="strong">{{ $division->name }}</flux:table.cell>
                    @foreach (array_keys(self::WEEKDAYS) as $weekday)
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $schedulesByWeekday->get($weekday)?->shift->name ?? 'Libur' }}
                        </flux:table.cell>
                    @endforeach
                    <flux:table.cell>{{ $division->employees_count }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$division->is_active ? 'green' : 'zinc'">
                            {{ $division->is_active ? 'Aktif' : 'Nonaktif' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:button size="sm" variant="ghost" wire:click="edit({{ $division->id }})">Ubah</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="11">Belum ada divisi.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Tambah divisi' : 'Ubah divisi' }}</flux:heading>

            <flux:input wire:model="name" label="Nama divisi" required />

            <flux:switch wire:model="isActive" label="Aktif" />

            <div class="space-y-3">
                <flux:heading size="sm">Jadwal mingguan</flux:heading>

                @foreach (self::WEEKDAYS as $weekday => $dayName)
                    <flux:select wire:model="weekdays.{{ $weekday }}" :label="$dayName" wire:key="weekday-{{ $weekday }}">
                        <flux:select.option value="">Libur</flux:select.option>
                        @foreach ($this->shifts as $shift)
                            <flux:select.option :value="$shift->id" wire:key="weekday-{{ $weekday }}-shift-{{ $shift->id }}">
                                {{ $shift->name }} ({{ $shift->starts_at }}-{{ $shift->ends_at }})
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                @endforeach

                <flux:error name="weekdays.*" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Batal</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
