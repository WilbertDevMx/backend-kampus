<?php

namespace Tests\Feature\Admin;

use App\Models\Group;
use App\Models\University;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

/**
 * Portada al crear un grupo oficial (T-61): el staff no puede usar `POST /groups/{group}/image`.
 */
class OfficialGroupImageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        University::factory()->create(['short_name' => 'UTT']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_staff_creates_an_official_group_with_a_clean_cover(): void
    {
        Storage::fake('s3');
        Sanctum::actingAs($this->admin);

        $response = $this->post('/api/admin/groups', [
            'name' => 'Club de Robótica',
            'category' => 'academico',
            'image' => UploadedFile::fake()->createWithContent('portada.png', $this->validPng()),
        ], ['Accept' => 'application/json'])->assertCreated();

        $group = Group::query()->findOrFail($response->json('data.id'));
        $this->assertStringStartsWith("groups/{$group->id}/", $group->image_path);
        Storage::disk('s3')->assertExists($group->image_path);
        $this->assertNotEmpty($response->json('data.image_url'));
    }

    public function test_the_cover_is_optional_and_must_be_an_image(): void
    {
        Storage::fake('s3');
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/admin/groups', ['name' => 'Sin portada', 'category' => 'social'])
            ->assertCreated()
            ->assertJsonPath('data.image_url', null);

        $this->post('/api/admin/groups', [
            'name' => 'Portada rota',
            'category' => 'social',
            'image' => UploadedFile::fake()->createWithContent('portada.png', 'no es una imagen'),
        ], ['Accept' => 'application/json'])->assertInvalid(['image']);

        $this->assertDatabaseMissing('groups', ['name' => 'Portada rota']);
    }

    public function test_no_group_is_left_behind_when_the_cover_cannot_be_stored(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::shouldReceive('disk')->andReturn($disk);
        Sanctum::actingAs($this->admin);

        $this->post('/api/admin/groups', [
            'name' => 'Sin bucket',
            'category' => 'social',
            'image' => UploadedFile::fake()->createWithContent('portada.png', $this->validPng()),
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'No fue posible guardar la imagen.');

        $this->assertDatabaseMissing('groups', ['name' => 'Sin bucket']);
    }

    private function validPng(): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
