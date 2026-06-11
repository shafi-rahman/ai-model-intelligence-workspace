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
}
