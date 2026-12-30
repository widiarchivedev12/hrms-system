<?php

use App\Livewire\HrOnlyComponent;
use App\Models\Holiday;
use App\Services\MasterDataService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

new #[Title('Hari libur')] class extends HrOnlyComponent {
    #[Url]
    public int $year;

    public string $date = '';

    public string $description = '';

    public function mount(): void
    {
        $this->year ??= now()->year;
    }

    public function save(MasterDataService $masterData): void
    {
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'date')],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'date.unique' => 'Tanggal ini sudah tercatat sebagai hari libur.',
        ]);

        $masterData->addHoliday($this->date, $this->description);

        $this->reset('date', 'description');
        unset($this->holidays);

        Flux::toast(variant: 'success', text: 'Hari libur ditambahkan.');
    }

    public function delete(int $holidayId, MasterDataService $masterData): void
    {
        $masterData->deleteHoliday(Holiday::query()->findOrFail($holidayId));

        unset($this->holidays);

        Flux::toast(variant: 'success', text: 'Hari libur dihapus.');
    }

    /**
     * @return Collection<int, Holiday>
     */
    #[Computed]
    public function holidays(): Collection
    {
        return Holiday::query()
            ->where('date', '>=', "{$this->year}-01-01")
            ->where('date', '<', ($this->year + 1).'-01-01')
            ->orderBy('date')
            ->get();
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">Hari libur</flux:heading>
        <flux:text>Hari libur bukan hari kerja, kecuali karyawan dijadwalkan khusus pada tanggal itu.</flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <flux:input wire:model="date" type="date" label="Tanggal" required />
        <flux:input wire:model="description" label="Keterangan" class="sm:flex-1" required />
        <flux:button type="submit" variant="primary" icon="plus">Tambah</flux:button>
    </form>

    <div class="flex items-center gap-2">
        <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="$set('year', {{ $year - 1 }})" aria-label="Tahun sebelumnya" />
        <flux:heading size="lg" class="tabular-nums">{{ $year }}</flux:heading>
        <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="$set('year', {{ $year + 1 }})" aria-label="Tahun berikutnya" />
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Tanggal</flux:table.column>
            <flux:table.column>Keterangan</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->holidays as $holiday)
                <flux:table.row :key="$holiday->id">
                    <flux:table.cell class="whitespace-nowrap">{{ $holiday->date->translatedFormat('l, j F Y') }}</flux:table.cell>
                    <flux:table.cell>{{ $holiday->description }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:button
                            size="sm"
                            variant="ghost"
                            wire:click="delete({{ $holiday->id }})"
                            wire:confirm="Hapus hari libur {{ $holiday->description }}?"
                        >Hapus</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="3">Belum ada hari libur di tahun {{ $year }}.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
