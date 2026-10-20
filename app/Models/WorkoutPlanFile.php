<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutPlanFile extends Model
{
    use HasUlids;

    protected $fillable = ['original_name', 'path', 'mime', 'size', 'uploaded_by'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(WorkoutPlan::class, 'workout_plan_id');
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1, ',', "'").' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }
}
