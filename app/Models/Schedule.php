<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Schedule extends Model
{
    protected $fillable = ['content_request_id', 'screen_id', 'start_at', 'end_at', 'created_by', 'sync_status', 'sync_attempts', 'last_error', 'xibo_media_id', 'xibo_layout_id', 'xibo_event_id', 'published_at'];

    protected function casts(): array
    {
        return ['sync_status' => SyncStatus::class, 'start_at' => 'datetime', 'end_at' => 'datetime', 'published_at' => 'datetime', 'sync_attempts' => 'integer'];
    }

    public function contentRequest(): BelongsTo
    {
        return $this->belongsTo(ContentRequest::class);
    }

    public function screen(): BelongsTo
    {
        return $this->belongsTo(Screen::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
