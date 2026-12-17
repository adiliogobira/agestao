<?php
namespace App\Module\Product\Service;

use App\Module\Product\Entity\Product;

final class PriceCalculator
{
    public function calculate(Product $product, ?string $globalRate): string
    {
        $rate = $globalRate !== null && $globalRate !== '' ? (float) $globalRate : (float) $product->getAliquota();
        $price = (float) $product->getPreco();
        return number_format($price * (1 + ($rate / 100)), 2, '.', '');
    }
}
