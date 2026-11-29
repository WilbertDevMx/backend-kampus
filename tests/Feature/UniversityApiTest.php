<?php

namespace Tests\Feature;

use App\Models\University;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Catálogo de universidades (T-58): la app toma de aquí los ids en lugar de tenerlos fijos.
 */
class UniversityApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_active_universities_with_their_real_ids(): void
    {
        $this->seed(CatalogSeeder::class);
        University::factory()->create(['short_name' => 'OLD', 'is_active' => false]);
        $utt = University::query()->where('short_name', 'UTT')->firstOrFail();
        Sanctum::actingAs(User::factory()->student($utt)->create());

        $this->getJson('/api/universities')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.*.short_name', ['ITL', 'UAdeC', 'UTT'])
            ->assertJsonPath('data.2', ['id' => $utt->id, 'name' => 'Universidad Tecnológica de Torreón', 'short_name' => 'UTT']);
    }

    public function test_staff_can_read_the_catalog(): void
    {
        $this->seed(CatalogSeeder::class);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/universities')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $university = University::factory()->create();
        Sanctum::actingAs(User::factory()->student($university)->create());

        // Antes respondía la clave sin traducir: "validation.exists".
        $this->getJson('/api/zones?university_id=999999')
            ->assertInvalid(['university_id' => 'El campo universidad no es válido.']);
    }

    public function test_it_requires_a_token(): void
    {
        $this->getJson('/api/universities')->assertUnauthorized();
    }
}
