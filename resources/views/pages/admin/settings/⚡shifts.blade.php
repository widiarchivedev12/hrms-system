<?php

use App\Livewire\HrOnlyComponent;
use App\Models\Shift;
use App\Services\MasterDataService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;

new #[Title('Shift')] class extends HrOnlyComponent {
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $startsAt = '08:00';

    public string $endsAt = '17:00';

    public int $lateToleranceMinutes = 10;

    public ?string $notice = null;

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $shiftId): void
    {
        $shift = Shift::query()->findOrFail($shiftId);

        $this->resetForm();
        $this->editingId = $shift->id;
        $this->name = $shift->name;
        $this->startsAt = $shift->starts_at;
        $this->endsAt = $shift->ends_at;
        $this->lateToleranceMinutes = $shift->late_tolerance_minutes;
        $this->showForm = true;
    }

    public function save(MasterDataService $masterData): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'startsAt' => ['required', 'date_format:H:i'],
            'endsAt' => ['required', 'date_format:H:i', 'different:startsAt'],
            'lateToleranceMinutes' => ['required', 'integer', 'min:0', 'max:180'],
        ]);

        $masterData->saveShift(
            $this->editingId === null ? null : Shift::query()->findOrFail($this->editingId),
            [
                'name' => $this->name,
                'starts_at' => $this->startsAt,
                'ends_at' => $this->endsAt,
                'late_tolerance_minutes' => $this->lateToleranceMinutes,
            ],
        );

        $this->showForm = false;
        $this->resetForm();
        unset($this->shifts);

        Flux::toast(variant: 'success', text: 'Shift disimpan.');
    }

    public function delete(int $shiftId, MasterDataService $masterData): void
    {
        $shift = Shift::query()->findOrFail($shiftId);

        if (! $masterData->deleteShift($shift)) {
            $this->notice = "Shift masih dipakai di jadwal, jadi tidak bisa dihapus. Ganti dulu jadwal yang memakai shift {$shift->name}.";

            return;
        }

        $this->notice = null;
        unset($this->shifts);

        Flux::toast(variant: 'success', text: 'Shift dihapus.');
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
        $this->startsAt = '08:00';
        $this->endsAt = '17:00';
        $this->lateToleranceMinutes = 10;
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Shift</flux:heading>
            <flux:text>Jam kerja dan toleransi terlambat. Shift yang selesai sebelum jam mulai berakhir keesokan harinya.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">Tambah shift</flux:button>
    </div>

    @if ($notice)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$notice" />
    @endif

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nama</flux:table.column>
            <flux:table.column>Mulai</flux:table.column>
            <flux:table.column>Selesai</flux:table.column>
            <flux:table.column>Toleransi terlambat</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->shifts as $shift)
                <flux:table.row :key="$shift->id">
                    <flux:table.cell variant="strong">{{ $shift->name }}</flux:table.cell>
                    <flux:table.cell>{{ $shift->starts_at }}</flux:table.cell>
                    <flux:table.cell>
                        {{ $shift->ends_at }}
                        @if ($shift->ends_at <= $shift->starts_at)
                            <flux:badge size="sm" color="indigo">hari berikutnya</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $shift->late_tolerance_minutes }} menit</flux:table.cell>
                    <flux:table.cell class="flex justify-end gap-2">
                        <flux:button size="sm" variant="ghost" wire:click="edit({{ $shift->id }})">Ubah</flux:button>
                        <flux:button
                            size="sm"
                            variant="ghost"
                            wire:click="delete({{ $shift->id }})"
                            wire:confirm="Hapus shift {{ $shift->name }}?"
                        >Hapus</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">Belum ada shift.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="md:w-96">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId === null ? 'Tambah shift' : 'Ubah shift' }}</flux:heading>

            <flux:input wire:model="name" label="Nama shift" required />
            <flux:input wire:model="startsAt" type="time" label="Jam mulai" required />
            <flux:input wire:model="endsAt" type="time" label="Jam selesai" required />
            <flux:input wire:model="lateToleranceMinutes" type="number" min="0" max="180" label="Toleransi terlambat (menit)" required />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Batal</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
