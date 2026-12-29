<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Models\Cms\CmsMediaMetadataRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Versioned editorial corrections for immutable uploaded media.
 * The latest metadata is used for FUTURE revisions; existing page and article
 * publications are never rewritten by editing a media-library description.
 */
final class EditorialMediaMetadata
{
    public const REVIEW_MARKER = '[REVIEW REQUIRED]';

    /** @return array{title:string,alt_text:string,credit:?string,expected_revision:int} */
    public function current(CmsMediaAsset $asset): array
    {
        $revision = $asset->latestMetadata;
        return [
            'title' => $revision?->title ?? $asset->title,
            'alt_text' => $revision?->alt_text ?? $asset->alt_text,
            'credit' => $revision ? $revision->credit : $asset->credit,
            'expected_revision' => $revision?->revision_number ?? 0,
        ];
    }

    public static function needsReview(?string $altText): bool
    {
        $alt = trim((string) $altText);
        return $alt === '' || str_starts_with(strtoupper($alt), self::REVIEW_MARKER);
    }

    /** A provisional description is an editorial note, not public-facing alt text. */
    public static function publicAlt(?string $altText): string
    {
        return self::needsReview($altText) ? '' : trim((string) $altText);
    }

    public function isReady(CmsMediaAsset $asset): bool
    {
        return ! self::needsReview($this->current($asset)['alt_text']);
    }

    public function revise(User $actor, CmsMediaAsset $asset, int $expectedRevision, array $data): CmsMediaMetadataRevision
    {
        // Both policy and DB account are checked; the submitted record cannot authorize itself.
        $currentUser = User::query()->find($actor->getKey());
        abort_unless($currentUser !== null, 403);
        Gate::forUser($currentUser)->authorize('update', $asset);

        $input = [
            'title' => is_string($data['title'] ?? null) ? trim($data['title']) : ($data['title'] ?? null),
            'alt_text' => is_string($data['alt_text'] ?? null) ? trim($data['alt_text']) : ($data['alt_text'] ?? null),
            'credit' => is_string($data['credit'] ?? null) ? trim($data['credit']) : ($data['credit'] ?? null),
        ];
        $validated = Validator::make($input, [
            'title' => ['required', 'string', 'max:200'],
            'alt_text' => ['required', 'string', 'max:300'],
            'credit' => ['nullable', 'string', 'max:300'],
        ])->validate();
        if ($validated['title'] === '' || self::needsReview($validated['alt_text'])) {
            throw ValidationException::withMessages([
                $validated['title'] === '' ? 'title' : 'alt_text' => 'Enter a meaningful title and a reviewed, image-specific alternative description. Remove the review marker.',
            ]);
        }
        $validated['credit'] = ($validated['credit'] ?? null) ?: null;

        return DB::transaction(function () use ($currentUser, $asset, $expectedRevision, $validated): CmsMediaMetadataRevision {
            $locked = CmsMediaAsset::query()->lockForUpdate()->findOrFail($asset->getKey());
            $latest = $locked->metadataRevisions()->orderByDesc('revision_number')->first();
            $actual = $latest?->revision_number ?? 0;
            if ($expectedRevision !== $actual) {
                throw ValidationException::withMessages(['expected_revision' => 'This image description changed in another session. Reload the media library before saving.']);
            }
            $current = $latest ? [
                'title' => $latest->title, 'alt_text' => $latest->alt_text, 'credit' => $latest->credit,
            ] : [
                'title' => $locked->title, 'alt_text' => $locked->alt_text, 'credit' => $locked->credit,
            ];
            if ($current === $validated) {
                throw ValidationException::withMessages(['title' => 'No changes detected.']);
            }
            $revision = new CmsMediaMetadataRevision();
            $revision->forceFill($validated + [
                'media_asset_id' => $locked->getKey(),
                'revision_number' => $actual + 1,
                'created_by' => $currentUser->getKey(),
                'created_at' => now(),
            ])->saveOrFail();
            return $revision;
        });
    }
}
