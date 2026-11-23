<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Staff\Permissions;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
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

        return redirect()->route('admin.positions.edit', ['position' => $role->id])->with('status', 'Posisi '.$role->name.' ditambahkan.');
    }

    public function edit(int $position): View
    {
        $role = $this->find($position);
        $role->load('permissions');

        return view('admin.positions.form', [
            'position' => $role,
            'staff' => Staff::query()->role($role)->orderByDesc('is_active')->orderBy('first_name')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, int $position): RedirectResponse
    {
        $role = $this->find($position);
        $data = $this->validated($request, $role);

        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name']]);
            Permissions::ensure($data['permissions']);
            $role->syncPermissions($data['permissions']);
        });

        return redirect()->route('admin.positions.edit', ['position' => $role->id])->with('status', 'Posisi disimpan.');
    }

    /**
     * Hanya posisi yang tidak dipakai staf mana pun yang bisa dihapus, supaya tidak ada staf yang tiba-tiba kehilangan haknya.
     */
    public function destroy(int $position): RedirectResponse
    {
        $role = $this->find($position);
        $used = $this->staffCounts()[$role->id] ?? 0;

        if ($used > 0) {
            return redirect()->route('admin.positions.edit', ['position' => $role->id])
                ->with('error', 'Posisi '.$role->name.' masih dipakai '.$used.' staf. Pindahkan stafnya ke posisi lain dulu.');
        }

        $name = $role->name;
        $role->delete();

        return redirect()->route('admin.positions.index')->with('status', 'Posisi '.$name.' dihapus.');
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
