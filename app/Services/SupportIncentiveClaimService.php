<?php

namespace App\Services;

use App\Enums\SupportHolidayType;
use App\Enums\SupportIncentiveCategory;
use App\Enums\SupportIncentiveStatus;
use App\Models\Reporting;
use App\Models\SupportHoliday;
use App\Models\SupportIncentive;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class SupportIncentiveClaimService
{
    public function __construct(private readonly SupportIncentiveRates $rates) {}

    /** Sync every qualifying report for each support/day into a single QC record. */
    public function createMissingCandidates(string $from, string $until): int
    {
        $holidays = SupportHoliday::query()
            ->whereBetween('holiday_date', [$from, $until])
            ->get()
            ->keyBy(fn (SupportHoliday $holiday): string => $holiday->holiday_date->toDateString());

        $dailyCandidates = [];

        Reporting::query()
            ->with(['users.roles', 'outstanding.location'])
            ->whereBetween('date_visit', [$from, $until])
            ->where('work', 'visit')
            ->whereNotNull('status')
            ->whereHas('media', fn (Builder $query) => $query->where('collection_name', 'form_support'))
            ->whereHas('users.roles', fn (Builder $query) => $query->whereIn('name', SupportIncentive::ELIGIBLE_SUPPORT_ROLES))
            ->where(function (Builder $query) use ($from, $until): void {
                $query
                    ->whereRaw('DAYOFWEEK(reportings.date_visit) IN (1, 7)')
                    ->orWhereIn('reportings.date_visit', SupportHoliday::query()
                        ->whereBetween('holiday_date', [$from, $until])
                        ->select('holiday_date'))
                    ->orWhereHas('outstanding.location', fn (Builder $locationQuery) => $locationQuery->where('area_status', 'out'));
            })
            ->orderBy('id')
            ->chunkById(100, function ($reportings) use ($holidays, &$dailyCandidates): void {
                foreach ($reportings as $reporting) {
                    $date = CarbonImmutable::parse($reporting->date_visit);
                    $holiday = $holidays->get($date->toDateString());
                    $category = $this->categoryFor(
                        $date,
                        $holiday,
                        $reporting->outstanding?->location?->area_status === 'out',
                    );

                    foreach ($reporting->users as $support) {
                        if (! $category || ! $support->hasAnyRole(SupportIncentive::ELIGIBLE_SUPPORT_ROLES)) {
                            continue;
                        }

                        $key = $support->id.'|'.$date->toDateString();
                        $rate = $this->rates->forCategory($category);

                        if (! isset($dailyCandidates[$key]) || $rate > $dailyCandidates[$key]['rate']) {
                            $dailyCandidates[$key] = [
                                'support_user_id' => $support->id,
                                'work_date' => $date->toDateString(),
                                'reporting_id' => $reporting->id,
                                'category' => $category,
                                'holiday_name' => $holiday?->name,
                                'rate' => $rate,
                            ];
                        }
                    }
                }
            });

        $created = 0;
        $dailyIncentives = [];

        foreach ($dailyCandidates as $key => $candidate) {
            $incentive = SupportIncentive::query()->firstOrCreate(
                [
                    'support_user_id' => $candidate['support_user_id'],
                    'work_date' => $candidate['work_date'],
                ],
                [
                    'reporting_id' => $candidate['reporting_id'],
                    'category' => $candidate['category'],
                    'holiday_name' => $candidate['holiday_name'],
                    'rate' => $candidate['rate'],
                    'status' => SupportIncentiveStatus::Pending,
                ],
            );

            if ($incentive->wasRecentlyCreated) {
                $created++;
            } elseif ($incentive->status === SupportIncentiveStatus::Pending) {
                $incentive->update([
                    'category' => $candidate['category'],
                    'holiday_name' => $candidate['holiday_name'],
                    'rate' => $candidate['rate'],
                ]);
            }

            $dailyIncentives[$key] = $incentive;
        }

        if ($dailyIncentives !== []) {
            $evidenceByDay = [];

            Reporting::query()
                ->with(['users.roles'])
                ->whereBetween('date_visit', [$from, $until])
                ->where('work', 'visit')
                ->whereNotNull('status')
                ->whereHas('media', fn (Builder $query) => $query->where('collection_name', 'form_support'))
                ->whereHas('users.roles', fn (Builder $query) => $query->whereIn('name', SupportIncentive::ELIGIBLE_SUPPORT_ROLES))
                ->orderBy('id')
                ->chunkById(100, function ($reportings) use ($dailyIncentives, &$evidenceByDay): void {
                    foreach ($reportings as $reporting) {
                        $date = CarbonImmutable::parse($reporting->date_visit)->toDateString();

                        foreach ($reporting->users as $support) {
                            $key = $support->id.'|'.$date;

                            if (isset($dailyIncentives[$key]) && $support->hasAnyRole(SupportIncentive::ELIGIBLE_SUPPORT_ROLES)) {
                                $evidenceByDay[$key][] = $reporting->id;
                            }
                        }
                    }
                });

            foreach ($evidenceByDay as $key => $reportingIds) {
                $dailyIncentives[$key]->reportings()->syncWithoutDetaching($reportingIds);
            }
        }

        return $created;
    }

    private function categoryFor(CarbonImmutable $date, ?SupportHoliday $holiday, bool $isOutCity): ?SupportIncentiveCategory
    {
        if ($holiday?->category === SupportHolidayType::CollectiveLeave) {
            return SupportIncentiveCategory::CollectiveLeave;
        }

        if ($isOutCity) {
            if ($holiday?->category === SupportHolidayType::MajorHoliday) {
                return SupportIncentiveCategory::OutCityMajorHoliday;
            }

            if ($holiday?->category === SupportHolidayType::PublicHoliday) {
                return SupportIncentiveCategory::OutCityPublicHoliday;
            }

            return $date->isWeekend()
                ? SupportIncentiveCategory::OutCityWeekend
                : SupportIncentiveCategory::OutCityWeekday;
        }

        if ($holiday?->category === SupportHolidayType::MajorHoliday) {
            return SupportIncentiveCategory::MajorHoliday;
        }

        if ($holiday) {
            return SupportIncentiveCategory::PublicHoliday;
        }

        return $date->isWeekend() ? SupportIncentiveCategory::Weekend : null;
    }
}
