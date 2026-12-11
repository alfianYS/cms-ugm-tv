<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Screen extends Model
{
    protected $fillable = ['name', 'xibo_display_id', 'xibo_display_group_id', 'xibo_resolution_id', 'location', 'resolution_width', 'resolution_height', 'orientation', 'is_active', 'last_synced_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_synced_at' => 'datetime'];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
