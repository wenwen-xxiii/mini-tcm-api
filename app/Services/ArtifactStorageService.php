<?php

namespace App\Services;

use App\Models\TestArtifact;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ArtifactStorageService
{
    /**
     * Generate a short-lived signed URL for an R2/S3 artifact, or a fallback URL for local dev.
     */
    public function signedUrl(TestArtifact $artifact, int $ttlMinutes = 15): string
    {
        $diskName = $artifact->storage_disk;
        if (! config("filesystems.disks.{$diskName}")) {
            $diskName = (string) config('filesystems.uploads_disk', 'local');
        }

        $disk = Storage::disk($diskName);

        try {
            if (method_exists($disk, 'temporaryUrl')) {
                return $disk->temporaryUrl($artifact->storage_key, now()->addMinutes($ttlMinutes));
            }
        } catch (Throwable) {
            // Fall through to URL or local route
        }

        return url("/api/runs/{$artifact->test_run_id}/artifacts/{$artifact->id}/download");
    }
}
