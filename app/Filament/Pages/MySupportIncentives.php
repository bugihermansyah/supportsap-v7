<?php

namespace App\Filament\Pages;

use App\Models\Reporting;
use App\Models\SupportIncentive;
use App\Services\SupportIncentiveClaimService;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class MySupportIncentives extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected string $view = 'filament.pages.reports.support-incentive-report';

    protected static ?string $title = 'Insentif Saya';

    protected static ?string $navigationLabel = 'Insentif Saya';

    protected static string|\UnitEnum|null $navigationGroup = 'Work';

    protected static ?int $navigationSort = 16;

    public function getSubheading(): ?HtmlString
    {
        return new HtmlString('<span class="text-sm whitespace-nowrap">Insentif dihitung otomatis dari Visit yang memenuhi syarat. Helpdesk memeriksa Form Support.</span>');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SupportIncentive::query()
                ->where('support_user_id', auth()->id())
                ->with(['reportings.outstanding.location', 'reportings.media', 'verifier']))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('reportings_count')
                    ->label('Laporan')
                    ->counts('reportings')
                    ->sortable(),
                TextColumn::make('reportings')
                    ->label('Lokasi')
                    ->state(fn (SupportIncentive $record): string => $record->reportings
                        ->map(fn (Reporting $reporting): ?string => $reporting->outstanding?->location?->name)
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge(),
                TextColumn::make('rate')
                    ->label('Insentif')
                    ->formatStateUsing(fn ($state): string => 'Rp '.number_format((int) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('decision_note')
                    ->label('Catatan Helpdesk')
                    ->placeholder('-')
                    ->limit(70)
                    ->toggleable(),
                TextColumn::make('verifier.name')
                    ->label('Diperiksa oleh')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('month')
                    ->label('Bulan')
                    ->options(fn (): array => $this->monthOptions())
                    ->default(now()->format('Y-m'))
                    ->query(function (Builder $query, array $data): Builder {
                        $month = CarbonImmutable::createFromFormat('!Y-m', $data['value'] ?? now()->format('Y-m'));
                        $from = $month->startOfMonth()->toDateString();
                        $until = $month->endOfMonth()->toDateString();

                        app(SupportIncentiveClaimService::class)->createMissingCandidates($from, $until);

                        return $query->whereBetween('work_date', [$from, $until]);
                    }),
            ])
            ->recordActions([
                Action::make('viewFormSupport')
                    ->label(fn (SupportIncentive $record): string => 'Lihat Form Support ('.$record->reportings->sum(fn (Reporting $reporting): int => $reporting->getMedia('form_support')->count()).')')
                    ->icon('heroicon-o-document-text')
                    ->visible(fn (SupportIncentive $record): bool => $record->reportings->isNotEmpty())
                    ->modalHeading(fn (SupportIncentive $record): string => 'Form Support - '.$record->work_date->format('d M Y'))
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (SupportIncentive $record) => view(
                        'filament.pages.reports.support-incentive-form-preview',
                        ['evidenceGroups' => $record->reportings->map(fn (Reporting $reporting): array => [
                            'location' => $reporting->outstanding?->location?->name ?? 'Lokasi tidak diketahui',
                            'title' => $reporting->outstanding?->title ?? 'Reporting',
                            'mediaItems' => $reporting->getMedia('form_support'),
                        ])],
                    )),
            ])
            ->toolbarActions([]);
    }

    /** @return array<string, string> */
    private function monthOptions(): array
    {
        return collect(range(0, 35))
            ->mapWithKeys(function (int $offset): array {
                $month = now()->startOfMonth()->subMonths($offset);

                return [$month->format('Y-m') => $month->locale('id')->translatedFormat('F Y')];
            })
            ->all();
    }
}
