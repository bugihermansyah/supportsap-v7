<?php

namespace App\Filament\Widgets;

use App\Models\Reporting;
use App\Models\SupportHoliday;
use Carbon\CarbonImmutable;
use Guava\Calendar\Filament\CalendarWidget as FilamentCalendarWidget;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Guava\Calendar\Enums\CalendarViewType;

class CalendarWidget extends FilamentCalendarWidget
{
    protected static bool $isDiscovered = false;

    protected CalendarViewType $calendarView = CalendarViewType::DayGridMonth;

    protected function getEvents(FetchInfo $info): Collection | array | Builder
    {
        $holidayDates = SupportHoliday::query()
            ->whereBetween('holiday_date', [
                $info->start->format('Y-m-d'),
                $info->end->format('Y-m-d'),
            ])
            ->pluck('holiday_date')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->all();

        $query = Reporting::query()
            ->select(['id', 'status', 'date_visit', 'outstanding_id'])
            ->with(['users.team', 'outstanding.location'])
            ->whereNotNull('date_visit')
            ->whereBetween('date_visit', [
                $info->start->format('Y-m-d'),
                $info->end->format('Y-m-d')
            ]);

        $currentUser = auth()->user();
        if ($currentUser?->hasTeamScopedSupportRole() && $currentUser->team_id) {
            $teamId = $currentUser->team_id;
            $query->whereHas('users', function ($q) use ($teamId) {
                $q->where('users.team_id', $teamId);
            });
        }

        $events = $query->get()
            ->flatMap(function ($reporting) use ($currentUser) {
                $statusValue = $reporting->getRawOriginal('status') ?? $reporting->status?->value ?? 'X';
                $statusMap = [
                    '1' => 'F',
                    '0' => 'P',
                    '2' => 'C',
                    '3' => 'T',
                    '4' => 'M',
                ];
                $status = $statusMap[$statusValue] ?? 'X';

                $locationName = $reporting->outstanding?->location?->name ?? 'No Location';

                $users = $reporting->users;
                if ($currentUser?->hasTeamScopedSupportRole() && $currentUser->team_id) {
                    $users = $users->where('team_id', $currentUser->team_id);
                }

                return $users->map(function ($user) use ($status, $locationName, $reporting) {
                    $backgroundColor = $user->team?->color ?? '#6b7280';
                    
                    return \Guava\Calendar\ValueObjects\CalendarEvent::make()
                        ->key($reporting->id . '-' . $user->id)
                        ->title($status . ' | ' . $user->firstname . ' | ' . $locationName)
                        ->start($reporting->date_visit)
                        ->end($reporting->date_visit)
                        ->allDay()
                        ->backgroundColor($backgroundColor);
                });
            });

        $incentiveDates = array_fill_keys($holidayDates, true);
        $date = $info->start->startOfDay();
        $rangeEnd = $info->end->startOfDay();

        while ($date->lt($rangeEnd)) {
            if ($date->isWeekend()) {
                $incentiveDates[$date->toDateString()] = true;
            }

            $date = $date->addDay();
        }

        foreach (array_keys($incentiveDates) as $date) {
            $dateEnd = CarbonImmutable::parse($date)->addDay()->toDateString();

            $events->push(
                CalendarEvent::make()
                    ->key('incentive-background-'.$date)
                    ->title('Tanggal insentif')
                    ->start($date)
                    ->end($dateEnd)
                    ->allDay()
                    ->displayBackground()
                    ->backgroundColor('rgba(168, 135, 42, 0.18)')
            );
        }

        return $events;
    }
}
