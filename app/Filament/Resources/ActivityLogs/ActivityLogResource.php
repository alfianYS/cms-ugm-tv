<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Log aktivitas';

    public static function canViewAny(): bool
    {
        return Auth::user()?->hasRole('admin') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Waktu')->dateTime('d/m/Y H:i:s')->sortable(),
            TextColumn::make('causer.name')->label('Aktor')->placeholder('Sistem')->searchable(),
            TextColumn::make('description')->label('Aktivitas')->searchable(),
            TextColumn::make('subject_type')->label('Jenis objek')->formatStateUsing(fn (?string $state): string => $state ? class_basename($state) : '—'),
            TextColumn::make('subject_id')->label('ID objek')->placeholder('—'),
            TextColumn::make('properties')->label('Perubahan')->formatStateUsing(fn ($state): string => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $state)->wrap(),
        ])->filters([
            SelectFilter::make('causer_id')->label('Aktor')->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $id): Builder => $query->where('causer_id', $id))),
            Filter::make('created_at')->label('Rentang waktu')->schema([
                DatePicker::make('from')->label('Dari'),
                DatePicker::make('until')->label('Sampai'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date))),
            Filter::make('subject')->label('Objek')->schema([
                TextInput::make('type')->label('Jenis'),
                TextInput::make('id')->label('ID'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['type'] ?? null, fn (Builder $query, $type): Builder => $query->where('subject_type', 'like', '%'.$type.'%'))
                ->when($data['id'] ?? null, fn (Builder $query, $id): Builder => $query->where('subject_id', $id))),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivityLogs::route('/')];
    }
}
