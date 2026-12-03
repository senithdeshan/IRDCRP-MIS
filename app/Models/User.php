<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\MisPasswordResetNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'designation',
        'phone',
        'permissions',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function hasModulePermission(string $module, string $action = 'view'): bool
    {
        $permissions = $this->permissions ?? [];
        if (in_array($module.'.'.$action, $permissions, true)) {
            return true;
        }

        $legacyViewPermissions = [
            'dashboard' => 'dashboard.view', 'staff_profile' => 'staff.manage',
            'productive_partnership' => 'productive_partnership.view', 'farmer_organizations' => 'farmer_organizations.view',
            'received_all_eoi' => 'selected_eois.view', 'field_visits' => 'field_visits.view',
            'proposal_preparation' => 'full_proposals.view', 'agreement_signed_fop' => 'agreement_sign_fop.view',
            'youth_women' => 'youth_women.view', 'business_information' => 'business_information.view',
            'component_two' => 'component_two.view', 'cascade_registration' => 'cascade_registration.view',
            'tank_registration' => 'tank_registration.view', 'reports' => 'reports.view', 'settings' => 'settings.manage',
            'projects' => 'projects.view', 'beneficiaries' => 'beneficiaries.view', 'activities' => 'activities.view',
        ];

        return $action === 'view' && isset($legacyViewPermissions[$module])
            && in_array($legacyViewPermissions[$module], $permissions, true);
    }

    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    public function isProtectedSuperAdmin(): bool
    {
        return $this->isSuperAdmin()
            && strcasecmp($this->email, config('app.protected_super_admin_email', 'admin@irdcrp.lk')) === 0;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new MisPasswordResetNotification($token));
    }
}
