<?php

namespace App\Modules\ProjectPortfolio\Models;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\Models\StarUse;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\NamedInAuditLog;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\Policies\ProjectPolicy;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A GEF project in Kenya. Columns starting with gef_ hold what the GEF
 * publishes, from its IATI files and its project database export (D21);
 * the others are local. Staff set focal areas and the cycle too (step 10a,
 * the review queue), so GEF's own values of those are kept apart, in
 * gef_database_focal_areas and gef_database_cycle_id, while gef_focal_areas
 * and cycle_id hold what the portal shows.
 *
 * Visibility and published_at are deliberately not fillable: a project is
 * published only through ProjectPublishing (step 6c, and the approval
 * workflow in F04), never by a form submission.
 * Neither is gef_left_feed_at, which only the GEF sync sets.
 */
#[Fillable([
    'gef_project_id', 'iati_identifier', 'source', 'cycle_id', 'cycle_is_derived',
    'gef_title', 'gef_description', 'gef_stage', 'gef_focal_areas', 'gef_sectors',
    'gef_grant_usd', 'gef_co_financing_usd', 'gef_kenya_share_percent',
    'gef_approval_date', 'gef_start_date', 'gef_end_date', 'gef_source_as_of',
    'gef_executing_partners', 'gef_scope', 'gef_countries', 'gef_project_type',
    'gef_funding_source',
])]
#[UseFactory(ProjectFactory::class)]
#[UsePolicy(ProjectPolicy::class)]
final class Project extends Model implements NamedInAuditLog
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'visibility' => 'draft',
        'cycle_is_derived' => false,
        'gef_focal_areas' => '[]',
        'gef_sectors' => '[]',
        'gef_executing_partners' => '[]',
        'gef_countries' => '[]',
    ];

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /**
     * The cycle GEF's project database gives, beside the one the portal shows.
     *
     * @return BelongsTo<Cycle, $this>
     */
    public function gefDatabaseCycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class, 'gef_database_cycle_id');
    }

    /** @return BelongsToMany<Agency, $this> */
    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return BelongsToMany<Agency, $this> */
    public function implementingAgencies(): BelongsToMany
    {
        // withPivotValue, so attach() and sync() through this relation set the
        // role and leave the executing partners alone.
        return $this->agencies()->withPivotValue('role', AgencyRole::Implementing->value);
    }

    /** @return HasMany<ProjectLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(ProjectLocation::class);
    }

    /**
     * The payments GEF lists for the project, oldest first.
     *
     * @return HasMany<GefDisbursement, $this>
     */
    public function gefDisbursements(): HasMany
    {
        return $this->hasMany(GefDisbursement::class)->inOrder();
    }

    /**
     * The results GEF lists for the project, by indicator.
     *
     * @return HasMany<GefResult, $this>
     */
    public function gefResults(): HasMany
    {
        return $this->hasMany(GefResult::class)->inOrder();
    }

    /**
     * Tracking data (F02): the project's milestones.
     *
     * @return HasMany<Milestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    /**
     * Tracking data (F02): what the agency says it has disbursed, by date.
     *
     * @return HasMany<ReportedDisbursement, $this>
     */
    public function reportedDisbursements(): HasMany
    {
        return $this->hasMany(ReportedDisbursement::class);
    }

    /**
     * Tracking data (F02): the ratings in each year's Project Implementation Report.
     *
     * @return HasMany<PirRating, $this>
     */
    public function pirRatings(): HasMany
    {
        return $this->hasMany(PirRating::class);
    }

    /**
     * Tracking data (F02): what the project measures, in the order staff added them.
     *
     * @return HasMany<Indicator, $this>
     */
    public function indicators(): HasMany
    {
        return $this->hasMany(Indicator::class);
    }

    /**
     * Tracking data (F02): the figures the agency reports for the project's indicators.
     *
     * @return HasMany<IndicatorFigure, $this>
     */
    public function indicatorFigures(): HasMany
    {
        return $this->hasMany(IndicatorFigure::class);
    }

    /**
     * The progress updates approvers approved (step 9c), on the public site
     * or taken off it.
     *
     * @return HasMany<ProgressUpdate, $this>
     */
    public function progressUpdates(): HasMany
    {
        return $this->hasMany(ProgressUpdate::class);
    }

    /**
     * The progress update the public page shows: of those on the public
     * site, the one with the latest period, and of two for the same period
     * the one approved last (ProgressUpdate::scopeLatestFirst). Null when
     * there is none. The public sees it only while the project is published.
     *
     * @return HasOne<ProgressUpdate, $this>
     */
    public function latestPublicProgress(): HasOne
    {
        return $this->hasOne(ProgressUpdate::class)->ofMany(
            ['period_end' => 'max', 'id' => 'max'],
            static function (Builder $query): void {
                $query->whereNull('taken_off_at');
            },
        );
    }

    /**
     * The counties the project works in, as staff chose them.
     *
     * @return BelongsToMany<County, $this>
     */
    public function counties(): BelongsToMany
    {
        return $this->belongsToMany(County::class);
    }

    /** @return HasMany<ProjectOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(ProjectOverride::class);
    }

    /** @return HasMany<SyncChange, $this> */
    public function gefSyncChanges(): HasMany
    {
        return $this->hasMany(SyncChange::class);
    }

    /**
     * The project's items in the review queue: what the sync found and
     * nobody has decided yet.
     *
     * @return HasMany<SyncChange, $this>
     */
    public function openReviewItems(): HasMany
    {
        return $this->hasMany(SyncChange::class)->open();
    }

    /**
     * The project's items in Approvals (step 9), of every kind.
     *
     * @return HasMany<ApprovalItem, $this>
     */
    public function approvalItems(): HasMany
    {
        return $this->hasMany(ApprovalItem::class);
    }

    /**
     * The request to publish the project, while it waits in Approvals or
     * was returned for changes; null otherwise.
     *
     * @return HasOne<ApprovalItem, $this>
     */
    public function publicationApproval(): HasOne
    {
        return $this->hasOne(ApprovalItem::class)
            ->where('kind', ProjectPublicationApproval::KEY)
            ->whereIn('status', ApprovalStatus::ACTIVE);
    }

    /**
     * The correction of the project's GEF fields (DC3) that waits in
     * Approvals or was returned for changes; null otherwise.
     *
     * @return HasOne<ApprovalItem, $this>
     */
    public function correctionApproval(): HasOne
    {
        return $this->hasOne(ApprovalItem::class)
            ->where('kind', ProjectCorrectionApproval::KEY)
            ->whereIn('status', ApprovalStatus::ACTIVE);
    }

    /**
     * The change to the project's focal areas (step 10a) that waits in
     * Approvals or was returned for changes; null otherwise.
     *
     * @return HasOne<ApprovalItem, $this>
     */
    public function focalAreasApproval(): HasOne
    {
        return $this->hasOne(ApprovalItem::class)
            ->where('kind', FocalAreasApproval::KEY)
            ->whereIn('status', ApprovalStatus::ACTIVE);
    }

    /**
     * The progress update (step 9c) that waits in Approvals or was returned
     * for changes; null otherwise.
     *
     * @return HasOne<ApprovalItem, $this>
     */
    public function progressApproval(): HasOne
    {
        return $this->hasOne(ApprovalItem::class)
            ->where('kind', ProgressUpdateApproval::KEY)
            ->whereIn('status', ApprovalStatus::ACTIVE);
    }

    /**
     * The project's risk flags (step 10c), open and cleared.
     *
     * @return HasMany<RiskFlag, $this>
     */
    public function riskFlags(): HasMany
    {
        return $this->hasMany(RiskFlag::class);
    }

    /**
     * The requests for an update sent about the project (step 10d).
     *
     * @return HasMany<UpdateRequest, $this>
     */
    public function updateRequests(): HasMany
    {
        return $this->hasMany(UpdateRequest::class);
    }

    /**
     * How much of Kenya's STAR allocation the project uses (step 10e); none
     * until staff enter it.
     *
     * @return HasOne<StarUse, $this>
     */
    public function starUse(): HasOne
    {
        return $this->hasOne(StarUse::class);
    }

    /**
     * The users assigned to this project. Agency staff reach only the
     * projects they are assigned to.
     *
     * @return BelongsToMany<User, $this>
     */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Only projects the public may see.
     *
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('visibility', ProjectVisibility::Published->value);
    }

    /**
     * Only projects the user may reach. Nobody without projects.view_internal
     * reaches any, even if assigned; roles with projects.access_all reach
     * every project; everyone else reaches the projects they are assigned to,
     * plus every project implemented by an agency they were given (UJ4), now
     * or later. Screens and policies both use this, so the rule lives in one
     * place.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->checkPermissionTo(Permission::ProjectsViewInternal->value)) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($user->checkPermissionTo(Permission::ProjectsAccessAll->value)) {
            return;
        }

        $query->where(function (Builder $reachable) use ($user): void {
            $reachable
                ->whereHas('assignedUsers', function (Builder $assigned) use ($user): void {
                    $assigned->whereKey($user->getKey());
                })
                ->orWhereHas('implementingAgencies', function (Builder $agencies) use ($user): void {
                    $agencies->whereIn('agencies.id', $user->agencies()->select('agencies.id'));
                });
        });
    }

    public function auditName(): string
    {
        return 'GEF '.$this->gef_project_id.' · '.Str::limit((string) $this->gef_title, 60);
    }

    public function isVisibleTo(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    protected function casts(): array
    {
        return [
            'source' => ProjectSource::class,
            'visibility' => ProjectVisibility::class,
            'published_at' => 'immutable_datetime',
            'gef_stage' => ProjectStage::class,
            'cycle_is_derived' => 'boolean',
            'gef_focal_areas' => 'array',
            'gef_sectors' => 'array',
            'gef_executing_partners' => 'array',
            'gef_scope' => ProjectScope::class,
            'gef_countries' => 'array',
            'gef_project_type' => GefProjectType::class,
            'gef_funding_source' => FundingSource::class,
            'gef_database_focal_areas' => 'array',
            'gef_kenya_share_percent' => 'decimal:4',
            'gef_approval_date' => 'immutable_date',
            'gef_left_feed_at' => 'immutable_datetime',
            'gef_grant_usd' => 'decimal:2',
            'gef_co_financing_usd' => 'decimal:2',
            'gef_start_date' => 'immutable_date',
            'gef_end_date' => 'immutable_date',
            'gef_source_as_of' => 'immutable_date',
        ];
    }
}
