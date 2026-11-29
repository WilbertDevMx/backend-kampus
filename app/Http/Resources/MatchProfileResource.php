<?php

namespace App\Http\Resources;

use App\Models\Group;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Info de un match (T-22): el perfil completo de la otra persona, como la "Info. del contacto" de WhatsApp,
 * con sus fotos actuales, los intereses en común y los grupos en común. Desde aquí se bloquea o reporta.
 *
 * @mixin UserMatch
 */
class MatchProfileResource extends JsonResource
{
    /**
     * @param  Collection<int, Group>  $sharedGroups
     */
    public function __construct(UserMatch $match, private readonly User $viewer, private readonly Collection $sharedGroups)
    {
        parent::__construct($match);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $other = $this->otherUser($this->viewer);
        $profile = $other->profile;
        $mine = $this->viewer->profile?->interests->pluck('id') ?? collect();

        return [
            'id' => $this->id,
            'matched_at' => $this->created_at?->toIso8601String(),
            'user' => [
                'id' => $other->id,
                'name' => $other->name,
                'university' => $other->university === null ? null : [
                    'id' => $other->university->id,
                    'name' => $other->university->name,
                    'short_name' => $other->university->short_name,
                ],
                'career' => $profile?->career,
                'semester' => $profile?->semester,
                'age' => $profile?->birthdate?->age,
                'bio' => $profile?->bio,
                'interests' => ($profile?->interests ?? collect())->map(fn ($interest): array => [
                    'id' => $interest->id,
                    'name' => $interest->name,
                    'category' => $interest->category,
                    'shared' => $mine->contains($interest->id),
                ])->values(),
                'photos' => ($profile?->photos ?? collect())->map(fn ($photo): array => [
                    'id' => $photo->id,
                    'position' => $photo->position,
                    'temporary_url' => $photo->temporaryUrl(),
                ])->values(),
            ],
            'shared_groups' => $this->sharedGroups->map(fn (Group $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'is_official' => $group->is_official,
                'image_url' => $group->imageUrl(),
            ])->values(),
        ];
    }
}
