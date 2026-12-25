<?php

namespace App\Modules\ProjectPortfolio\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One of Kenya's 47 counties. The code is its number in the First Schedule
 * of the Constitution. The migration adds all 47; nothing changes them.
 *
 * @property int $code
 * @property string $name
 */
final class County extends Model
{
    public $timestamps = false;

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    /**
     * Every county, by name, for a form's choices.
     *
     * @return array<int, string>
     */
    public static function choices(): array
    {
        return self::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    protected function casts(): array
    {
        return [
            'code' => 'integer',
        ];
    }
}
