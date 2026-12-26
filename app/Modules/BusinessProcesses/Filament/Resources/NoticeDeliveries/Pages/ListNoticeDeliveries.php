<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\Pages;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\NoticeDeliveryResource;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Notices\TestNotice;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

final class ListNoticeDeliveries extends ListRecords
{
    protected static string $resource = NoticeDeliveryResource::class;

    public function getSubheading(): string
    {
        return 'Every notice the portal sent, to whom, and whether it reached the bell and the inbox. Nobody can change or delete an entry.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestNotice')
                ->label('Send me a test notice')
                ->icon('heroicon-o-paper-airplane')
                ->authorize('sendTest', NoticeDelivery::class)
                ->requiresConfirmation()
                ->modalDescription('It goes to you only: into your bell, and to your email address. The list below shows what happened to it.')
                ->action(function (TestNotice $test): void {
                    $user = Filament::auth()->user();
                    $delivery = $user instanceof User ? $test->sendTo($user) : null;

                    if ($delivery === null) {
                        Notification::make()->warning()
                            ->title('You sent '.TestNotice::PER_HOUR.' test notices in the last hour. Try again later.')
                            ->send();

                        return;
                    }

                    Notification::make()->success()
                        ->title(match ($delivery->email_status) {
                            DeliveryStatus::NotSent => 'Test notice sent to your bell. Its email wasn’t sent: '.$delivery->email_error,
                            default => 'Test notice sent to your bell and your email. Its email shows below once it goes.',
                        })
                        ->send();
                }),
        ];
    }
}
