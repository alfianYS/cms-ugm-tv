<?php

namespace App\Filament\Pages;

use App\Enums\ContentStatus;
use App\Models\ContentRequest;
use App\Services\ContentWorkflowService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ReviewQueue extends Page
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.review-queue';

    public static function canAccess(): bool
    {
        return Auth::user()?->hasRole('approver') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ContentRequest::query()->with(['requester', 'reviewer', 'approvals'])
                ->whereIn('status', [ContentStatus::Submitted, ContentStatus::UnderReview]))
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('requester.name')->label('Pengaju'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('reviewer.name')->label('Reviewer'),
            ])
            ->recordActions([
                Action::make('claim')->label('Mulai review')
                    ->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::Submitted && (int) $record->user_id !== (int) Auth::id())
                    ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::UnderReview, Auth::user())),
                Action::make('release')->label('Lepas review')
                    ->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::UnderReview && (int) $record->reviewed_by === (int) Auth::id())
                    ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Submitted, Auth::user())),
                Action::make('approve')->label('Setujui')
                    ->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::UnderReview && (int) $record->reviewed_by === (int) Auth::id() && (int) $record->user_id !== (int) Auth::id())
                    ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Approved, Auth::user())),
                Action::make('reject')->label('Tolak')->color('danger')->schema([Textarea::make('note')->label('Alasan penolakan')->required()])
                    ->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::UnderReview && (int) $record->reviewed_by === (int) Auth::id() && (int) $record->user_id !== (int) Auth::id())
                    ->action(fn (ContentRequest $record, array $data) => app(ContentWorkflowService::class)->transition($record, ContentStatus::Rejected, Auth::user(), $data['note'])),
                Action::make('requestRevision')->label('Minta revisi')->schema([Textarea::make('note')->label('Catatan revisi')->required()])
                    ->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::UnderReview && (int) $record->reviewed_by === (int) Auth::id() && (int) $record->user_id !== (int) Auth::id())
                    ->action(fn (ContentRequest $record, array $data) => app(ContentWorkflowService::class)->transition($record, ContentStatus::RevisionRequested, Auth::user(), $data['note'])),
            ]);
    }
}
