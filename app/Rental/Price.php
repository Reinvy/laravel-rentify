<?php

namespace App\Rental;

class Price
{
    public static function total(int $subtotal, int $taxBps, int $insurance = 0, int $delivery = 0, int $deposit = 0): array
    {
        $tax = intdiv($subtotal * $taxBps + 5000, 10000);
        $total = $subtotal + $tax + $insurance + $delivery + $deposit;

        return compact('subtotal', 'tax', 'insurance', 'delivery', 'deposit', 'total');
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
