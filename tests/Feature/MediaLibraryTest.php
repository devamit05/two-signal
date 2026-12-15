<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media.disk' => 'public']);
    }

    public function test_guests_cannot_see_the_library(): void
    {
        $this->get(route('media.index'))->assertRedirect(route('login'));
        $this->getJson(route('media.list'))->assertRedirect(route('login'));
    }

    public function test_upload_stores_the_file_and_lists_it(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('media.store'), [
                'files' => [UploadedFile::fake()->image('Set Hero.png', 800, 400)],
            ])
            ->assertRedirect(route('media.index'));

        $asset = MediaAsset::query()->firstOrFail();
        $this->assertSame('Set Hero', $asset->name);
        $this->assertSame(800, $asset->width);
        $this->assertSame(400, $asset->height);
        Storage::disk('public')->assertExists($asset->path);

        $this->actingAs(User::factory()->create())
            ->get(route('media.index'))
            ->assertOk()
            ->assertSee('Set Hero')
            ->assertSee($asset->url(), false);
    }

    public function test_json_upload_returns_the_new_assets_for_the_picker(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('media.store'), [
                'files' => [UploadedFile::fake()->image('banner.jpg')],
            ])
            ->assertCreated()
            ->assertJsonPath('assets.0.name', 'banner')
            ->assertJsonStructure(['assets' => [['id', 'name', 'url', 'alt']]]);
    }

    public function test_non_images_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('media.store'), [
                'files' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files.0');

        $this->assertSame(0, MediaAsset::query()->count());
    }

    public function test_list_can_be_searched_by_name(): void
    {
        $user = User::factory()->create();
        foreach (['castle', 'spaceship'] as $name) {
            $this->actingAs($user)->postJson(route('media.store'), [
                'files' => [UploadedFile::fake()->image($name.'.png')],
            ]);
        }

        $this->actingAs($user)
            ->getJson(route('media.list', ['q' => 'space']))
            ->assertOk()
            ->assertJsonCount(1, 'assets')
            ->assertJsonPath('assets.0.name', 'spaceship');
    }

    public function test_name_and_alt_can_be_updated(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('media.store'), [
            'files' => [UploadedFile::fake()->image('old.png')],
        ]);
        $asset = MediaAsset::query()->firstOrFail();

        $this->actingAs($user)
            ->put(route('media.update', $asset), ['name' => 'New name', 'alt' => 'A castle'])
            ->assertRedirect();

        $asset->refresh();
        $this->assertSame('New name', $asset->name);
        $this->assertSame('A castle', $asset->alt);
    }

    public function test_deleting_removes_the_file(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('media.store'), [
            'files' => [UploadedFile::fake()->image('gone.png')],
        ]);
        $asset = MediaAsset::query()->firstOrFail();
        $path = $asset->path;

        $this->actingAs($user)
            ->delete(route('media.destroy', $asset))
            ->assertRedirect();

        $this->assertSame(0, MediaAsset::query()->count());
        Storage::disk('public')->assertMissing($path);
    }

    public function test_composers_offer_the_library(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('email.create'))
            ->assertOk()
            ->assertSee('Choose from library');

        $this->actingAs($user)->get(route('push.create'))
            ->assertOk()
            ->assertSee('data-media-target="image_url"', false);
    }
}
