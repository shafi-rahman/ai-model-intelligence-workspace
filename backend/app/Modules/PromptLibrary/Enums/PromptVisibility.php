<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Enums;

enum PromptVisibility: string
{
    case Private = 'private';        // only the creator
    case Team = 'team';              // creator's team (Phase 5)
    case Organization = 'organization'; // everyone in the org
}
