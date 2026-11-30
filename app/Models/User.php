<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'is_active',
    'is_design_lead',
    'is_primary_production',
    'is_om_lead',
    'staff_theme',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'ADMIN';

    public const ROLE_OM = 'OPERATION_MANAGEMENT';

    public const ROLE_CUSTOMER_SERVICE = 'CUSTOMER_SERVICE';

    public const ROLE_DESIGNER = 'DESIGNER';

    public const ROLE_DIGITAL_DESIGNER = 'DIGITAL_DESIGNER';

    public const DESIGNER_ROLES = [
        self::ROLE_DESIGNER,
        self::ROLE_DIGITAL_DESIGNER,
    ];

    public const ROLE_PRODUCTION = 'PRODUCTION';

    public const STAFF_THEME_DEFAULT = 'default';

    public const STAFF_THEMES = [
        self::STAFF_THEME_DEFAULT,
        'modern_blue',
        'indigo_violet',
        'warm_orange',
        'amber_gold',
        'dusty_rose',
        'rose_burgundy',
    ];

    /** @deprecated Use ROLE_PRODUCTION. */
    public const ROLE_PRINTING = self::ROLE_PRODUCTION;

    /** @deprecated Packing responsibilities are now part of ROLE_OM. */
    public const ROLE_PACKING = self::ROLE_OM;

    public const STAFF_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_OM,
        self::ROLE_CUSTOMER_SERVICE,
        self::ROLE_DESIGNER,
        self::ROLE_DIGITAL_DESIGNER,
        self::ROLE_PRODUCTION,
    ];

    public function isActiveStaff(): bool
    {
        return $this->is_active
            && in_array($this->role, self::STAFF_ROLES, true);
    }

    public function isAdmin(): bool
    {
        return $this->isActiveStaff()
            && $this->role === self::ROLE_ADMIN;
    }

    public function hasStaffRole(string $role): bool
    {
        return $this->isActiveStaff()
            && ($this->role === $role
                || ($role === self::ROLE_DESIGNER && in_array($this->role, self::DESIGNER_ROLES, true)));
    }

    public function isOperationManagement(): bool
    {
        return $this->isActiveStaff() && in_array($this->role, [self::ROLE_ADMIN, self::ROLE_OM], true);
    }

    public function isDesignLeader(): bool
    {
        return $this->isActiveStaff()
            && $this->role === self::ROLE_DESIGNER
            && $this->is_design_lead;
    }

    public function isProductionLeader(): bool
    {
        return $this->isActiveStaff()
            && $this->role === self::ROLE_PRODUCTION
            && $this->is_primary_production;
    }

    public function canManageOrderAssignments(): bool
    {
        return $this->isAdmin() || $this->isOmLeader();
    }

    public function isOmLeader(): bool
    {
        return $this->isActiveStaff()
            && $this->role === self::ROLE_OM
            && $this->is_om_lead;
    }

    public function isCustomerService(): bool
    {
        return $this->isActiveStaff()
            && $this->role === self::ROLE_CUSTOMER_SERVICE;
    }

    /**
     * Customer Service can monitor every department, but cannot manage its work.
     */
    public function canMonitorAllDepartments(): bool
    {
        return $this->isOperationManagement() || $this->isCustomerService();
    }

    public function canViewAllProgressUpdates(): bool
    {
        return $this->canMonitorAllDepartments();
    }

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
            'is_active' => 'boolean',
            'is_design_lead' => 'boolean',
            'is_primary_production' => 'boolean',
            'is_om_lead' => 'boolean',
        ];
    }
}
