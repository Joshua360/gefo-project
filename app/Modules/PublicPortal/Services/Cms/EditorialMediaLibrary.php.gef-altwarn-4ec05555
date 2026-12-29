<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EditorialMediaLibrary
{
    public const DISK = 'gef_f06_media';

    public function upload(User $actor, array $data): CmsMediaAsset
    {
        Gate::forUser($actor)->authorize('create', CmsMediaAsset::class);
        $validated = Validator::make($data, [
            'title'=>['nullable','string','max:200'],
            'alt_text'=>['nullable','string','max:300'],
            'credit'=>['nullable','string','max:300'],
            'image'=>['required'],
        ])->validate();
        $file = $validated['image'];
        // Filament returns a temporary UploadedFile, never an existing storage path.
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() < 1 || $file->getSize() > EditorialImageFormat::MAX_UPLOAD) {
            throw ValidationException::withMessages(['image'=>'Select a valid image upload no larger than 8 MiB.']);
        }
        // Editors may upload immediately and complete metadata later.
        // Provisional values preserve the append-only media schema. Page
        // publication treats them as warnings; other content policies may differ.
        $title = trim((string) ($validated['title'] ?? ''));
        $title = $title !== '' ? $title : BulkEditorialMediaUploader::provisionalTitle($file->getClientOriginalName());
        $altText = trim((string) ($validated['alt_text'] ?? ''));
        $altText = $altText !== '' ? $altText : EditorialMediaMetadata::REVIEW_MARKER.' '.$title;
        try {
            $bytes = $file->get();
            $info = EditorialImageFormat::inspect($bytes);
            $stream = EditorialImageFormat::encode($bytes, $info);
        } catch (\DomainException $error) {
            throw ValidationException::withMessages(['image'=>$error->getMessage()]);
        }
        $disk = Storage::disk(self::DISK);
        $path = bin2hex(random_bytes(16)).'.'.$info['extension'];
        $attempted = false;
        try {
            $size = fstat($stream)['size'];
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            $digest = hash_final($hash);
            rewind($stream);
            // The random key is server-generated and never comes from form data.
            $attempted = true;
            if (!$disk->put($path, $stream, ['visibility'=>'private'])) throw new \RuntimeException('Could not store the processed image.');
            $asset = new CmsMediaAsset();
            $asset->forceFill([
                'title'=>$title, 'alt_text'=>$altText,
                'credit'=>isset($validated['credit']) ? (trim($validated['credit']) ?: null) : null,
                'storage_path'=>$path, 'mime_type'=>$info['mime'], 'size_bytes'=>$size,
                'width'=>$info['width'], 'height'=>$info['height'], 'sha256'=>$digest,
                'uploaded_by'=>$actor->getKey(), 'created_at'=>now(),
            ])->saveOrFail();
            return $asset;
        } catch (\Throwable $error) {
            if ($attempted) {
                try { $disk->delete($path); } catch (\Throwable $cleanup) { report($cleanup); }
            }
            throw $error;
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }
}
