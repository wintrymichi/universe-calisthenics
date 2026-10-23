<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un'entrata usata da un abbonamento a entrate.
 */
class MembershipEntry extends Model
{
    protected $fillable = ['used_on', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'used_on' => 'date',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
