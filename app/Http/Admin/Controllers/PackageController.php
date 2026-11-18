<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Package;
use Illuminate\Database\Eloquent\Builder;

/**
 * Paket hotel aktif di panel admin (matriks fitur E-16); lihat CatalogItemController.
 */
final class PackageController extends CatalogItemController
{
    /**
     * @return Builder<Package>
     */
    protected function items(): Builder
    {
        return Package::query();
    }

    protected function routeName(): string
    {
        return 'packages';
    }

    protected function labels(): array
    {
        return ['plural' => 'Paket', 'singular' => 'paket'];
    }
}
