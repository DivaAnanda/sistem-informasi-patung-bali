<?php

namespace App\Services\Photos;

use App\Models\Statue;
use App\Support\StatuePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class StatuePhotoUploader
{
    public function __construct(
        private readonly PhotoProcessor $processor,
        private readonly PreparedPhoto $prepared,
        private readonly S3PhotoStorage $storage,
    ) {}

    /**
     * Stores the photo and its thumbnail, and returns the key to append to the statue's photos list.
     * When the browser sent its own thumbnail both files are already resized; otherwise GD does the work.
     */
    public function upload(Statue $statue, UploadedFile $file, ?UploadedFile $thumbnail = null): string
    {
        $images = $thumbnail
            ? $this->prepared->accept($file->getRealPath(), $thumbnail->getRealPath())
            : $this->processor->process($file->getRealPath());
        $key = StatuePhotos::UPLOAD_PREFIX.$statue->source_no.'/'.Str::lower(Str::random(20)).'.jpg';

        $this->storage->put($key, $images['full'], 'image/jpeg');

        try {
            $this->storage->put(StatuePhotos::thumbnailKey($key), $images['thumb'], 'image/jpeg');
        } catch (PhotoStorageException $e) {
            rescue(fn () => $this->storage->delete($key), report: true);

            throw $e;
        }

        return $key;
    }
}
