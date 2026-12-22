<?php

namespace App\Modules\ProjectPortfolio\Models;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Policies\ProjectPolicy;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A GEF project in Kenya. Columns starting with gef_ hold what the GEF
 * publishes; the others are local.
 *
 * Visibility and published_at are deliberately not fillable: a project is
 * published only by the approval workflow (F04), never by a form submission.
 */
#[Fillable([
    'gef_project_id', 'source', 'cycle_id',
    'gef_title', 'gef_description', 'gef_stage', 'gef_focal_areas',
    'gef_grant_usd', 'gef_co_financing_usd',
    'gef_start_date', 'gef_end_date', 'gef_source_as_of',
])]
#[UseFactory(ProjectFactory::class)]
#[UsePolicy(ProjectPolicy::class)]
final class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'visibility' => 'draft',
        'gef_focal_areas' => '[]',
    ];

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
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
        return $this->agencies()->wherePivot('role', AgencyRole::Implementing->value);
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
     * every project; everyone else reaches only the projects they are
     * assigned to. Screens and policies both use this, so the rule lives in
     * one place.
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

        $query->whereHas('assignedUsers', function (Builder $assigned) use ($user): void {
            $assigned->whereKey($user->getKey());
        });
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
            'gef_focal_areas' => 'array',
            'gef_grant_usd' => 'decimal:2',
            'gef_co_financing_usd' => 'decimal:2',
            'gef_start_date' => 'immutable_date',
            'gef_end_date' => 'immutable_date',
            'gef_source_as_of' => 'immutable_date',
        ];
    }
}
