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
            'title'=>['required','string','max:200'],
            'alt_text'=>['required','string','max:300'],
            'credit'=>['nullable','string','max:300'],
            'image'=>['required'],
        ])->validate();
        foreach (['title','alt_text'] as $key) {
            if (trim($validated[$key]) === '') throw ValidationException::withMessages([$key=>'Enter a non-empty value.']);
        }
        $file = $validated['image'];
        // Filament returns a temporary UploadedFile, never an existing storage path.
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() < 1 || $file->getSize() > EditorialImageFormat::MAX_UPLOAD) {
            throw ValidationException::withMessages(['image'=>'Select a valid image upload no larger than 8 MiB.']);
        }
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
                'title'=>trim($validated['title']), 'alt_text'=>trim($validated['alt_text']),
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
