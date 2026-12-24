<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Models\User;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Modules\ProjectPortfolio\Publishing\PublishingRefused;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Publish and Unpublish (step 6c), for OFP approvers and the super admin
 * (ProjectPolicy::publish). Each asks for a reason; ProjectPublishing checks
 * everything again and does the work. A refusal is shown and changes nothing.
 */
final class ProjectActions
{
    public static function publish(): Action
    {
        return Action::make('publish')
            ->label('Publish')
            ->icon('heroicon-o-globe-alt')
            ->color('success')
            ->visible(fn (Project $record): bool => $record->visibility === ProjectVisibility::Draft)
            ->authorize('publish')
            // Clicking would only be refused: say why instead.
            ->disabled(fn (Project $record): bool => ProjectText::waiting($record) > 0)
            ->tooltip(fn (Project $record): ?string => ProjectText::waiting($record) > 0
                ? 'Items wait in the review queue. Decide them first.'
                : null)
            ->modalHeading(fn (Project $record): string => "Publish GEF {$record->gef_project_id}?")
            ->modalDescription(fn (Project $record): string => ProjectText::beforePublishing($record))
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Publish')
            ->action(fn (Project $record, array $data, Action $action) => self::attempt($action, $record, "Published. The public site shows GEF {$record->gef_project_id} now.",
                fn () => app(ProjectPublishing::class)->publish(self::actor(), $record, self::reasonFrom($data)),
            ));
    }

    public static function unpublish(): Action
    {
        return Action::make('unpublish')
            ->label('Unpublish')
            ->icon('heroicon-o-eye-slash')
            ->color('gray')
            ->visible(fn (Project $record): bool => $record->visibility === ProjectVisibility::Published)
            ->authorize('unpublish')
            ->modalHeading(fn (Project $record): string => "Take GEF {$record->gef_project_id} off the public site?")
            ->modalDescription('The public site stops listing it and leaves it out of the totals. Everything else stays, corrections included, and it is a draft until someone publishes it again.')
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Unpublish')
            ->action(fn (Project $record, array $data, Action $action) => self::attempt($action, $record, "Taken off the public site. GEF {$record->gef_project_id} is a draft again.",
                fn () => app(ProjectPublishing::class)->unpublish(self::actor(), $record, self::reasonFrom($data)),
            ));
    }

    private static function reason(): Textarea
    {
        return Textarea::make('reason')
            ->label('Reason')
            ->helperText('Required. It goes to the audit log.')
            ->required()
            ->rows(2)
            ->maxLength(ProjectPublishing::MAX_REASON_LENGTH);
    }

    /**
     * Publishes or unpublishes; on a refusal, says why and keeps the window
     * open. The page's copy of the project is read again either way, so its
     * buttons match the project.
     *
     * @param  Closure(): Project  $change
     */
    private static function attempt(Action $action, Project $record, string $done, Closure $change): void
    {
        try {
            $change();
        } catch (PublishingRefused $refusal) {
            $record->refresh();
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return;
        }

        $record->refresh();
        Notification::make()->success()->title($done)->send();
    }

    /** @param  array<string, mixed>  $data */
    private static function reasonFrom(array $data): string
    {
        return is_string($data['reason'] ?? null) ? $data['reason'] : '';
    }

    private static function actor(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
