<?php

namespace Tests\Feature\Matching;

use App\Models\Block;
use App\Models\Group;
use App\Models\Interest;
use App\Models\University;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Discovery\CreatesStudents;
use Tests\TestCase;

/**
 * Info de un match (T-22): perfil de la otra persona, intereses y grupos en común.
 */
class MatchProfileApiTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private University $utt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->utt = University::factory()->create(['short_name' => 'UTT']);
    }

    public function test_a_match_shows_the_other_profile_with_shared_interests_and_groups(): void
    {
        [$cine, $futbol, $anime] = Interest::factory()->count(3)->create();
        $ana = $this->studentWithProfile($this->utt, [], [$cine, $futbol]);
        $luis = $this->studentWithProfile($this->utt, ['career' => 'Ingeniería en Software', 'semester' => 5], [$cine, $anime]);
        $match = UserMatch::factory()->between($ana, $luis)->create();

        $shared = Group::factory()->createdBy($ana)->approved()->create(['name' => 'Club de Cine']);
        $shared->members()->attach($luis->id, ['role' => 'member']);
        $pending = Group::factory()->createdBy($ana)->create(['name' => 'En revisión']);
        $pending->members()->attach($luis->id, ['role' => 'member']);
        Group::factory()->createdBy($ana)->approved()->create(['name' => 'Solo de Ana']);

        Sanctum::actingAs($ana);
        $response = $this->getJson("/api/matches/{$match->id}")->assertOk();

        $response->assertJsonPath('data.user.id', $luis->id)
            ->assertJsonPath('data.user.career', 'Ingeniería en Software')
            ->assertJsonPath('data.user.semester', 5)
            ->assertJsonPath('data.user.university.short_name', 'UTT')
            ->assertJsonPath('data.shared_groups.*.name', ['Club de Cine']);

        $interests = collect($response->json('data.user.interests'))->keyBy('id');
        $this->assertTrue($interests[$cine->id]['shared']);
        $this->assertFalse($interests[$anime->id]['shared']);
        $this->assertArrayNotHasKey('email', $response->json('data.user'));
    }

    public function test_only_the_two_people_of_a_visible_match_can_open_it(): void
    {
        $ana = $this->studentWithProfile($this->utt);
        $luis = $this->studentWithProfile($this->utt);
        $sofia = $this->studentWithProfile($this->utt);
        $match = UserMatch::factory()->between($ana, $luis)->create();

        Sanctum::actingAs($sofia);
        $this->getJson("/api/matches/{$match->id}")->assertNotFound();

        Block::query()->create(['blocker_id' => $luis->id, 'blocked_id' => $ana->id]);
        Sanctum::actingAs($ana);
        $this->getJson("/api/matches/{$match->id}")->assertNotFound();
    }
}
