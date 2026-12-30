<?php

use App\Enums\UserRole;
use App\Livewire\HrOnlyComponent;
use App\Models\Division;
use App\Models\Employee;
use App\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Title('Data karyawan')] class extends HrOnlyComponent {
    #[Locked]
    public ?int $employeeId = null;

    public string $name = '';

    public string $email = '';

    public string $employeeNumber = '';

    public string $divisionId = '';

    public string $position = '';

    public string $joinedAt = '';

    public string $role = 'employee';

    public string $leftAt = '';

    public bool $canAssignHrRole = false;

    public bool $canDeactivate = false;

    public bool $isActive = true;

    public function mount(?Employee $employee = null): void
    {
        $this->canAssignHrRole = Gate::allows('assignRole', [Employee::class, UserRole::Hr]);

        if ($employee === null || ! $employee->exists) {
            $this->joinedAt = now()->toDateString();

            return;
        }

        $employee->load('user');

        $this->employeeId = $employee->id;
        $this->name = $employee->user->name;
        $this->email = $employee->user->email;
        $this->employeeNumber = $employee->employee_number;
        $this->divisionId = (string) $employee->division_id;
        $this->position = $employee->position;
        $this->joinedAt = $employee->joined_at->toDateString();
        $this->role = $employee->user->role->value;
        $this->isActive = $employee->user->is_active;
        $this->leftAt = $employee->left_at?->toDateString() ?? now()->toDateString();
        $this->canDeactivate = $this->isActive && Gate::allows('deactivate', $employee);
    }

    public function save(EmployeeService $employees): void
    {
        $this->email = Str::lower(trim($this->email));
        $employee = $this->employee();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee?->user_id)],
            'employeeNumber' => ['required', 'string', 'max:50', Rule::unique('employees', 'employee_number')->ignore($employee?->id)],
            'divisionId' => ['required', Rule::exists('divisions', 'id')],
            'position' => ['required', 'string', 'max:100'],
            'joinedAt' => ['required', 'date_format:Y-m-d'],
            'role' => ['required', Rule::in([UserRole::Employee->value, UserRole::Hr->value])],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'employee_number' => $validated['employeeNumber'],
            'division_id' => (int) $validated['divisionId'],
            'position' => $validated['position'],
            'joined_at' => $validated['joinedAt'],
            'role' => UserRole::from($validated['role']),
        ];

        if ($employee === null) {
            $employees->create($data);
            Flux::toast(variant: 'success', text: 'Karyawan ditambahkan. Link untuk membuat kata sandi sudah dikirim ke email.');
        } else {
            $employees->update($employee, $data);
            Flux::toast(variant: 'success', text: 'Data karyawan disimpan.');
        }

        $this->redirectRoute('admin.employees.index', navigate: true);
    }

    public function deactivate(EmployeeService $employees): void
    {
        $employee = $this->employee();
        abort_if($employee === null, 404);

        $this->validate([
            'leftAt' => ['required', 'date_format:Y-m-d', 'after_or_equal:joinedAt'],
        ], [
            'leftAt.after_or_equal' => 'Tanggal keluar tidak boleh sebelum tanggal masuk.',
        ]);

        $employees->deactivate($employee, CarbonImmutable::parse($this->leftAt));

        Flux::toast(variant: 'success', text: 'Karyawan dinonaktifkan dan tidak bisa login lagi.');

        $this->redirectRoute('admin.employees.index', navigate: true);
    }

    /**
     * @return Collection<int, Division>
     */
    #[Computed]
    public function divisions(): Collection
    {
        return Division::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', (int) $this->divisionId))
            ->orderBy('name')
            ->get();
    }

    private function employee(): ?Employee
    {
        return $this->employeeId === null ? null : Employee::query()->with('user')->findOrFail($this->employeeId);
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $employeeId === null ? 'Tambah karyawan' : 'Ubah data karyawan' }}</flux:heading>
        @if ($employeeId === null)
            <flux:text>Akun login dibuat otomatis. Karyawan menerima email berisi link untuk membuat kata sandi sendiri.</flux:text>
        @endif
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="name" label="Nama lengkap" required />
        <flux:input wire:model="email" type="email" label="Email" required />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="employeeNumber" label="Nomor induk" required />
            <flux:input wire:model="joinedAt" type="date" label="Tanggal masuk" required />
        </div>

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:select wire:model="divisionId" label="Divisi" placeholder="Pilih divisi..." required>
                @foreach ($this->divisions as $division)
                    <flux:select.option :value="$division->id" wire:key="division-{{ $division->id }}">{{ $division->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="position" label="Jabatan" required />
        </div>

        @if ($canAssignHrRole)
            <flux:radio.group wire:model="role" label="Peran" variant="segmented">
                <flux:radio value="employee" label="Karyawan" />
                <flux:radio value="hr" label="HR" />
            </flux:radio.group>
        @elseif ($role === 'hr')
            <flux:text>Peran: HR. Hanya pemilik yang bisa mengubah peran HR.</flux:text>
        @endif

        <div class="flex gap-2">
            <flux:button type="submit" variant="primary">Simpan</flux:button>
            <flux:button variant="ghost" :href="route('admin.employees.index')" wire:navigate>Batal</flux:button>
        </div>
    </form>

    @if ($employeeId !== null && $canDeactivate)
        <flux:separator />

        <form wire:submit="deactivate" class="space-y-4">
            <div>
                <flux:heading size="lg">Nonaktifkan karyawan</flux:heading>
                <flux:text>Karyawan tidak bisa login lagi. Riwayat absensi dan pengajuannya tetap disimpan. Ini tidak bisa dibatalkan dari aplikasi.</flux:text>
            </div>

            <flux:input wire:model="leftAt" type="date" label="Tanggal keluar" class="max-w-xs" required />

            <flux:button type="submit" variant="danger" wire:confirm="Nonaktifkan {{ $name }}? Karyawan tidak bisa login lagi.">Nonaktifkan</flux:button>
        </form>
    @elseif ($employeeId !== null && ! $isActive)
        <flux:callout variant="secondary" icon="information-circle" heading="Karyawan ini sudah nonaktif sejak {{ \Carbon\CarbonImmutable::parse($leftAt)->format('d/m/Y') }}." />
    @endif
</section>
