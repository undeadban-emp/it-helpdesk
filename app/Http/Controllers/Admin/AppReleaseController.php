<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin-only: upload and manage Android APK releases. */
class AppReleaseController extends Controller
{
    public function index(): Response
    {
        $latestId = AppRelease::latestRelease()?->id;

        $releases = AppRelease::query()
            ->with('uploader:id,name')
            ->newestFirst()
            ->paginate(20)
            ->through(fn (AppRelease $r) => [
                'id' => $r->id,
                'version_name' => $r->version_name,
                'version_code' => $r->version_code,
                'original_name' => $r->original_name,
                'size' => $r->size,
                'sha256' => $r->sha256,
                'release_notes' => $r->release_notes,
                'is_mandatory' => $r->is_mandatory,
                'is_latest' => $r->id === $latestId,
                'uploaded_by' => $r->uploader?->name,
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/AppReleases', [
            'releases' => $releases,
            'next_version_code' => ((int) AppRelease::max('version_code')) + 1,
            'api_url' => route('api.app.version'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'apk' => ['required', 'file', 'extensions:apk', 'max:204800'], // 200 MB
            'version_name' => ['required', 'string', 'max:50'],
            'version_code' => [
                'required', 'integer', 'min:1', 'max:2100000000', 'unique:app_releases,version_code',
                function (string $attribute, mixed $value, Closure $fail) {
                    $max = AppRelease::max('version_code');
                    if ($max !== null && (int) $value <= (int) $max) {
                        $fail("The version code must be higher than the current latest ({$max}).");
                    }
                },
            ],
            'release_notes' => ['nullable', 'string', 'max:5000'],
            'is_mandatory' => ['boolean'],
        ], [
            'apk.extensions' => 'The file must be an .apk.',
            'apk.max' => 'The APK may not be larger than 200 MB.',
            'version_code.unique' => 'That version code was already uploaded.',
        ]);

        $file = $request->file('apk');
        $path = $file->storeAs('app-releases', 'app-v'.$data['version_code'].'-'.Str::random(8).'.apk', 'local');

        AppRelease::create([
            'version_name' => $data['version_name'],
            'version_code' => $data['version_code'],
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', Storage::disk('local')->path($path)),
            'release_notes' => $data['release_notes'] ?? null,
            'is_mandatory' => $data['is_mandatory'] ?? false,
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', "Version {$data['version_name']} ({$data['version_code']}) uploaded.");
    }

    public function destroy(AppRelease $appRelease): RedirectResponse
    {
        Storage::disk('local')->delete($appRelease->path);
        $appRelease->delete();

        return back()->with('success', "Version {$appRelease->version_name} ({$appRelease->version_code}) deleted.");
    }

    public function download(AppRelease $appRelease): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($appRelease->path), 404);

        return Storage::disk('local')->download($appRelease->path, $appRelease->downloadName(), [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }
}
