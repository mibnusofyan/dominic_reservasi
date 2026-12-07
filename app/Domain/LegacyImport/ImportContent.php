<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * Konten situs hotel: teks beranda, slider, fasilitas, galeri, paket, promo, dan event.
 *
 * Yang diimpor di sini adalah barisnya. Berkas gambarnya dipindahkan oleh langkah tersendiri,
 * karena memerlukan akses ke folder gambar sistem lama.
 */
final class ImportContent extends Importer
{
    /** Bagian beranda yang judulnya bisa diatur hotel: nama kunci baru → awalan kolom lama. */
    private const array SECTIONS = [
        'gallery' => 'title_galery',
        'favorite' => 'title_favorite',
        'awesome' => 'title_awesome',
        'news' => 'title_news',
        'review' => 'title_review',
    ];

    /** @var array<int, int> */
    private array $hotelIds = [];

    public function run(ImportContext $context): void
    {
        $this->hotelIds = $context->target->table('hotels')->pluck('id')->flip()->all();

        $this->hotelContents($context);
        $this->sliders($context);
        $this->simple($context, 'fasilitas', 'facilities');
        $this->simple($context, 'paket', 'packages');
        $this->simple($context, 'promo', 'promos');
        $this->gallery($context);
        $this->events($context);
    }

