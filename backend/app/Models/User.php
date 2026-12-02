<?php

declare(strict_types=1);

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class User extends \Modules\Core\Models\User implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->disabled_at === null && $this->hasAnyRole([
            'admin',
            'coordinator',
            'secretary',
            'media',
            'section_lead',
            'section_secretary',
            'section_treasurer',
        ]);
    }
}
