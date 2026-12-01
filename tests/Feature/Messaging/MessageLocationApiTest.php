<?php

namespace Tests\Feature\Messaging;

use App\Events\MessageDeleted;
use App\Events\MessageSent;
use App\Models\Block;
use App\Models\Message;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Mensaje de ubicación en el chat (T-32, RF-20): solo entre matches y el emisor puede eliminarlo.
 */
class MessageLocationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_match_member_shares_a_location_and_it_is_broadcast_to_the_chat(): void
    {
        [$match, $sender] = $this->createConversation();
        Event::fake([MessageSent::class]);
        Sanctum::actingAs($sender);

        $this->postJson("/api/matches/{$match->id}/messages", [
            'latitude' => 25.5428123456,
            'longitude' => -103.4067891234,
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'location')
            ->assertJsonPath('data.body', null)
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.location.latitude', 25.542812)
            ->assertJsonPath('data.location.longitude', -103.406789);

        $message = Message::query()->sole();
        $this->assertSame(Message::TYPE_LOCATION, $message->type);
        $this->assertSame($sender->id, $message->sender_id);

        Event::assertDispatched(MessageSent::class, fn (MessageSent $event): bool => $event->message->is($message)
            && $event->broadcastWith()['message']['location'] === ['latitude' => 25.542812, 'longitude' => -103.406789]);
    }

    public function test_text_messages_do_not_carry_a_location(): void
    {
        [$match, $sender] = $this->createConversation();
        Sanctum::actingAs($sender);

        $this->postJson("/api/matches/{$match->id}/messages", ['body' => 'Hola'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'text')
            ->assertJsonPath('data.location', null);
    }

    public function test_a_location_needs_both_coordinates_within_range_and_goes_alone(): void
    {
        [$match, $sender] = $this->createConversation();
        Sanctum::actingAs($sender);
        $url = "/api/matches/{$match->id}/messages";

        $this->postJson($url, ['latitude' => 25.54])->assertInvalid(['longitude']);
        $this->postJson($url, ['longitude' => -103.4])->assertInvalid(['latitude']);
        $this->postJson($url, ['latitude' => 91, 'longitude' => -103.4])->assertInvalid(['latitude']);
        $this->postJson($url, ['latitude' => 25.54, 'longitude' => -181])->assertInvalid(['longitude']);
        $this->postJson($url, ['latitude' => 'aquí', 'longitude' => -103.4])->assertInvalid(['latitude']);
        $this->postJson($url, ['latitude' => 25.54, 'longitude' => -103.4, 'body' => 'Estoy aquí'])
            ->assertInvalid(['latitude' => 'La ubicación se envía sola, sin imagen ni texto.']);
        $this->post($url, [
            'latitude' => 25.54,
            'longitude' => -103.4,
            'image' => UploadedFile::fake()->image('foto.jpg'),
        ], ['Accept' => 'application/json'])->assertInvalid(['latitude']);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_only_members_of_a_visible_match_can_share_a_location(): void
    {
        [$match, $member, $otherMember] = $this->createConversation();
        $body = ['latitude' => 25.54, 'longitude' => -103.4];

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/matches/{$match->id}/messages", $body)->assertNotFound();

        Block::query()->create(['blocker_id' => $otherMember->id, 'blocked_id' => $member->id]);
        Sanctum::actingAs($member);
        $this->postJson("/api/matches/{$match->id}/messages", $body)->assertNotFound();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_the_sender_deletes_a_shared_location_for_both_members(): void
    {
        [$match, $sender] = $this->createConversation();
        $location = $this->locationFrom($match, $sender);
        Event::fake([MessageDeleted::class]);
        Sanctum::actingAs($sender);

        $this->deleteJson("/api/matches/{$match->id}/messages/{$location->id}")->assertNoContent();

        $this->assertModelMissing($location);
        Event::assertDispatched(MessageDeleted::class, function (MessageDeleted $event) use ($match, $location): bool {
            return $event->broadcastOn()[0]->name === "private-chat.{$match->id}"
                && $event->broadcastAs() === 'message.deleted'
                && $event->broadcastWith() === ['message' => ['id' => $location->id, 'match_id' => $match->id]];
        });
    }

    public function test_the_recipient_cannot_delete_a_location_they_received(): void
    {
        [$match, $sender, $recipient] = $this->createConversation();
        $location = $this->locationFrom($match, $sender);
        Sanctum::actingAs($recipient);

        $this->deleteJson("/api/matches/{$match->id}/messages/{$location->id}")->assertForbidden();

        $this->assertModelExists($location);
    }

    public function test_only_locations_can_be_deleted(): void
    {
        [$match, $sender] = $this->createConversation();
        $text = Message::factory()->create(['match_id' => $match->id, 'sender_id' => $sender->id, 'body' => 'Hola']);
        Sanctum::actingAs($sender);

        $this->deleteJson("/api/matches/{$match->id}/messages/{$text->id}")->assertStatus(422);

        $this->assertModelExists($text);
    }

    public function test_a_location_from_another_match_or_an_outsider_is_not_found(): void
    {
        [$match, $sender] = $this->createConversation();
        $otherMatch = UserMatch::factory()->between($sender, User::factory()->create())->create();
        $location = $this->locationFrom($otherMatch, $sender);

        Sanctum::actingAs($sender);
        $this->deleteJson("/api/matches/{$match->id}/messages/{$location->id}")->assertNotFound();

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson("/api/matches/{$otherMatch->id}/messages/{$location->id}")->assertNotFound();

        $this->assertModelExists($location);
    }

    private function locationFrom(UserMatch $match, User $sender): Message
    {
        return Message::factory()->create([
            'match_id' => $match->id,
            'sender_id' => $sender->id,
            'type' => Message::TYPE_LOCATION,
            'body' => null,
            'latitude' => 25.5428,
            'longitude' => -103.4068,
        ]);
    }

    /**
     * @return array{0: UserMatch, 1: User, 2: User}
     */
    private function createConversation(): array
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $match = UserMatch::factory()->between($firstUser, $secondUser)->create();

        return [$match, $firstUser, $secondUser];
    }
}
