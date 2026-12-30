<?php

use App\Livewire\HrOnlyComponent;
use App\Models\WorkLocation;
use App\Services\MasterDataService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;

new #[Title('Lokasi kerja')] class extends HrOnlyComponent {
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $latitude = '';

    public string $longitude = '';

    public int $radiusM = 100;

    public bool $isActive = true;

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $locationId): void
    {
        $location = WorkLocation::query()->findOrFail($locationId);

        $this->resetForm();
        $this->editingId = $location->id;
        $this->name = $location->name;
        $this->latitude = (string) $location->latitude;
        $this->longitude = (string) $location->longitude;
        $this->radiusM = $location->radius_m;
        $this->isActive = $location->is_active;
        $this->showForm = true;
    }

    public function save(MasterDataService $masterData): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radiusM' => ['required', 'integer', 'min:10', 'max:5000'],
            'isActive' => ['boolean'],
        ]);

        $masterData->saveWorkLocation(
            $this->editingId === null ? null : WorkLocation::query()->findOrFail($this->editingId),
            [
                'name' => $this->name,
                'latitude' => (float) $this->latitude,
                'longitude' => (float) $this->longitude,
                'radius_m' => $this->radiusM,
                'is_active' => $this->isActive,
            ],
        );

        $this->showForm = false;
        $this->resetForm();
        unset($this->locations);

        Flux::toast(variant: 'success', text: 'Lokasi disimpan.');
    }

    /**
     * @return Collection<int, WorkLocation>
     */
    #[Computed]
    public function locations(): Collection
    {
        return WorkLocation::query()->orderBy('name')->get();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->latitude = '';
        $this->longitude = '';
        $this->radiusM = 100;
        $this->isActive = true;
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Lokasi kerja</flux:heading>
            <flux:text>Absen di luar radius lokasi aktif terdekat harus disertai alasan dan diperiksa HR.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">Tambah lokasi</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nama</flux:table.column>
            <flux:table.column>Koordinat</flux:table.column>
            <flux:table.column>Radius</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->locations as $location)
                <flux:table.row :key="$location->id">
                    <flux:table.cell variant="strong">{{ $location->name }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $location->latitude }}, {{ $location->longitude }}</flux:table.cell>
                    <flux:table.cell>{{ $location->radius_m }} m</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$location->is_active ? 'green' : 'zinc'">
                            {{ $location->is_active ? 'Aktif' : 'Nonaktif' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:button size="sm" variant="ghost" wire:click="edit({{ $location->id }})">Ubah</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5">Belum ada lokasi kerja.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="md:w-96">
        <form
            wire:submit="save"
            class="space-y-6"
            x-data="{
                locating: false,
                locationError: '',
                useMyLocation() {
                    if (! navigator.geolocation) {
                        this.locationError = 'Browser ini tidak mendukung lokasi.';
                        return;
                    }

                    this.locating = true;
                    this.locationError = '';

                    navigator.geolocation.getCurrentPosition(
                        (position) => {
                            $wire.latitude = position.coords.latitude.toFixed(7);
                            $wire.longitude = position.coords.longitude.toFixed(7);
                            this.locating = false;
                        },
                        () => {
                            this.locationError = 'Lokasi tidak bisa diambil. Pastikan izin lokasi aktif, lalu coba lagi.';
                            this.locating = false;
                        },
                        { enableHighAccuracy: true, timeout: 15000 },
                    );
                },
            }"
        >
            <flux:heading size="lg">{{ $editingId === null ? 'Tambah lokasi' : 'Ubah lokasi' }}</flux:heading>

            <flux:input wire:model="name" label="Nama lokasi" required />

            <div class="space-y-2">
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="latitude" label="Latitude" inputmode="decimal" required />
                    <flux:input wire:model="longitude" label="Longitude" inputmode="decimal" required />
                </div>

                <flux:button size="sm" icon="map-pin" x-on:click="useMyLocation()" x-bind:disabled="locating">
                    <span x-show="! locating">Pakai lokasi saya</span>
                    <span x-show="locating" x-cloak>Mengambil lokasi...</span>
                </flux:button>

                <flux:text x-show="locationError" x-text="locationError" class="text-red-600 dark:text-red-400" x-cloak />
            </div>

            <flux:input wire:model="radiusM" type="number" min="10" max="5000" label="Radius (meter)" required />

            <flux:switch wire:model="isActive" label="Aktif" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Batal</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
