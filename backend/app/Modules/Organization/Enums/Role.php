<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * Org-level RBAC roles (Spec 01 / PRD §15). Ordered most→least privileged.
 */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Member = 'member';
    case Viewer = 'viewer';

    /**
     * The permission matrix (PRD §15). Owner has everything.
     *
     * @return array<int, Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Admin => [
                Permission::ManageTeam, Permission::ManageProviders,
                Permission::CreateProjects, Permission::ViewCosts, Permission::ExportReports,
            ],
            self::Manager => [
                Permission::ManageProviders, Permission::CreateProjects,
                Permission::ViewCosts, Permission::ExportReports,
            ],
            self::Member => [Permission::CreateProjects, Permission::ViewCosts],
            self::Viewer => [Permission::ViewCosts],
        };
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Lower rank = more privileged. Used to prevent privilege escalation. */
    public function rank(): int
    {
        return match ($this) {
            self::Owner => 0,
            self::Admin => 1,
            self::Manager => 2,
            self::Member => 3,
            self::Viewer => 4,
        };
    }
}
