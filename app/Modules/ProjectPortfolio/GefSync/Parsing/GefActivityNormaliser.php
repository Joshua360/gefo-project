<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use SimpleXMLElement;

/**
 * Turns one IATI activity from GEF's files into a GefActivity, following what
 * GEF actually publishes (build plan, "Quirks in the feed"):
 *
 * - The GEF project ID is the last part of the identifier.
 * - The approval date (PIF approval, CEO approval or CEO endorsement) is the
 *   activity date of type 1, which IATI calls the planned start.
 * - The grant is the sum of the commitments, counting a repeated commitment
 *   (same amount, same date) once: one regional project lists its grant twice.
 * - Disbursements are separate payments, not running totals, and a negative
 *   one reverses an earlier payment. A project with two implementing agencies
 *   lists each payment once per agency, so a repeat (same amount, same date)
 *   counts once, as for the grant. GEF lists many payments of 0, which say
 *   nothing and are left out.
 * - Results: GEF lists them only for its newer projects, one per GEF core
 *   indicator. The result's title names the indicator and the indicator's
 *   title gives the unit, such as "Hectares". Each has one period, running
 *   to the project's end, with a target and GEF's actual.
 * - Executing partners have names but no identifiers.
 */
final readonly class GefActivityNormaliser
{
    /**
     * Raise this when the normaliser learns to read more of GEF's files. A
     * file an older version read is downloaded and read again at the next
     * run, even if GEF hasn't changed it, so every project gets the new data.
     * 2: disbursements (step 7a).
     * 3: results (step 7b).
     */
    public const int READER_VERSION = 3;

    /** IATI activity status codes, and the GEF stage each one means. */
    private const array STAGES = [
        // Pipeline/identification: GEF has approved the concept (PIF).
        '1' => ProjectStage::ConceptApproved,
        '2' => ProjectStage::UnderImplementation,
        // Finalisation: the work is done but the accounts aren't closed yet.
        '3' => ProjectStage::Completed,
        '4' => ProjectStage::Completed,
        '5' => ProjectStage::Cancelled,
    ];

    /** IATI activity date types. GEF puts its approval date in type 1, the planned start. */
    private const int APPROVAL = 1;

    private const int ACTUAL_START = 2;

    private const int PLANNED_END = 3;

    private const int ACTUAL_END = 4;

    private const string COMMITMENT = '2';

    private const string DISBURSEMENT = '3';

    private const string IMPLEMENTING_AGENCY = '3';

    private const string EXECUTING_PARTNER = '4';

    public function __construct(private GefSyncSettings $settings) {}

    /**
     * @return GefActivity|null null when the activity isn't for the configured country
     *
     * @throws InvalidActivity
     */
    public function normalise(string $rawXml, string $feed, ?string $sourceAsOf): ?GefActivity
    {
        $activity = $this->load($rawXml);
        $identifier = FeedValues::text((string) $activity->{'iati-identifier'}) ?? '';

        try {
            $share = $this->countryShare($activity);
        } catch (InvalidActivity $invalid) {
            throw new InvalidActivity("Activity {$identifier} was skipped: {$invalid->getMessage()}.");
        }

        if ($share === false) {
            return null;
        }

        $gefProjectId = $this->gefProjectId($identifier);

        try {
            return $this->build($activity, $rawXml, $feed, $sourceAsOf, $identifier, $gefProjectId, $share);
        } catch (InvalidActivity $invalid) {
            throw new InvalidActivity("Activity {$identifier} was skipped: {$invalid->getMessage()}.", $gefProjectId);
        }
    }

    private function build(
        SimpleXMLElement $activity,
        string $rawXml,
        string $feed,
        ?string $sourceAsOf,
        string $identifier,
        string $gefProjectId,
        ?string $share,
    ): GefActivity {
        $title = FeedValues::text((string) $activity->title->narrative);

        if ($title === null) {
            throw new InvalidActivity('it has no title');
        }

        $statusCode = trim((string) $activity->{'activity-status'}['code']);
        $stage = self::STAGES[$statusCode] ?? throw new InvalidActivity(sprintf('its status code "%s" has no matching GEF stage', $statusCode));

        $dates = $this->dates($activity);
        $startDate = $dates[self::ACTUAL_START] ?? null;
        $endDate = $dates[self::ACTUAL_END] ?? $dates[self::PLANNED_END] ?? null;

        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw new InvalidActivity("its end date {$endDate} is before its start date {$startDate}");
        }

        return new GefActivity(
            feed: $feed,
            iatiIdentifier: $identifier,
            gefProjectId: $gefProjectId,
            rawXml: $rawXml,
            sha256: hash('sha256', $rawXml),
            sourceAsOf: $sourceAsOf,
            title: $title,
            description: $this->description($activity),
            stage: $stage,
            approvalDate: $dates[self::APPROVAL] ?? null,
            startDate: $startDate,
            endDate: $endDate,
            grantUsd: $this->grant($activity),
            kenyaSharePercent: $share,
            sectors: $this->sectors($activity),
            implementingAgencies: $this->agencies($activity),
            executingPartners: $this->executingPartners($activity),
            locations: $this->locations($activity),
            disbursements: $this->disbursements($activity),
            results: $this->results($activity),
        );
    }

    private function load(string $rawXml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $activity = simplexml_load_string($rawXml, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($activity === false || $activity->getName() !== 'iati-activity') {
            throw new InvalidActivity('An activity could not be read.');
        }

        return $activity;
    }

    /**
     * The country's share of the activity: false when the country isn't a
     * recipient, null when GEF gives no percentage.
     */
    private function countryShare(SimpleXMLElement $activity): string|false|null
    {
        foreach ($activity->{'recipient-country'} as $country) {
            if (trim((string) $country['code']) === $this->settings->country) {
                return FeedValues::percent((string) $country['percentage'], "{$this->settings->country} share");
            }
        }

        return false;
    }

    private function gefProjectId(string $identifier): string
    {
        $prefix = $this->settings->identifierPrefix;
        $id = substr($identifier, strlen($prefix));

        if (! str_starts_with($identifier, $prefix) || preg_match('/^\d{1,16}$/', $id) !== 1) {
            throw new InvalidActivity("Activity \"{$identifier}\" was skipped: its identifier is not a GEF project identifier.");
        }

        return $id;
    }

    /** @return array<int, string> the first date of each type */
    private function dates(SimpleXMLElement $activity): array
    {
        $dates = [];

        foreach ($activity->{'activity-date'} as $date) {
            $type = (int) trim((string) $date['type']);
            $value = FeedValues::date((string) $date['iso-date'], "date of type {$type}");

            if ($value !== null && ! isset($dates[$type])) {
                $dates[$type] = $value;
            }
        }

        return $dates;
    }

    /** The general description, else the objectives; GEF's boilerplate notes are left out. */
    private function description(SimpleXMLElement $activity): ?string
    {
        foreach (['1', '2'] as $type) {
            foreach ($activity->description as $description) {
                if (trim((string) $description['type']) === $type) {
                    $text = FeedValues::text((string) $description->narrative);

                    if ($text !== null) {
                        return $text;
                    }
                }
            }
        }

        return null;
    }

    private function grant(SimpleXMLElement $activity): ?string
    {
        $defaultCurrency = trim((string) $activity['default-currency']);
        $commitments = [];

        foreach ($activity->transaction as $transaction) {
            if (trim((string) $transaction->{'transaction-type'}['code']) !== self::COMMITMENT) {
                continue;
            }

            $currency = trim((string) $transaction->value['currency']) ?: $defaultCurrency;

            if ($currency !== 'USD') {
                throw new InvalidActivity(sprintf('its commitment is in "%s", not US dollars', $currency));
            }

            $cents = FeedValues::cents((string) $transaction->value, 'commitment');
            $date = FeedValues::date((string) $transaction->{'transaction-date'}['iso-date'], 'commitment date');
            $commitments["{$cents}|{$date}"] = $cents;
        }

        return $commitments === [] ? null : FeedValues::amount(array_sum($commitments));
    }

    /** @return list<FeedDisbursement> oldest first */
    private function disbursements(SimpleXMLElement $activity): array
    {
        $defaultCurrency = trim((string) $activity['default-currency']);
        $payments = [];

        foreach ($activity->transaction as $transaction) {
            if (trim((string) $transaction->{'transaction-type'}['code']) !== self::DISBURSEMENT) {
                continue;
            }

            $currency = trim((string) $transaction->value['currency']) ?: $defaultCurrency;

            if ($currency !== 'USD') {
                throw new InvalidActivity(sprintf('its disbursement is in "%s", not US dollars', $currency));
            }

            $cents = FeedValues::signedCents((string) $transaction->value, 'disbursement');
            $date = FeedValues::date((string) $transaction->{'transaction-date'}['iso-date'], 'disbursement date')
                ?? throw new InvalidActivity('a disbursement has no date');

            if ($cents !== 0) {
                $payments["{$date}|{$cents}"] = [$date, $cents];
            }
        }

        // By date, then amount: the order GefDisbursement::forProject reads them in.
        usort($payments, static fn (array $a, array $b): int => $a <=> $b);

        return array_map(static fn (array $payment): FeedDisbursement => new FeedDisbursement($payment[0], FeedValues::amount($payment[1])), $payments);
    }

    /**
     * Each period of each indicator is one result; an indicator with no
     * period is kept, with no values. A period's first target and actual
     * count, as GEF gives one of each. A repeat counts once. GEF's order is
     * kept.
     *
     * @return list<FeedResult>
     */
    private function results(SimpleXMLElement $activity): array
    {
        $results = [];

        foreach ($activity->result as $result) {
            $resultTitle = FeedValues::text((string) $result->title->narrative);

            foreach ($result->indicator as $indicator) {
                $indicatorTitle = FeedValues::text((string) $indicator->title->narrative);
                $name = $resultTitle ?? $indicatorTitle;

                if ($name === null) {
                    continue;
                }

                // Without a result title, the indicator's title is the name, not a unit.
                $unit = $resultTitle === null ? null : $indicatorTitle;
                $rows = [];

                foreach ($indicator->period as $period) {
                    $start = FeedValues::date((string) $period->{'period-start'}['iso-date'], 'result period start');
                    $end = FeedValues::date((string) $period->{'period-end'}['iso-date'], 'result period end');

                    if ($start !== null && $end !== null && $end < $start) {
                        throw new InvalidActivity("a result's period ends on {$end}, before it starts on {$start}");
                    }

                    $rows[] = new FeedResult(
                        $name,
                        $unit,
                        $start,
                        $end,
                        FeedValues::quantity((string) $period->target['value'], 'result target'),
                        FeedValues::quantity((string) $period->actual['value'], 'result actual'),
                    );
                }

                foreach ($rows === [] ? [new FeedResult($name, $unit, null, null, null, null)] : $rows as $row) {
                    $results[serialize($row->values())] ??= $row;
                }
            }
        }

        return array_values($results);
    }

    /** @return list<string> */
    private function sectors(SimpleXMLElement $activity): array
    {
        $sectors = [];

        foreach ($activity->sector as $sector) {
            $vocabulary = trim((string) $sector['vocabulary']);
            $name = FeedValues::sectorName((string) $sector->narrative);

            if (in_array($vocabulary, ['', '1'], true) && $name !== null) {
                $sectors[] = $name;
            }
        }

        return array_values(array_unique($sectors));
    }

    /** @return list<AgencyReference> */
    private function agencies(SimpleXMLElement $activity): array
    {
        $agencies = [];

        foreach ($this->participants($activity, self::IMPLEMENTING_AGENCY) as $organisation) {
            $reference = new AgencyReference(
                ref: FeedValues::text((string) $organisation['ref']),
                name: FeedValues::text((string) $organisation->narrative),
            );

            if ($reference->ref !== null || $reference->name !== null) {
                $agencies[$reference->ref.'|'.$reference->name] = $reference;
            }
        }

        return array_values($agencies);
    }

    /** @return list<string> */
    private function executingPartners(SimpleXMLElement $activity): array
    {
        $names = [];

        foreach ($this->participants($activity, self::EXECUTING_PARTNER) as $organisation) {
            $name = FeedValues::text((string) $organisation->narrative);

            if ($name !== null) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /** @return list<SimpleXMLElement> */
    private function participants(SimpleXMLElement $activity, string $role): array
    {
        $participants = [];

        foreach ($activity->{'participating-org'} as $organisation) {
            if (trim((string) $organisation['role']) === $role) {
                $participants[] = $organisation;
            }
        }

        return $participants;
    }

    /** @return list<FeedLocation> */
    private function locations(SimpleXMLElement $activity): array
    {
        $locations = [];

        foreach ($activity->location as $location) {
            $name = FeedValues::text((string) $location->name->narrative);

            if ($name === null) {
                continue;
            }

            $point = FeedValues::point((string) $location->point->pos);
            $locations[] = new FeedLocation($name, $point[0] ?? null, $point[1] ?? null);
        }

        return $locations;
    }
}
