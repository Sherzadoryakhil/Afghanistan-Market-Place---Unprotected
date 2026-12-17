<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $provinces = [
            'Badakhshan', 'Badghis', 'Baghlan', 'Balkh', 'Bamyan', 'Daykundi',
            'Farah', 'Faryab', 'Ghazni', 'Ghor', 'Helmand', 'Herat',
            'Jowzjan', 'Kabul', 'Kandahar', 'Kapisa', 'Khost', 'Kunar',
            'Kunduz', 'Laghman', 'Logar', 'Nangarhar', 'Nimruz', 'Nuristan',
            'Paktia', 'Paktika', 'Panjshir', 'Parwan', 'Samangan', 'Sar-e Pol',
            'Takhar', 'Urozgan', 'Wardak', 'Zabul',
        ];

        foreach ($provinces as $province) {
            Location::updateOrCreate(['province' => $province]);
        }
    }
}
