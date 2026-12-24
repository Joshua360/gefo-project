<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\Users\Pages;

use App\Modules\IdentityAdministration\Filament\Resources\Users\UserActions;
use App\Modules\IdentityAdministration\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

final class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): string
    {
        return 'Invite staff, change their role or access, reset two-factor, and deactivate accounts. Every change goes to the audit log.';
    }

    protected function getHeaderActions(): array
    {
        return [UserActions::invite()];
    }

    /** Opened in place of "Invite someone" when the link can't be emailed. */
    public function invitationLinkAction(): Action
    {
        return UserActions::invitationLink();
    }
}
