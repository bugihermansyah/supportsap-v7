<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SupportIncentiveCategory: string implements HasLabel
{
    case Weekend = 'weekend';
    case PublicHoliday = 'public_holiday';
    case MajorHoliday = 'major_holiday';
    case CollectiveLeave = 'collective_leave';
    case OutCityWeekday = 'out_city_weekday';
    case OutCityWeekend = 'out_city_weekend';
    case OutCityPublicHoliday = 'out_city_public_holiday';
    case OutCityMajorHoliday = 'out_city_major_holiday';

    public function getLabel(): string
    {
        return match ($this) {
            self::Weekend => 'Sabtu/Minggu',
            self::PublicHoliday => 'Tanggal merah',
            self::MajorHoliday => 'Tanggal merah hari besar',
            self::CollectiveLeave => 'Cuti bersama',
            self::OutCityWeekday => 'Luar kota - Senin–Jumat',
            self::OutCityWeekend => 'Luar kota - akhir pekan',
            self::OutCityPublicHoliday => 'Tanggal merah biasa - luar kota',
            self::OutCityMajorHoliday => 'Luar kota - hari besar',
        };
    }
}
