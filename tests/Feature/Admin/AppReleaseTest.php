<?php

namespace Tests\Feature\Admin;

use App\Models\AppRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
    }

    private function upload(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.app-releases.store'), array_merge([
            'apk' => UploadedFile::fake()->create('helpdesk.apk', 512, 'application/vnd.android.package-archive'),
            'version_name' => '1.0.0',
            'version_code' => 1,
            'release_notes' => 'First release',
            'is_mandatory' => false,
        ], $overrides));
    }

    public function test_admin_can_view_page(): void
    {
        $this->actingAs($this->admin)->get(route('admin.app-releases.index'))->assertOk();
    }

    public function test_non_admin_cannot_manage_releases(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.app-releases.index'))->assertForbidden();
    }

    public function test_admin_can_upload_apk(): void
    {
        $this->upload()->assertSessionHasNoErrors()->assertRedirect();

        $release = AppRelease::sole();
        $this->assertSame(1, $release->version_code);
        $this->assertSame(64, strlen($release->sha256));
        Storage::disk('local')->assertExists($release->path);
    }

    public function test_rejects_non_apk_files(): void
    {
        $this->upload(['apk' => UploadedFile::fake()->create('notes.pdf', 10)])->assertSessionHasErrors('apk');
        $this->assertDatabaseCount('app_releases', 0);
    }

    public function test_version_code_must_increase(): void
    {
        $this->upload(['version_code' => 5]);
        $this->upload(['version_code' => 5, 'version_name' => '1.0.1'])->assertSessionHasErrors('version_code');
        $this->upload(['version_code' => 3, 'version_name' => '0.9'])->assertSessionHasErrors('version_code');
        $this->upload(['version_code' => 6, 'version_name' => '1.1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('app_releases', 2);
    }

    public function test_api_reports_update_status(): void
    {
        $this->getJson(route('api.app.version'))->assertNotFound()->assertJson(['update_available' => false]);

        $this->upload(['version_code' => 1, 'version_name' => '1.0.0']);
        $this->upload(['version_code' => 2, 'version_name' => '1.1.0']);

        $this->getJson(route('api.app.version', ['version_code' => 1]))
            ->assertOk()
            ->assertJson([
                'latest_version_name' => '1.1.0',
                'latest_version_code' => 2,
                'update_available' => true,
                'mandatory' => false,
            ])
            ->assertJsonPath('download_url', route('api.app.download', ['versionCode' => 2]));

        $this->getJson(route('api.app.version', ['version_code' => 2]))
            ->assertOk()
            ->assertJson(['update_available' => false, 'mandatory' => false]);
    }

    public function test_skipped_mandatory_release_still_forces_update(): void
    {
        $this->upload(['version_code' => 1]);
        $this->upload(['version_code' => 2, 'version_name' => '1.1', 'is_mandatory' => true]);
        $this->upload(['version_code' => 3, 'version_name' => '1.2', 'is_mandatory' => false]);

        $this->getJson(route('api.app.version', ['version_code' => 1]))->assertJson(['update_available' => true, 'mandatory' => true]);
        $this->getJson(route('api.app.version', ['version_code' => 2]))->assertJson(['update_available' => true, 'mandatory' => false]);
    }

    public function test_public_download_streams_apk(): void
    {
        $this->upload(['version_code' => 7]);

        $this->get(route('api.app.download', ['versionCode' => 7]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.android.package-archive');

        $this->get(route('api.app.download', ['versionCode' => 99]))->assertNotFound();
    }

    public function test_delete_removes_file_and_falls_back_to_previous(): void
    {
        $this->upload(['version_code' => 1]);
        $this->upload(['version_code' => 2, 'version_name' => '1.1']);
        $latest = AppRelease::where('version_code', 2)->first();

        $this->actingAs($this->admin)->delete(route('admin.app-releases.destroy', $latest))->assertRedirect();

        Storage::disk('local')->assertMissing($latest->path);
        $this->getJson(route('api.app.version', ['version_code' => 1]))->assertJson(['latest_version_code' => 1, 'update_available' => false]);
    }
}
