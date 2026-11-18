<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Event;
use App\Domain\Hotel\Hotel;
use App\Domain\Staff\ActiveHotel;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Event dan berita hotel aktif (matriks fitur E-16): daftar terbaru lebih dulu, tambah, ubah, dan hapus. Setiap event
 * punya judul, isi teks biasa, tanggal mulai dan selesai yang boleh kosong, satu gambar, dan pembuatnya. Hak aksesnya
 * permission events.manage (routes/admin.php).
 */
final class EventController extends Controller
{
    public const string COLLECTION = 'image';

    public const int MAX_TITLE = 100;

    public const int MAX_CONTENT = 10000;

    public function __construct(private readonly ActiveHotel $activeHotel) {}

    public function index(Request $request): View
    {
        // Urutan yang sama dengan halaman event di situs: tanggal mulai terbaru, event tanpa tanggal di akhir.
        $events = Event::query()
            ->where('hotel_id', $this->hotel($request)->id)
            ->with(['media', 'creator'])
            ->latest('starts_on')
            ->latest('id')
            ->get();

        return view('admin.events.index', ['events' => $events]);
    }

    public function create(Request $request): View
    {
        $this->hotel($request);

        return view('admin.events.form', ['event' => new Event, 'image' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hotel = $this->hotel($request);
        $data = $this->validated($request);

        $event = Event::query()->create($data + ['hotel_id' => $hotel->id, 'created_by' => $this->staff($request)->id]);
        $image = $request->file('image');
        if ($image instanceof UploadedFile) {
            $event->addMedia($image)->toMediaCollection(self::COLLECTION);
        }

        return redirect()->route('admin.events.index')->with('status', 'Event ditambahkan.');
    }

    public function edit(Request $request, int $event): View
    {
        $model = $this->event($request, $event);

        return view('admin.events.form', ['event' => $model, 'image' => Gallery::images($model, self::COLLECTION)->first()]);
    }

    /**
     * Mengubah isi event, mengganti gambar bila ada yang diunggah, atau menghapusnya bila diminta. Pembuatnya tetap.
     */
    public function update(Request $request, int $event): RedirectResponse
    {
        $model = $this->event($request, $event);

        $model->update($this->validated($request));

        $image = $request->file('image');
        if ($image instanceof UploadedFile) {
            Gallery::replace($model, self::COLLECTION, $image);
        } elseif ($request->boolean('remove_image')) {
            Gallery::clear($model, self::COLLECTION);
        }

        return redirect()->route('admin.events.edit', ['event' => $model->id])->with('status', 'Event disimpan.');
    }

    /**
     * Menghapus event beserta gambarnya (berkas asli dan ukuran turunannya ikut terhapus).
     */
    public function destroy(Request $request, int $event): RedirectResponse
    {
        $this->event($request, $event)->delete();

        return redirect()->route('admin.events.index')->with('status', 'Event dihapus.');
    }

    /**
     * @return array{title: string, content: string|null, starts_on: string|null, ends_on: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:'.self::MAX_TITLE],
            'content' => ['nullable', 'string', 'max:'.self::MAX_CONTENT],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'image' => ['nullable', ...Gallery::fileRules()],
        ], [
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            ...Gallery::fileMessages('image'),
        ], ['title' => 'judul', 'content' => 'isi', 'starts_on' => 'tanggal mulai', 'ends_on' => 'tanggal selesai', 'image' => 'gambar']);

        return [
            'title' => $data['title'],
            'content' => $data['content'] ?? null,
            'starts_on' => $data['starts_on'] ?? null,
            'ends_on' => $data['ends_on'] ?? null,
        ];
    }

    private function event(Request $request, int $id): Event
    {
        return Event::query()->where('hotel_id', $this->hotel($request)->id)->findOrFail($id);
    }

    private function hotel(Request $request): Hotel
    {
        $hotel = $this->activeHotel->for($this->staff($request));

        abort_if($hotel === null, 403, 'Akun Anda belum ditugaskan ke hotel mana pun.');

        return $hotel;
    }

    private function staff(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }
}
