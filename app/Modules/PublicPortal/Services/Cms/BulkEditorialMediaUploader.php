<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** One separate, privately stored asset per file. Never stores an unprocessed original. */
final class BulkEditorialMediaUploader
{
    public const MAX_FILES = 20;

    /** @var list<string> */
    private array $failures = [];

    /** @return list<string> Safe, concise messages for the administrator. */
    public function failureReasons(): array
    {
        return $this->failures;
    }

    private function addFailure(string $message): void
    {
        if (count($this->failures) < 3) {
            $this->failures[] = $message;
        }
    }

    public function __construct(private readonly EditorialMediaLibrary $library) {}

    /** @return array{total:int,uploaded:int,failed:int} */
    public function upload(User $actor, array $data): array
    {
        $this->failures = [];
        Gate::forUser($actor)->authorize('create', CmsMediaAsset::class);

        $images = $data['images'] ?? null;
        if (! is_array($images) || count($images) < 1 || count($images) > self::MAX_FILES) {
            throw ValidationException::withMessages([
                'images' => 'Choose between 1 and '.self::MAX_FILES.' images.',
            ]);
        }
        $credit = $data['credit'] ?? null;
        if ($credit !== null && (! is_string($credit) || strlen($credit) > 300)) {
            throw ValidationException::withMessages(['credit' => 'Credit must be at most 300 characters.']);
        }
        $credit = is_string($credit) ? (trim($credit) ?: null) : null;

        $uploaded = 0;
        $failed = 0;
        foreach ($images as $image) {
            if (! $image instanceof UploadedFile) {
                ++$failed; // Client-submitted storage paths are never accepted.
                $this->addFailure('Upload data was not received as a temporary image file. Check Livewire upload limits.');
                continue;
            }
            $title = self::provisionalTitle($image->getClientOriginalName());
            try {
                // Metadata explicitly requires review before any later public publication.
                $this->library->upload($actor, [
                    'title' => $title,
                    'alt_text' => '[REVIEW REQUIRED] '.$title,
                    'credit' => $credit,
                    'image' => $image,
                ]);
                ++$uploaded;
            } catch (AuthorizationException $exception) {
                throw $exception;
            } catch (ValidationException $exception) {
                // A bad file must not prevent other valid images from being imported.
                ++$failed;
                $messages = array_merge(...array_values($exception->errors()));
                $this->addFailure($title.': '.($messages[0] ?? 'Image validation failed.'));
            } catch (\Throwable $exception) {
                report($exception);
                ++$failed;
                $this->addFailure($title.': Processing failed. Inspect storage/logs/laravel.log.');
            }
        }
        return ['total' => count($images), 'uploaded' => $uploaded, 'failed' => $failed];
    }

    public static function provisionalTitle(string $originalName): string
    {
        $filename = basename(str_replace('\\', '/', $originalName));
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $stem = str_replace(['_', '-'], ' ', $stem);
        $stem = preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $stem) ?? '';
        $stem = preg_replace('/\s+/u', ' ', trim($stem)) ?? '';
        if ($stem === '') return 'Uploaded image';
        preg_match('/^.{0,180}/us', $stem, $match);
        return $match[0] ?? 'Uploaded image';
    }
}
