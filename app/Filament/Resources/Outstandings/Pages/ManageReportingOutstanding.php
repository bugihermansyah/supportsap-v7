<?php

namespace App\Filament\Resources\Outstandings\Pages;

use App\Enums\ReportingState;
use App\Filament\Resources\Outstandings\OutstandingResource;
use App\Models\Reporting;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\SpatieMediaLibraryImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ManageReportingOutstanding extends ManageRelatedRecords
{
    protected static string $resource = OutstandingResource::class;

    protected static string $relationship = 'reportings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('cause')
                    ->required()
                    ->maxLength(255),
                TextInput::make('score')
                    ->label('Score')
                    ->helperText('Kosongkan untuk memakai perhitungan otomatis. Batas atas mengikuti rumus KPI di General Settings.')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(fn () => Reporting::maxPossibleScore()),
                TextInput::make('evaluation_note')
                    ->label('Evaluation Note')
                    ->maxLength(255),
            ]);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ticket & location')
                    ->schema([
                        TextEntry::make('outstanding.number')->label('Ticket'),
                        TextEntry::make('outstanding.location.name')->label('Location'),
                        TextEntry::make('outstanding.title')->label('Problem')->columnSpanFull(),
                    ])
                    ->columns(2),
                Section::make('Work record')
                    ->schema([
                        TextEntry::make('date_visit')->label('Action date')->date('d M Y'),
                        TextEntry::make('work')
                            ->label('Type')
                            ->badge()
                            ->color(fn (?string $state): string => match ($state) {
                                'visit' => 'info',
                                'remote' => 'warning',
                                default => 'gray',
                            }),
                        TextEntry::make('users.name')->label('Support')->badge(),
                        TextEntry::make('state')->label('Stage')->badge(),
                        TextEntry::make('start_work')->label('Started')->dateTime('d M Y, H:i'),
                        TextEntry::make('end_work')->label('Finished')->dateTime('d M Y, H:i'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('pending_reason')->label('Pending reason')->badge(),
                    ])
                    ->columns(2),
                Section::make('Report details')
                    ->schema([
                        TextEntry::make('cause')->label('Reason / cause'),
                        TextEntry::make('revisit')->label('Next target')->date('d M Y'),
                        TextEntry::make('action')->label('Action taken')->html()->columnSpanFull(),
                        TextEntry::make('note')->label('Note')->html()->columnSpanFull(),
                    ])
                    ->columns(2),
                Section::make('Evaluation')
                    ->schema([
                        TextEntry::make('score')
                            ->label('KPI score')
                            ->badge()
                            ->color(fn ($state): string => match (true) {
                                $state === null => 'gray',
                                $state >= 85 => 'success',
                                $state >= 70 => 'warning',
                                default => 'danger',
                            })
                            ->placeholder('Not evaluated'),
                        TextEntry::make('evaluation_note')
                            ->label('Evaluation note')
                            ->placeholder('No evaluation note'),
                    ])
                    ->columns(2),
                Section::make('Photos')
                    ->schema([
                        SpatieMediaLibraryImageEntry::make('attachments')
                            ->collection('attachments')
                            ->hiddenLabel(),
                    ])
                    ->visible(fn (Reporting $record): bool => $record->getMedia('attachments')->isNotEmpty()),
                Section::make('Form Support')
                    ->schema([
                        SpatieMediaLibraryImageEntry::make('form_support')
                            ->collection('form_support')
                            ->hiddenLabel(),
                    ])
                    ->visible(fn (Reporting $record): bool => $record->getMedia('form_support')->isNotEmpty()),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('cause')
            ->columns([
                TextColumn::make('date_visit')
                    ->label('Date Action')
                    ->date('d F Y')
                    ->searchable(),
                TextColumn::make('users.name')
                    ->label('User')
                    ->searchable(),
                TextColumn::make('start_work')
                    ->label('Start')
                    ->dateTime('H:i:s'),
                TextColumn::make('end_work')
                    ->label('End')
                    ->dateTime('H:i:s'),
                TextColumn::make('work_duration')
                    ->label('Duration')
                    ->getStateUsing(function ($record) {
                        if ($record->start_work && $record->end_work) {
                            $start = Carbon::parse($record->start_work);
                            $end = Carbon::parse($record->end_work);

                            return $start->diffForHumans($end, [
                                'parts' => 2, // Menampilkan 2 unit waktu, misalnya: "2 hours 30 minutes"
                                'syntax' => Carbon::DIFF_ABSOLUTE, // Menghilangkan kata seperti "ago"
                            ]);
                        }

                        return '-'; // Jika salah satu kolom tidak ada nilainya
                    }),
                TextColumn::make('work')
                    ->label('Type')
                    ->formatStateUsing(fn ($state) => ucwords($state)),
                TextColumn::make('cause')
                    ->label('Reason')
                    ->html(),
                TextColumn::make('action')
                    ->label('Action')
                    ->html(),
                TextColumn::make('note')
                    ->label('Note')
                    ->html(),
                TextColumn::make('state')
                    ->label('Tahap')
                    ->badge()
                    ->description(fn (Reporting $record) => $record->state === ReportingState::Cancelled
                        ? $record->cancel_reason
                        : null),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('score')
                    ->label('Score')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color(fn ($state): string => match (true) {
                        $state >= 85 => 'success',
                        $state >= 70 => 'warning',
                        $state !== null => 'danger',
                        default => 'gray',
                    }),
                SpatieMediaLibraryImageColumn::make('attachments')
                    ->allCollections()
                    ->filterMediaUsing(fn ($media) => $media->filter(fn ($item) => in_array($item->collection_name, ['default', 'attachments'])))
                    ->imageGallery()
                    ->stacked()
                    ->circular()
                    ->overlap(6)
                    ->ring(3, '#ffffffff'),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                // CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth(Width::ScreenExtraLarge),
                ViewAction::make()
                    ->modalWidth(Width::ScreenExtraLarge),
                DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading('Hapus reporting?')
                    ->modalDescription('Reporting, penugasan support, lampiran, dan riwayat email terkait akan dihapus permanen. Data outstanding tetap disimpan.')
                    ->modalSubmitActionLabel('Ya, hapus'),
            ])
            ->toolbarActions([
                //
            ]);
    }
}
