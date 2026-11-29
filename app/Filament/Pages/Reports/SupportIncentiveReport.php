<?php

namespace App\Filament\Pages\Reports;

use App\Enums\SupportIncentiveCategory;
use App\Enums\SupportIncentiveStatus;
use App\Exports\SupportIncentiveExport;
use App\Models\Reporting;
use App\Models\SupportIncentive;
use App\Models\Team;
use App\Models\User;
use App\Services\SupportIncentiveClaimService;
use Carbon\CarbonImmutable;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class SupportIncentiveReport extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected string $view = 'filament.pages.reports.support-incentive-report';

    protected static ?string $title = 'Insentif Support';

    protected static ?string $navigationLabel = 'Insentif Support';

    protected static string|\UnitEnum|null $navigationGroup = 'Support Reports';

    protected static ?int $navigationSort = 17;

    public function table(Table $table): Table
    {
        return $table
            ->query(SupportIncentive::query()->with([
                'supportUser.team',
                'reportings.outstanding.location',
                'reportings.media',
                'verifier',
            ]))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('supportUser.name')
                    ->label('Support')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('supportUser.team.name')
                    ->label('Tim')
                    ->placeholder('HO')
                    ->sortable(),
                TextColumn::make('reportings')
                    ->label('Lokasi')
                    ->state(fn (SupportIncentive $record): string => $record->reportings
                        ->map(fn (Reporting $reporting): ?string => $reporting->outstanding?->location?->name)
                        ->filter()
                        ->unique()
                        ->implode(', '))
                    ->placeholder('Lokasi belum dipilih')
                    ->wrap(),
                TextColumn::make('reportings_count')
                    ->label('Laporan')
                    ->counts('reportings')
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge(),
                TextColumn::make('holiday_name')
                    ->label('Hari Libur')
                    ->placeholder('-'),
                TextColumn::make('rate')
                    ->label('Insentif')
                    ->formatStateUsing(fn ($state): string => 'Rp '.number_format((int) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Verifikasi')
                    ->badge(),
                TextColumn::make('decision_note')
                    ->label('Catatan verifikasi')
                    ->limit(70)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('verifier.name')
                    ->label('Diverifikasi oleh')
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
                SelectFilter::make('support_user_id')
                    ->label('Support')
                    ->options(fn (): array => User::query()
                        ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', SupportIncentive::ELIGIBLE_SUPPORT_ROLES))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
                SelectFilter::make('team_id')
                    ->label('Tim')
                    ->options(fn (): array => Team::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $teamId): Builder => $q->whereHas('supportUser', fn (Builder $userQuery) => $userQuery->where('team_id', $teamId)),
                    )),
                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(SupportIncentiveCategory::class),
                SelectFilter::make('status')
                    ->label('Verifikasi')
                    ->options(SupportIncentiveStatus::class)
                    ->default(SupportIncentiveStatus::Pending->value),
            ])
            ->headerActions([
                Action::make('exportApproved')
                    ->label('Ekspor XLSX')
                    ->icon('heroicon-o-document-arrow-down')
                    ->action(fn () => Excel::download(
                        new SupportIncentiveExport($this->tableFilters),
                        'insentif-support-disetujui-'.now()->format('Ymd-His').'.xlsx',
                    )),
            ])
            ->recordActions([
                Action::make('openEvidence')
                    ->label(fn (SupportIncentive $record): string => 'Form Support ('.$record->reportings->sum(fn (Reporting $reporting): int => $reporting->getMedia('form_support')->count()).')')
                    ->icon('heroicon-o-document-text')
                    ->modalHeading(fn (SupportIncentive $record): string => 'Form Support - '.$record->supportUser?->name.' - '.$record->work_date->format('d M Y'))
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (SupportIncentive $record) => view(
                        'filament.pages.reports.support-incentive-form-preview',
                        ['evidenceGroups' => $record->reportings->map(fn (Reporting $reporting): array => [
                            'location' => $reporting->outstanding?->location?->name ?? 'Lokasi tidak diketahui',
                            'title' => $reporting->outstanding?->title ?? 'Reporting',
                            'mediaItems' => $reporting->getMedia('form_support'),
                        ]), 'showPrint' => true],
                    ))
                    ->visible(fn (SupportIncentive $record): bool => $record->reportings->isNotEmpty()),
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui insentif?')
                    ->modalDescription('Satu insentif harian akan disahkan setelah seluruh Form Support pada tanggal ini diperiksa.')
                    ->visible(fn (SupportIncentive $record): bool => $record->status === SupportIncentiveStatus::Pending && $record->reportings->isNotEmpty())
                    ->action(function (SupportIncentive $record): void {
                        abort_unless($record->reportings()->exists(), 422);

                        $record->update([
                            'status' => SupportIncentiveStatus::Approved,
                            'verified_by' => auth()->id(),
                            'verified_at' => now(),
                            'decision_note' => null,
                        ]);
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (SupportIncentive $record): bool => $record->status === SupportIncentiveStatus::Pending)
                    ->schema([
                        Textarea::make('decision_note')
                            ->label('Alasan penolakan')
                            ->required()
                            ->maxLength(1000),
                    ])
                    ->action(fn (SupportIncentive $record, array $data) => $record->update([
                        'status' => SupportIncentiveStatus::Rejected,
                        'verified_by' => auth()->id(),
                        'verified_at' => now(),
                        'decision_note' => $data['decision_note'],
                    ])),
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
