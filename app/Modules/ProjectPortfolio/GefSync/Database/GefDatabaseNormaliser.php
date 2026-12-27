<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedValues;

/**
 * Turns a row of GEF's project database export into a GefDatabaseProject
 * when the configured country is among its countries (D21). A value the
 * portal doesn't know, such as a new status or type, refuses the row rather
 * than being guessed: the run skips it with a warning, as for IATI.
 *
 * - Countries: "Regional", "Global" and region names such as "Africa" mark
 *   the project's reach and aren't countries. A project is national when
 *   the configured country is its only country, as gef.org's own national
 *   filter counts "Regional, Kenya".
 * - Amounts are whole dollars with thousands separators: "73,762,500".
 * - Approval year 1970 means GEF has none, as does an empty one.
 * - "GEF - 8" is the cycle GEF-8, and "Pilot Phase" the pilot phase.
 */
final readonly class GefDatabaseNormaliser
{
    /**
     * Raise this when the portal reads or uses the export differently. An
     * export an older version read is read again in full at the next run,
     * with GEF's IATI files, even if gef.org's file hasn't changed, so every
     * project gets the new data.
     * 2: the sync applies the export to the projects (step 3d).
     */
    public const int READER_VERSION = 2;

    private const array REGIONS = ['Global', 'Regional', 'Africa', 'Asia/Pacific', 'Europe and Central Asia', 'Latin America and Caribbean'];

    private const array FOCAL_AREAS = [
        'Biodiversity' => FocalArea::Biodiversity,
        'Climate Change' => FocalArea::ClimateChange,
        'International Waters' => FocalArea::InternationalWaters,
        'Land Degradation' => FocalArea::LandDegradation,
        'Chemicals and Waste' => FocalArea::ChemicalsAndWaste,
    ];

    /** GEF's statuses; null for those before GEF approves the concept (G2). */
    private const array STATUSES = [
        'Concept Proposed' => null,
        'Received by GEF Secretariat' => null,
        'Concept Approved' => ProjectStage::ConceptApproved,
        'Project Approved' => ProjectStage::ProjectApproved,
        'Completed' => ProjectStage::Completed,
        'Cancelled' => ProjectStage::Cancelled,
    ];

    public function __construct(private GefSyncSettings $settings) {}

    /**
     * @return GefDatabaseProject|null null when the project isn't in the configured country
     *
     * @throws InvalidActivity
     */
    public function normalise(DatabaseExportRow $row): ?GefDatabaseProject
    {
        $names = $this->list($row->value('Countries'));
        $country = $this->settings->databaseExport->countryName;

        if (! in_array($country, $names, true)) {
            return null;
        }

        $id = trim($row->value('ID'));

        if (preg_match('/^[1-9]\d{0,15}$/', $id) !== 1) {
            throw new InvalidActivity(sprintf('Row %d was skipped: its ID "%s" is not a GEF project ID.', $row->number, mb_substr($id, 0, 40)));
        }

        try {
            return $this->build($row, $id, $names, $country);
        } catch (InvalidActivity $invalid) {
            throw new InvalidActivity("GEF project {$id} (row {$row->number}) was skipped: {$invalid->getMessage()}.", $id);
        }
    }

    /** @param  list<string>  $names */
    private function build(DatabaseExportRow $row, string $id, array $names, string $country): GefDatabaseProject
    {
        $countries = array_values(array_diff($names, self::REGIONS));
        $status = FeedValues::text($row->value('Status')) ?? '';

        if (! array_key_exists($status, self::STATUSES)) {
            throw new InvalidActivity(sprintf('its status "%s" is not one the portal knows', $status));
        }

        return new GefDatabaseProject(
            gefProjectId: $id,
            title: FeedValues::text($row->value('Title')) ?? throw new InvalidActivity('it has no title'),
            countries: $countries,
            scope: match (true) {
                in_array('Global', $names, true) => ProjectScope::Global,
                $countries === [$country] => ProjectScope::National,
                default => ProjectScope::Regional,
            },
            focalAreas: $this->focalAreas($row->value('Focal Areas')),
            type: GefProjectType::fromExport(FeedValues::text($row->value('Type')) ?? '')
                ?? throw new InvalidActivity(sprintf('its type "%s" is not one the portal knows', FeedValues::text($row->value('Type')) ?? '')),
            agencies: $this->list($row->value('Agencies')),
            grantUsd: $this->amount($row->value('GEF Grant'), 'GEF grant'),
            coFinancingUsd: $this->amount($row->value('Cofinancing'), 'co-financing'),
            stage: self::STATUSES[$status],
            gefStatus: $status,
            approvalYear: $this->year($row->value('Approval FY')),
            fundingSource: $this->fundingSource($row->value('Funding Source (indexed field)')),
            cycleCode: $this->cycleCode($row->value('GEF Period')),
            source: $row->values,
        );
    }

    /** @return list<string> the comma-separated names, cleaned, each once */
    private function list(string $value): array
    {
        $names = array_map(static fn (string $name): ?string => FeedValues::text($name), explode(',', $value));

        return array_values(array_unique(array_filter($names, static fn (?string $name): bool => $name !== null)));
    }

    /** @return list<FocalArea> */
    private function focalAreas(string $value): array
    {
        $areas = [];

        foreach ($this->list($value) as $name) {
            $areas[] = self::FOCAL_AREAS[$name] ?? throw new InvalidActivity(sprintf('its focal area "%s" is not one the portal knows', $name));
        }

        return array_values(array_filter(FocalArea::cases(), static fn (FocalArea $area): bool => in_array($area, $areas, true)));
    }

    private function amount(string $value, string $what): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(?:,\d{3})*(?:\.\d{1,2})?$|^\d+(?:\.\d{1,2})?$/', $value) !== 1) {
            throw new InvalidActivity(sprintf('its %s "%s" is not an amount', $what, mb_substr($value, 0, 40)));
        }

        return FeedValues::amount(FeedValues::cents(str_replace(',', '', $value), $what));
    }

    private function year(string $value): ?int
    {
        $value = trim($value);

        if ($value === '' || $value === '1970') {
            return null;
        }

        if (preg_match('/^(?:19[89]\d|20\d\d)$/', $value) !== 1) {
            throw new InvalidActivity(sprintf('its approval year "%s" is not a year', mb_substr($value, 0, 40)));
        }

        return (int) $value;
    }

    private function fundingSource(string $value): ?FundingSource
    {
        $name = FeedValues::text($value);

        if ($name === null) {
            return null;
        }

        return FundingSource::fromExport($name)
            ?? throw new InvalidActivity(sprintf('its funding source "%s" is not one the portal knows', mb_substr($name, 0, 80)));
    }

    private function cycleCode(string $value): ?string
    {
        $period = FeedValues::text($value);

        return match (true) {
            $period === null => null,
            $period === 'Pilot Phase' => 'PILOT',
            preg_match('/^GEF\s*-\s*([1-9]\d?)$/', $period, $match) === 1 => "GEF-{$match[1]}",
            default => throw new InvalidActivity(sprintf('its GEF period "%s" is not one the portal knows', mb_substr($period, 0, 40))),
        };
    }
}
