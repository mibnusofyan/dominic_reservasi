<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Facility;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fasilitas hotel aktif di panel admin (matriks fitur E-16); lihat CatalogItemController.
 */
final class FacilityController extends CatalogItemController
{
    /**
     * @return Builder<Facility>
     */
    protected function items(): Builder
    {
        return Facility::query();
    }

    protected function routeName(): string
    {
        return 'facilities';
    }

    protected function labels(): array
    {
        return ['plural' => 'Fasilitas', 'singular' => 'fasilitas'];
    }
}
