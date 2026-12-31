<?php

use App\Data\ClockData;
use App\Enums\AttendanceStatus;
use App\Exceptions\ClockException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Services\ClockService;
use App\Services\ScheduleResolver;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Beranda')] class extends Component {
    use WithFileUploads;

    /**
     * What the button showed when the page was last rendered: 'in', 'out', or 'done'.
     * Locked so a delayed second tap of "Absen masuk" can never turn into a clock-out.
     */
    #[Locked]
    public string $mode = 'in';

    public ?float $latitude = null;

    public ?float $longitude = null;

    /** @var TemporaryUploadedFile|null */
    public $selfie = null;

    public string $reason = '';

    public bool $needsReason = false;

    public ?string $clockError = null;

    public bool $showPrivacyNotice = false;

    public function mount(): void
    {
        $this->refreshMode();
    }

    public function acceptPrivacy(): void
    {
        Auth::user()->update(['privacy_accepted_at' => now()]);

        $this->showPrivacyNotice = false;
    }

    public function clock(ClockService $clockService): void
    {
        $employee = $this->employee;
        abort_if($employee === null, 403);

        if (Auth::user()->privacy_accepted_at === null) {
            $this->showPrivacyNotice = true;

            return;
        }

        $this->validate([
            'selfie' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:2048'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'selfie.required' => 'Foto selfie belum diambil.',
            'selfie.image' => 'File selfie harus berupa foto.',
            'selfie.mimes' => 'File selfie harus berupa foto.',
            'selfie.max' => 'Foto selfie maksimal 2 MB.',
            'latitude.required' => 'Lokasi belum didapat.',
            'longitude.required' => 'Lokasi belum didapat.',
        ]);

        if ($this->mode === 'done') {
            $this->clockError = 'Absen hari ini sudah lengkap.';

            return;
        }

        $now = CarbonImmutable::now();
        $selfiePath = $this->selfie->store("selfies/{$employee->id}", 'local');
        $data = new ClockData((float) $this->latitude, (float) $this->longitude, $selfiePath, $this->reason);

        try {
            $attendance = $this->mode === 'out'
                ? $clockService->clockOut($employee, $data, $now)
                : $clockService->clockIn($employee, $data, $now);
        } catch (ClockException $exception) {
            Storage::disk('local')->delete($selfiePath);

            $this->needsReason = $exception->requiresReason;
            $this->clockError = $exception->getMessage();

            return;
        }

        if (! in_array($selfiePath, [$attendance->clock_in_selfie_path, $attendance->clock_out_selfie_path], true)) {
            Storage::disk('local')->delete($selfiePath);
        }

        $this->reset('selfie', 'reason', 'needsReason', 'clockError');
        unset($this->todayAttendance, $this->history);
        $this->refreshMode();

        Flux::toast(variant: 'success', text: $this->mode === 'out'
            ? 'Absen masuk tercatat pukul '.$attendance->clock_in_at?->format('H:i').'.'
            : 'Absen pulang tercatat pukul '.$attendance->clock_out_at?->format('H:i').'.');
    }

    #[Computed]
    public function employee(): ?Employee
    {
        return Auth::user()->employee;
    }

    #[Computed]
    public function todaysShift(): ?Shift
    {
        return $this->employee === null
            ? null
            : app(ScheduleResolver::class)->shiftFor($this->employee, CarbonImmutable::now()->startOfDay());
    }

    /**
     * The open attendance (which may be last night's), otherwise today's record.
     */
    #[Computed]
    public function todayAttendance(): ?Attendance
    {
        if ($this->employee === null) {
            return null;
        }

        return app(ClockService::class)->openAttendance($this->employee, CarbonImmutable::now())
            ?? $this->employee->attendances()->whereDate('work_date', CarbonImmutable::now()->toDateString())->first();
    }

    /**
     * @return Collection<int, Attendance>
     */
    #[Computed]
    public function history(): Collection
    {
        if ($this->employee === null) {
            return new Collection;
        }

        return $this->employee->attendances()
            ->where('work_date', '>=', CarbonImmutable::now()->startOfMonth()->toDateString())
            ->orderByDesc('work_date')
            ->get();
    }

    private function refreshMode(): void
    {
        $attendance = $this->todayAttendance;

        $this->mode = match (true) {
            $attendance?->clock_in_at !== null && $attendance->clock_out_at === null => 'out',
            $attendance?->clock_out_at !== null => 'done',
            default => 'in',
        };
    }
}; ?>

