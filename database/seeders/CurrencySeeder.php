<?php

namespace Database\Seeders;

use App\Enums\StatusEnum;
use App\Models\Admin\Currency;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $usd = Currency::firstOrNew(['base' => StatusEnum::true->status()]);
        $usd->default = StatusEnum::true->status();
        $usd->name = 'Us Dollar';
        $usd->code = 'USD';
        $usd->symbol = '$';
        $usd->exchange_rate = 1;
        $usd->save();

        $naira = Currency::firstOrNew(['base' => false]);
        $naira->default = StatusEnum::false->status();
        $naira->name = 'Nigerian Naira';
        $naira->code = 'NGN';
        $naira->symbol = '₦';
        $naira->exchange_rate = 1500;
        $naira->save();

        $eur = Currency::firstOrNew(['base' => false]);
        $eur->default = StatusEnum::false->status();
        $eur->name = 'Euro';
        $eur->code = 'EUR';
        $eur->symbol = '€';
        $eur->exchange_rate = 0.85;
        $eur->save();
    }
}
