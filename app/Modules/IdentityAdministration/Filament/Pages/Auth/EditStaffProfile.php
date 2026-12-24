<?php

namespace App\Modules\IdentityAdministration\Filament\Pages\Auth;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\PasswordWasChanged;
use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

/**
 * Staff change their name and password here, and manage two-factor (Filament
 * adds that section). The email can't be changed here: it is the sign-in
 * name, so only the super admin changes it (step 5b).
 */
final class EditStaffProfile extends EditProfile
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/edit-profile.form.email.label'))
            ->email()
            ->disabled()
            ->dehydrated(false)
            ->helperText('Ask the super admin if your email address changes.');
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);

        if ($record instanceof User && $record->wasChanged('password')) {
            app(AuditTrail::class)->record(AuditEvent::PasswordChanged, $record, causer: $record);
            PasswordWasChanged::sendTo($record);
        }

        return $record;
    }
}
