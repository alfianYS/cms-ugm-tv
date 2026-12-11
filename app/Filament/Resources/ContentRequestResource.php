<?php

namespace App\Filament\Resources;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ContentRequestResource extends Resource
{
    protected static ?string $model = ContentRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Permintaan konten';

    protected static ?string $modelLabel = 'permintaan konten';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Judul')->required()->maxLength(255),
            Textarea::make('description')->label('Deskripsi')->nullable(),
            DateTimePicker::make('requested_start_at')->label('Mulai tayang')->required(),
            DateTimePicker::make('requested_end_at')->label('Selesai tayang')->required()->after('requested_start_at'),
            FileUpload::make('media_upload')->label('Media')->disk('media')->directory('temporary')
                ->visibility('private')->acceptedFileTypes(['image/jpeg', 'image/png', 'video/mp4'])
                ->maxSize(204800)->storeFiles(false)
                ->visible(fn (?ContentRequest $record): bool => ! $record || in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested, ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published], true)),
        ]);
    }

    public static function table(Table $table): Table
    {
        $user = Auth::user();

        return $table->poll('30s')->columns([
            TextColumn::make('title')->label('Judul')->searchable(),
            TextColumn::make('requester.name')->label('Pengaju')->searchable()->visible(fn (): bool => Auth::user()?->hasAnyRole(['approver', 'operator', 'admin']) ?? false),
            TextColumn::make('status')->label('Status')->badge(),
            TextColumn::make('requested_start_at')->label('Mulai')->dateTime(),
            TextColumn::make('requested_end_at')->label('Selesai')->dateTime(),
        ])->filters([
            SelectFilter::make('status')->label('Status')->options(collect(ContentStatus::cases())->mapWithKeys(fn (ContentStatus $status): array => [$status->value => $status->value])),
            Filter::make('requested_dates')->label('Tanggal tayang')->schema([
                DatePicker::make('from')->label('Dari'),
                DatePicker::make('until')->label('Sampai'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('requested_start_at', '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('requested_start_at', '<=', $date))),
            SelectFilter::make('user_id')->label('Pengaju')->relationship('requester', 'name')->visible(fn (): bool => Auth::user()?->hasAnyRole(['approver', 'operator', 'admin']) ?? false),
        ])->recordActions([
            Action::make('preview')
                ->label('Pratinjau media')
                ->url(fn (ContentRequest $record): ?string => $record->mediaAssets()->latest('id')->first() ? route('media.show', $record->mediaAssets()->latest('id')->first()) : null)
                ->openUrlInNewTab(),
            Action::make('submit')
                ->label('Kirim')
                ->visible(fn (ContentRequest $record): bool => $record->user_id === Auth::id() && in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true))
                ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Submitted, Auth::user())),
            Action::make('cancel')
                ->label('Batalkan')
                ->visible(fn (ContentRequest $record): bool => $record->user_id === Auth::id() && in_array($record->status, [ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved], true))
                ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Cancelled, Auth::user())),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContentRequests::route('/'),
            'create' => Pages\CreateContentRequest::route('/create'),
            'edit' => Pages\EditContentRequest::route('/{record}/edit'),
        ];
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->hasAnyRole(['pengaju', 'approver', 'operator', 'admin']) ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Auth::user();

        return $user?->hasAnyRole(['approver', 'operator', 'admin'])
            ? $query
            : $query->where('user_id', $user?->getKey());
    }
}
