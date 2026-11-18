<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Catalog\Promo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Promo hotel aktif (bukan kode promo) di panel admin (matriks fitur E-16); lihat CatalogItemController.
 */
final class PromoController extends CatalogItemController
{
    /**
     * @return Builder<Promo>
     */
    protected function items(): Builder
    {
        return Promo::query();
    }

    protected function routeName(): string
    {
        return 'promos';
    }

    protected function labels(): array
    {
        return ['plural' => 'Promo', 'singular' => 'promo'];
    }
}
