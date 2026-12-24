<?php

namespace App\Support;

class Money
{
    public static function vnd(int|float|null $amount): string
    {
        return number_format((float) $amount, 0, ',', '.') . '₫';
    }
}