    /**
     * Tabel "overview" dan "home_conten" digabung menjadi satu baris per hotel.
     */
    private function hotelContents(ImportContext $context): void
    {
        $now = now();
        $rows = [];

        foreach ($context->legacy->table('overview')->orderBy('id')->get() as $row) {
            $context->report->read('hotel_contents', 1);

            if (! $this->hasHotel($context, 'hotel_contents', $row->hotel_id)) {
                continue;
            }

            if (isset($rows[(int) $row->hotel_id])) {
                $context->report->skip('hotel_contents', 'overview ganda untuk satu hotel; yang terbaru dipakai');
            }

            $rows[(int) $row->hotel_id] = [
                'hotel_id' => (int) $row->hotel_id,
                'overview_title' => $this->bilingual($row->title_indo, $row->title_en),
                'overview_description' => $this->bilingual($row->deskripsi_indo, $row->deskripsi_en, plain: true),
                'section_titles' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($context->legacy->table('home_conten')->orderBy('id')->get() as $row) {
            $context->report->read('hotel_contents', 1);

            if (! $this->hasHotel($context, 'hotel_contents', $row->hotel_id)) {
                continue;
            }

            $titles = [];

            foreach (self::SECTIONS as $section => $column) {
                $title = $this->translations($row->{$column.'_in'}, $row->{$column.'_en'});

                if ($title !== []) {
                    $titles[$section] = $title;
                }
            }

            $hotelId = (int) $row->hotel_id;
            $rows[$hotelId] ??= [
                'hotel_id' => $hotelId, 'overview_title' => null, 'overview_description' => null,
                'section_titles' => null, 'created_at' => $now, 'updated_at' => $now,
            ];
            $rows[$hotelId]['section_titles'] = $titles === [] ? null : json_encode($titles, JSON_UNESCAPED_UNICODE);
        }

        $this->upsert($context, 'hotel_contents', array_values($rows), ['hotel_id']);
    }

    private function sliders(ImportContext $context): void
    {
        $now = now();
        $rows = [];
        $position = [];

        foreach ($context->legacy->table('slider_home')->orderBy('id')->get() as $row) {
            $context->report->read('sliders', 1);

            if (! $this->hasHotel($context, 'sliders', $row->hotel_id)) {
                continue;
            }

            $hotelId = (int) $row->hotel_id;
            $position[$hotelId] = ($position[$hotelId] ?? 0) + 1;

            $rows[] = [
                'id' => (int) $row->id,
                'hotel_id' => $hotelId,
                'title' => $this->bilingual($row->title_indo, $row->title_en),
                'description' => $this->bilingual($row->deskripsi_indo, $row->deskripsi_en, plain: true),
                'sort_order' => $position[$hotelId],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'sliders', $rows);
    }

    /**
     * Fasilitas, paket, dan promo punya bentuk yang sama di sistem lama.
     */
    private function simple(ImportContext $context, string $legacyTable, string $table): void
    {
        $now = now();
        $rows = [];

        foreach ($context->legacy->table($legacyTable)->orderBy('id')->get() as $row) {
            $context->report->read($table, 1);

            if (! $this->hasHotel($context, $table, $row->hotel_id)) {
                continue;
            }

            $rows[] = [
                'id' => (int) $row->id,
                'hotel_id' => (int) $row->hotel_id,
                'name' => $this->fit($context, $table, 'name', $row->name, 100) ?? 'Tanpa nama',
                'description' => $this->plainText($row->desc),
                'sort_order' => $this->int($row->order),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, $table, $rows);
    }

    private function gallery(ImportContext $context): void
    {
        $now = now();
        $categories = [];

        foreach ($context->legacy->table('category_galery')->orderBy('id')->get() as $row) {
            $context->report->read('gallery_categories', 1);

            if (! $this->hasHotel($context, 'gallery_categories', $row->id_hotel)) {
                continue;
            }

            $categories[(int) $row->id] = [
                'id' => (int) $row->id,
                'hotel_id' => (int) $row->id_hotel,
                'parent_id' => (int) $row->sub_category,
                'name' => $this->fit($context, 'gallery_categories', 'name', $row->nama_category, 100) ?? 'Tanpa nama',
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($categories as $id => $category) {
            $parent = $categories[$category['parent_id']] ?? null;

            // Nilai 0 di sistem lama berarti kategori utama.
            if ($category['parent_id'] === 0) {
                $categories[$id]['parent_id'] = null;
            } elseif ($parent === null || $parent['hotel_id'] !== $category['hotel_id'] || $category['parent_id'] === $id) {
                $context->report->skip('gallery_categories', 'kategori induk tidak ada atau milik hotel lain; dijadikan kategori utama');
                $categories[$id]['parent_id'] = null;
            }
        }

        // Dua tahap, supaya induk sudah ada sebelum anaknya menunjuk ke sana.
        $withoutParents = array_map(static fn (array $category): array => ['parent_id' => null] + $category, array_values($categories));
        $context->target->table('gallery_categories')->upsert($withoutParents, ['id']);
        $this->upsert($context, 'gallery_categories', array_values($categories));

        $rows = [];

        foreach ($context->legacy->table('gallery')->orderBy('id')->get() as $row) {
            $context->report->read('gallery_items', 1);
            $category = $categories[(int) $row->id_category] ?? null;

            if ($category === null) {
                $context->report->skip('gallery_items', 'kategori tidak ada');

                continue;
            }

            // Baris yang gambarnya bernama seperti skrip (misalnya "foto.php.jpg") bukan foto hotel.
            if (LegacyUpload::hasExecutableName((string) $row->img)) {
                $context->report->skip('gallery_items', 'nama berkas gambar berekstensi yang bisa dijalankan, misalnya .php.jpg');
                $context->report->listed('galeri_nama_berkas_berbahaya', (int) $row->id);

                continue;
            }

            $rows[] = [
                'id' => (int) $row->id,
                // Hotel diambil dari kategorinya; kolom hotel di tabel galeri lama boleh kosong.
                'hotel_id' => $category['hotel_id'],
                'gallery_category_id' => $category['id'],
                'title' => $this->fit($context, 'gallery_items', 'title', $row->name, 100) ?? 'Tanpa judul',
                'description' => $this->plainText($row->desc),
                'sort_order' => $this->int($row->sort_order),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'gallery_items', $rows);
    }

    private function events(ImportContext $context): void
    {
        $now = now();
        $staffIds = $context->target->table('staff')->pluck('id')->flip();
        $rows = [];

        foreach ($context->legacy->table('event')->orderBy('id_event')->get() as $row) {
            $context->report->read('events', 1);

            if (! $this->hasHotel($context, 'events', $row->hotel_id)) {
                continue;
            }

            $rows[] = [
                'id' => (int) $row->id_event,
                'hotel_id' => (int) $row->hotel_id,
                'title' => $this->fit($context, 'events', 'title', $row->title, 100) ?? 'Tanpa judul',
                'content' => $this->plainText($row->content),
                'starts_on' => $this->date($row->date_begining),
                'ends_on' => $this->date($row->date_end),
                'created_by' => $staffIds->has((int) $row->id_petugas) ? (int) $row->id_petugas : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'events', $rows);
    }

    private function hasHotel(ImportContext $context, string $table, mixed $hotelId): bool
    {
        if (isset($this->hotelIds[(int) $hotelId])) {
            return true;
        }

        $context->report->skip($table, 'hotel tidak ada');

        return false;
    }

    /**
     * @param  bool  $plain  teks dari editor lama yang HTML-nya dijadikan teks biasa (plainText), seperti deskripsi
     * @return array<string, string>
     */
    private function translations(mixed $indonesian, mixed $english, bool $plain = false): array
    {
        $text = fn (mixed $value): ?string => $plain ? $this->plainText($value) : $this->text($value);

        return array_filter(['id' => $text($indonesian), 'en' => $text($english)], static fn (?string $value): bool => $value !== null);
    }

    /**
     * Pasangan kolom dua bahasa menjadi satu nilai JSON: {"id": "...", "en": "..."}.
     */
    private function bilingual(mixed $indonesian, mixed $english, bool $plain = false): ?string
    {
        $values = $this->translations($indonesian, $english, $plain);

        return $values === [] ? null : (string) json_encode($values, JSON_UNESCAPED_UNICODE);
    }
}
