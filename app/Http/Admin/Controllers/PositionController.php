<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\ChangeLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * Posisi staf dan hak per modulnya (matriks fitur E-21). Posisi adalah role paket permission dengan guard staff; super
 * admin bukan posisi, karena ia lolos semua pemeriksaan hak dan diatur di halaman staf. Khusus super admin (gate
 * access.manage). Formulir posisi menentukan seluruh haknya: hak di luar Permissions::MODULES tidak dipakai di mana pun.
 */
final class PositionController extends Controller
{
    public const int MAX_NAME = 50;

    /** Log jejak perubahan posisi: hak yang ditambah atau dicabut berlaku untuk semua stafnya. */
    public const string LOG = 'positions';

    public function __construct(private readonly ChangeLog $changes) {}

    public function index(): View
    {
        return view('admin.positions.index', [
            'positions' => $this->positions()->with('permissions')->orderBy('name')->get(),
            'staffCounts' => $this->staffCounts(),
        ]);
    }

    public function create(): View
    {
        return view('admin.positions.form', [
            'position' => new Role(['guard_name' => 'staff']),
            'staff' => null,
        ]);
    }

    /**
     * Permission modul yang belum ada di database, misalnya hak modul yang ditambahkan setelah impor, dibuat saat disimpan.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $role = DB::transaction(function () use ($data): Role {
            /** @var Role $role */
            $role = Role::query()->create(['name' => $data['name'], 'guard_name' => 'staff']);
            Permissions::ensure($data['permissions']);
            $role->syncPermissions($data['permissions']);

            return $role;
        });
        $rights = self::rights($data['permissions']);
        $this->changes->record(self::LOG, $role, self::actor($request), 'created', 'Posisi ditambahkan', $role->name,
            [$rights === '' ? 'Tanpa hak' : 'Hak: '.$rights]);

        return redirect()->route('admin.positions.edit', ['position' => $role->id])->with('status', 'Posisi '.$role->name.' ditambahkan.');
    }

    public function edit(int $position): View
    {
        $role = $this->find($position);
        $role->load('permissions');

        return view('admin.positions.form', [
            'position' => $role,
            'staff' => Staff::query()->role($role)->orderByDesc('is_active')->orderBy('first_name')->orderBy('id')->get(),
            'history' => $this->changes->of(self::LOG, $role),
        ]);
    }

    /**
     * Menyimpan nama dan hak posisi, lalu mencatat hak yang ditambah dan dicabut.
     */
    public function update(Request $request, int $position): RedirectResponse
    {
        $role = $this->find($position);
        $data = $this->validated($request, $role);
        $oldName = $role->name;
        /** @var list<string> $before */
        $before = $role->permissions()->pluck('name')->all();

        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name']]);
            Permissions::ensure($data['permissions']);
            $role->syncPermissions($data['permissions']);
        });

        $added = self::rights(array_values(array_diff($data['permissions'], $before)));
        $removed = self::rights(array_values(array_diff($before, $data['permissions'])));
        $changes = array_values(array_filter([
            $oldName !== $role->name ? 'Nama: '.$oldName.' → '.$role->name : null,
            $added !== '' ? 'Hak ditambah: '.$added : null,
            $removed !== '' ? 'Hak dicabut: '.$removed : null,
        ]));
        if ($changes !== []) {
            $this->changes->record(self::LOG, $role, self::actor($request), 'updated', 'Posisi diubah', $role->name, $changes);
        }

        return redirect()->route('admin.positions.edit', ['position' => $role->id])->with('status', 'Posisi disimpan.');
    }

    /**
     * Hanya posisi yang tidak dipakai staf mana pun yang bisa dihapus, supaya tidak ada staf yang tiba-tiba kehilangan haknya.
     */
    public function destroy(Request $request, int $position): RedirectResponse
    {
        $role = $this->find($position);
        $used = $this->staffCounts()[$role->id] ?? 0;

        if ($used > 0) {
            return redirect()->route('admin.positions.edit', ['position' => $role->id])
                ->with('error', 'Posisi '.$role->name.' masih dipakai '.$used.' staf. Pindahkan stafnya ke posisi lain dulu.');
        }

        $name = $role->name;
        $role->delete();
        $this->changes->record(self::LOG, $role, self::actor($request), 'deleted', 'Posisi dihapus', $name);

        return redirect()->route('admin.positions.index')->with('status', 'Posisi '.$name.' dihapus.');
    }

    /**
     * Nama hak dalam urutan menu, misalnya "Booking, Ulasan"; hak di luar daftar modul ditulis apa adanya.
     *
     * @param  list<string>  $names
     */
    private static function rights(array $names): string
    {
        $known = array_values(array_intersect_key(Permissions::MODULES, array_flip($names)));
        $unknown = array_values(array_diff($names, array_keys(Permissions::MODULES)));

        return implode(', ', [...$known, ...$unknown]);
    }

    private static function actor(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }

    /**
     * @return Builder<Role>
     */
    private function positions(): Builder
    {
        return Role::query()->where('guard_name', 'staff')->where('name', '!=', Staff::SUPER_ADMIN);
    }

    private function find(int $id): Role
    {
        /** @var Role $role */
        $role = $this->positions()->findOrFail($id);

        return $role;
    }

    /**
     * Jumlah staf per posisi, termasuk staf nonaktif yang masih memegangnya.
     *
     * @return array<int, int> id posisi => jumlah staf
     */
    private function staffCounts(): array
    {
        return DB::table('model_has_roles')
            ->join('staff', 'staff.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', (new Staff)->getMorphClass())
            ->whereNull('staff.deleted_at')
            ->groupBy('model_has_roles.role_id')
            ->selectRaw('model_has_roles.role_id, COUNT(*) AS total')
            ->pluck('total', 'role_id')
            ->mapWithKeys(fn (mixed $total, int|string $role): array => [(int) $role => (int) $total])
            ->all();
    }

    /**
     * @return array{name: string, permissions: list<string>}
     */
    private function validated(Request $request, ?Role $role = null): array
    {
        /** @var array{name: string, permissions?: array<array-key, string>|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.self::MAX_NAME,
                Rule::unique('roles', 'name')->where('guard_name', 'staff')->ignore($role?->id)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(Permissions::MODULES))],
        ], [
            'name.unique' => 'Nama posisi ini sudah dipakai.',
        ], [
            'name' => 'nama posisi', 'permissions' => 'hak', 'permissions.*' => 'hak',
        ]);

        return ['name' => $data['name'], 'permissions' => array_values($data['permissions'] ?? [])];
    }
}
