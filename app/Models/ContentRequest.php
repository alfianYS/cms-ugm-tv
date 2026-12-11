<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ContentRequest extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'title', 'description', 'status', 'requested_start_at', 'requested_end_at', 'reviewed_by', 'revision_requested_at'];

    protected function casts(): array
    {
        return ['status' => ContentStatus::class, 'requested_start_at' => 'datetime', 'requested_end_at' => 'datetime', 'revision_requested_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function mediaAssets(): HasMany
    {
        return $this->hasMany(MediaAsset::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
