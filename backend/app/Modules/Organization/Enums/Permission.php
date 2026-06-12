<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

/**
 * Org-scoped permissions (PRD §15). Mapped to roles in Role::permissions().
 */
enum Permission: string
{
    case ManageTeam = 'manage_team';         // invite / remove members, change roles
    case ManageBilling = 'manage_billing';   // plan + payment
    case ManageProviders = 'manage_providers';
    case CreateProjects = 'create_projects';
    case ViewCosts = 'view_costs';
    case ExportReports = 'export_reports';
}
