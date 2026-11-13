<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ActiveHotelController extends Controller
{
    /**
     * Mengganti hotel yang sedang dikelola. Hotel yang tidak ditugaskan ke staf ditolak (403).
     */
    public function update(Request $request, ActiveHotel $activeHotel): RedirectResponse
    {
        $validated = $request->validate([
            'hotel_id' => ['required', 'integer'],
        ]);

        /** @var Staff $staff */
        $staff = $request->user('staff');

        $activeHotel->switch($staff, Hotel::query()->whereKey($validated['hotel_id'])->firstOrFail());

        return redirect()->route('admin.dashboard');
    }
}