<section class="mx-auto w-full max-w-md space-y-6">
    @if ($this->employee === null)
        <div class="space-y-2">
            <flux:heading size="xl" level="1">Halo, {{ auth()->user()->name }}</flux:heading>
            <flux:text>Gunakan menu di samping untuk mengelola karyawan, jadwal, dan pengaturan.</flux:text>
        </div>
    @else
        <div
            x-data="clockCamera"
            class="space-y-6"
            wire:ignore.self
        >
            <div class="text-center">
                <flux:text>{{ now()->translatedFormat('l, j F Y') }}</flux:text>
                <div class="text-5xl font-semibold tabular-nums" x-text="time">{{ now()->format('H:i') }}</div>

                <flux:text class="mt-2">
                    @if ($this->todaysShift)
                        Shift {{ $this->todaysShift->name }}, {{ $this->todaysShift->starts_at }}-{{ $this->todaysShift->ends_at }}
                    @else
                        Hari ini tidak ada jadwal kerja.
                    @endif
                </flux:text>

                @if ($this->todayAttendance?->clock_in_at)
                    <div class="mt-3 flex flex-wrap justify-center gap-2">
                        <flux:badge color="zinc">Masuk {{ $this->todayAttendance->clock_in_at->format('H:i') }}</flux:badge>
                        @if ($this->todayAttendance->clock_out_at)
                            <flux:badge color="zinc">Pulang {{ $this->todayAttendance->clock_out_at->format('H:i') }}</flux:badge>
                        @endif
                        @if ($this->todayAttendance->late_minutes > 0)
                            <flux:badge color="amber">Terlambat {{ $this->todayAttendance->late_minutes }} menit</flux:badge>
                        @endif
                        @if ($this->todayAttendance->status === AttendanceStatus::NeedsReview)
                            <flux:badge color="amber">Perlu diperiksa HR</flux:badge>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Camera preview, only while taking the selfie. --}}
            <div x-show="step === 'camera'" x-cloak class="space-y-3">
                <video x-ref="video" autoplay playsinline muted class="aspect-[3/4] w-full rounded-xl bg-black object-cover [transform:scaleX(-1)]"></video>
                <div class="grid grid-cols-2 gap-3">
                    <flux:button variant="ghost" x-on:click="cancel()">Batal</flux:button>
                    <flux:button variant="primary" icon="camera" x-on:click="capture()">Ambil foto</flux:button>
                </div>
            </div>

            {{-- Messages from the browser (camera and location). --}}
            <template x-if="problem">
                <flux:callout variant="danger" icon="exclamation-triangle">
                    <flux:callout.heading x-text="problems[problem].title"></flux:callout.heading>
                    <flux:callout.text x-text="problems[problem].body"></flux:callout.text>
                </flux:callout>
            </template>

            {{-- Messages from the server (outside the area, no shift, too early...). --}}
            @if ($clockError)
                <flux:callout :variant="$needsReason ? 'warning' : 'danger'" icon="exclamation-triangle" :heading="$clockError" />
            @endif

            @error('selfie') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror
            @error('latitude') <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /> @enderror

            @if ($needsReason)
                <form wire:submit="clock" class="space-y-3">
                    <flux:textarea wire:model="reason" label="Alasan absen di luar lokasi" rows="3" required />
                    <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">
                        Kirim dengan alasan
                    </flux:button>
                </form>
            @elseif ($mode !== 'done')
                <flux:button
                    variant="primary"
                    class="h-16 w-full text-lg"
                    x-show="step !== 'camera'"
                    x-on:click="start()"
                    x-bind:disabled="busy"
                    wire:loading.attr="disabled"
                >
                    <span x-show="! busy">{{ $mode === 'out' ? 'Absen pulang' : 'Absen masuk' }}</span>
                    <span x-show="busy" x-cloak x-text="busyLabel"></span>
                </flux:button>
            @else
                <flux:callout variant="success" icon="check-circle" heading="Absen hari ini sudah lengkap. Terima kasih!" />
            @endif
        </div>

        <div class="space-y-3">
            <flux:heading size="lg">Riwayat bulan ini</flux:heading>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Tanggal</flux:table.column>
                    <flux:table.column>Masuk</flux:table.column>
                    <flux:table.column>Pulang</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->history as $attendance)
                        <flux:table.row :key="$attendance->id">
                            <flux:table.cell class="whitespace-nowrap">{{ $attendance->work_date->translatedFormat('D, j M') }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">
                                {{ $attendance->clock_in_at?->format('H:i') ?? '-' }}
                                @if ($attendance->late_minutes > 0)
                                    <flux:text size="sm" class="text-amber-600 dark:text-amber-400">+{{ $attendance->late_minutes }} mnt</flux:text>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $attendance->clock_out_at?->format('H:i') ?? '-' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="match ($attendance->status) {
                                    AttendanceStatus::Present => 'green',
                                    AttendanceStatus::NeedsReview => 'amber',
                                    AttendanceStatus::Absent => 'red',
                                }">{{ $attendance->status->label() }}</flux:badge>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4">Belum ada absensi bulan ini.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:modal wire:model.self="showPrivacyNotice" :dismissible="false" class="md:w-96">
            <div class="space-y-4">
                <flux:heading size="lg">Sebelum absen pertama</flux:heading>
                <flux:text>
                    Saat Anda menekan tombol absen, aplikasi mengambil <strong>lokasi</strong> dan <strong>foto selfie</strong> Anda.
                    Keduanya hanya diambil saat absen masuk dan pulang, untuk memastikan absensi benar dilakukan oleh Anda di lokasi kerja.
                </flux:text>
                <flux:text>
                    Foto disimpan secara privat, hanya bisa dilihat oleh Anda dan HR, dan dihapus otomatis setelah 90 hari.
                </flux:text>
                <flux:button variant="primary" class="w-full" wire:click="acceptPrivacy">Saya mengerti</flux:button>
            </div>
        </flux:modal>
    @endif
</section>
