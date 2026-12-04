<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_avatar_is_stored_on_the_configured_disk(): void
    {
        Storage::fake('s3');
        config(['filesystems.uploads_disk' => 's3']);

        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ])->assertSessionHasNoErrors();

        $path = $user->fresh()->getRawOriginal('avatar_url');

        $this->assertNotNull($path);
        $this->assertStringStartsWith('avatars/'.$user->id.'/', $path);
        Storage::disk('s3')->assertExists($path);
    }
}
