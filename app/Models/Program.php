<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'country', 'name', 'type', 'min_investment', 'currency', 'description', 'is_active',
    ];

    protected $casts = [
        'min_investment' => 'decimal:2',
        'is_active'      => 'boolean',
    ];

    const TYPES = [
        'investment'     => 'Investment',
        'real_estate'    => 'Real Estate',
        'company'        => 'Company Formation',
        'passive_income' => 'Passive Income',
        'digital_nomad'  => 'Digital Nomad',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function displayName(): string
    {
        return "{$this->country} — {$this->name}";
    }

    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(Lead::class, 'lead_program')->withPivot('id', 'is_primary');
    }

    public function spConsultants(): BelongsToMany
    {
        return $this->belongsToMany(SpConsultant::class, 'sp_consultant_program')
            ->withPivot('priority')
            ->orderByPivot('priority');
    }

    public function pricing(): HasMany
    {
        return $this->hasMany(ProgramPricing::class)->orderByDesc('effective_from');
    }

    public function latestPricingFor(string $serviceProviderId): ?ProgramPricing
    {
        return ProgramPricing::latestFor($this->id, $serviceProviderId);
    }
}
