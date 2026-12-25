<?php

namespace App\Modules\Sports\Models;

use App\Modules\Branches\Models\BusinessBranch;
use App\Modules\Businesses\Models\Business;
use App\Modules\Services\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sport extends Model
{
    protected $fillable = [
        'business_id',
        'branch_id',
        'name',
        'slug',
        'icon',
        'color',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(BusinessBranch::class, 'branch_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
