<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, HasUuids, Notifiable;

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'name',
        'email',
        'phone',
        'whatsapp_number',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_user',
        'imap_pass_enc',
        'imap_enabled',
        'imap_last_sync_at',
        'role',
        'password',
        'google_email',
        'google_refresh_token',
        'google_calendar_id',
        'google_connected_at',
    ];

    public function hasGoogleCalendar(): bool
    {
        return !empty($this->google_refresh_token);
    }

    protected $hidden = [
        'password',
        'remember_token',
        'imap_pass_enc',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'  => 'datetime',
            'google_connected_at'=> 'datetime',
            'imap_last_sync_at'  => 'datetime',
            'imap_enabled'       => 'boolean',
            'password'           => 'hashed',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function hasRole(string|array $roles): bool
    {
        return in_array($this->role, (array) $roles);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(['super_admin', 'admin']);
    }

    public function isInternalAdmin(): bool
    {
        if (!$this->isAdmin()) return false;
        $company = $this->relationLoaded('company') ? $this->company : $this->load('company')->company;
        return $company?->type === 'internal';
    }

    public function isInternal(): bool
    {
        return $this->hasRole(['super_admin', 'admin', 'member']);
    }

    /**
     * Our own team: an internal role (super_admin/admin/member) at the internal company, or with no
     * company. Unlike isInternal(), a "member" of a service provider or agent company is excluded.
     */
    public function isInternalStaff(): bool
    {
        if (!$this->isInternal()) return false;
        $company = $this->relationLoaded('company') ? $this->company : $this->load('company')->company;
        return !$company || $company->type === 'internal';
    }

    public function isInternalMember(): bool
    {
        if ($this->role !== 'member') return false;
        $company = $this->relationLoaded('company') ? $this->company : $this->load('company')->company;
        return $company?->type === 'internal';
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function roleBadgeColor(): string
    {
        return match ($this->role) {
            'super_admin'          => 'bg-purple-100 text-purple-700',
            'admin'                => 'bg-blue-100 text-blue-700',
            'member'               => 'bg-green-100 text-green-700',
            'service_provider_user'=> 'bg-orange-100 text-orange-700',
            'agent_user'           => 'bg-gray-100 text-gray-600',
            default                => 'bg-gray-100 text-gray-600',
        };
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'super_admin'          => 'Super Admin',
            'admin'                => 'Admin',
            'member'               => 'User',
            'service_provider_user'=> 'Service Provider',
            'agent_user'           => 'Agent',
            default                => $this->role,
        };
    }
}
