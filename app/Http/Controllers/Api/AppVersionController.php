<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public endpoints the Android app uses to check for and download updates. */
class AppVersionController extends Controller
{
    /** GET /api/app/version?version_code=N */
    public function show(Request $request): JsonResponse
    {
        $request->validate(['version_code' => ['nullable', 'integer', 'min:0']]);
        $current = $request->filled('version_code') ? $request->integer('version_code') : null;

        $latest = AppRelease::latestRelease();
        if (! $latest) {
            return response()->json(['update_available' => false, 'message' => 'No release has been uploaded yet.'], 404);
        }

        $updateAvailable = $current === null || $current < $latest->version_code;

        // If any release newer than the installed one is mandatory, the update is mandatory:
        // skipping over a forced update must still force it.
        $mandatory = $updateAvailable && AppRelease::query()
            ->where('version_code', '>', $current ?? -1)
            ->where('is_mandatory', true)
            ->exists();

        return response()->json([
            'latest_version_name' => $latest->version_name,
            'latest_version_code' => $latest->version_code,
            'current_version_code' => $current,
            'update_available' => $updateAvailable,
            'mandatory' => $mandatory,
            'release_notes' => $latest->release_notes,
            'size' => $latest->size,
            'sha256' => $latest->sha256,
            'released_at' => $latest->created_at?->toIso8601String(),
            'download_url' => route('api.app.download', ['versionCode' => $latest->version_code]),
        ]);
    }

    /** GET /api/app/download/{versionCode} */
    public function download(int $versionCode): StreamedResponse
    {
        $release = AppRelease::where('version_code', $versionCode)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($release->path), 404);

        return Storage::disk('local')->download($release->path, $release->downloadName(), [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }
}
