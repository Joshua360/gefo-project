<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\AuditLog\Pages;

use App\Modules\IdentityAdministration\Audit\AuditLogExport;
use App\Modules\IdentityAdministration\Filament\Resources\AuditLog\AuditLogResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ListAuditLog extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    public function getSubheading(): string
    {
        return 'Who signed in, and who changed whose access, and when. Nobody can change or delete an entry.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->authorize('export', Activity::class)
                ->action(function (): ?StreamedResponse {
                    $entries = $this->getFilteredSortedTableQuery();

                    if ($entries === null) {
                        return null;
                    }

                    try {
                        return app(AuditLogExport::class)->download($entries, $this->activeFilters());
                    } catch (RuntimeException $tooMany) {
                        Notification::make()->warning()->title($tooMany->getMessage())->send();

                        return null;
                    }
                }),
        ];
    }

    /** @return array<string, mixed> the filters in use, for the audit log */
    private function activeFilters(): array
    {
        $filters = [];

        foreach ($this->tableFilters ?? [] as $name => $state) {
            $values = is_array($state) ? array_filter($state, fn (mixed $value): bool => filled($value)) : [];

            if ($values !== []) {
                $filters[(string) $name] = $values;
            }
        }

        return $filters;
    }
}
