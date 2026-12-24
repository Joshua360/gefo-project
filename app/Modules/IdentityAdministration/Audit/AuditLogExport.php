<?php

namespace App\Modules\IdentityAdministration\Audit;

use App\Modules\ProjectPortfolio\Support\SpreadsheetCsv;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Audit log screen's CSV download: the entries the screen shows, with its
 * filters, safe to open in a spreadsheet (SA4). The download itself goes in
 * the audit log, since it holds personal data.
 */
final class AuditLogExport
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Repository $config,
    ) {}

    /**
     * @param  Builder<Activity>  $entries  the screen's filtered, sorted query
     * @param  array<string, mixed>  $filters  the screen's filters, for the audit log
     *
     * @throws RuntimeException when more entries match than one download may hold
     */
    public function download(Builder $entries, array $filters): StreamedResponse
    {
        $count = (clone $entries)->count();
        $limit = $this->maxRows();

        if ($count > $limit) {
            throw new RuntimeException("More than {$limit} entries match. Narrow the dates, then download again.");
        }

        $this->audit->record(AuditEvent::AuditLogExported, details: ['entries' => $count, 'filters' => $filters]);

        $timezone = $this->timezone();

        return response()->streamDownload(function () use ($entries, $timezone): void {
            echo "\u{FEFF}";
            echo SpreadsheetCsv::line(['When (Nairobi time)', 'Event', 'What', 'By', 'About', 'Details', 'IP address', 'Browser', 'Via']);

            foreach ($entries->lazy(500) as $entry) {
                echo SpreadsheetCsv::line([
                    $entry->created_at?->setTimezone($timezone)->format('Y-m-d H:i:s'),
                    (string) $entry->event,
                    AuditEntry::what($entry),
                    AuditEntry::by($entry),
                    AuditEntry::about($entry),
                    AuditEntry::details($entry),
                    AuditEntry::ip($entry),
                    AuditEntry::browser($entry),
                    AuditEntry::via($entry),
                ]);
            }
        }, 'gef-audit-log-'.Date::now($timezone)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function maxRows(): int
    {
        $limit = $this->config->get('gef_staff.audit_export_max_rows');

        return is_int($limit) && $limit > 0 ? $limit : 10000;
    }

    private function timezone(): string
    {
        $timezone = $this->config->get('gef_staff.display_timezone');

        return is_string($timezone) ? $timezone : 'UTC';
    }
}
