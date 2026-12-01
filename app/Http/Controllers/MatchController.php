<?php

namespace App\Http\Controllers;

use App\Http\Resources\MatchProfileResource;
use App\Http\Resources\MatchResource;
use App\Models\Group;
use App\Models\UserMatch;
use Dedoc\Scramble\Attributes\Group as ApiGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[ApiGroup('Matches', 'Lista de matches (T-10).', weight: 8)]
class MatchController extends Controller
{
    /**
     * Lista de matches del alumno, del más reciente al más antiguo (RF-07). Se pagina de 20 en 20.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $matches = UserMatch::query()
            ->visibleTo($request->user())
            ->with(UserMatch::userSummaryRelations())
            ->orderByDesc('matches.id')
            ->paginate(20);

        return MatchResource::collection($matches);
    }

    /**
     * Info de un match (T-22): perfil completo de la otra persona con sus fotos actuales, intereses (marcando
     * los que tienen en común) y grupos aprobados en común. Un match bloqueado o con una cuenta suspendida
     * responde `404`, igual que uno ajeno.
     */
    public function show(Request $request, int $match): MatchProfileResource
    {
        $viewer = $request->user();
        $photosInOrder = fn ($photos) => $photos->orderBy('position');

        $found = UserMatch::query()
            ->visibleTo($viewer)
            ->with([
                'userOne.university', 'userOne.profile.interests', 'userOne.profile.photos' => $photosInOrder,
                'userTwo.university', 'userTwo.profile.interests', 'userTwo.profile.photos' => $photosInOrder,
            ])
            ->findOrFail($match);

        $viewer->loadMissing('profile.interests');
        $other = $found->otherUser($viewer);

        $sharedGroups = Group::query()
            ->approved()
            ->whereHas('members', fn (Builder $members) => $members->whereKey($viewer->getKey()))
            ->whereHas('members', fn (Builder $members) => $members->whereKey($other->getKey()))
            ->orderBy('name')
            ->limit(20)
            ->get();

        return new MatchProfileResource($found, $viewer, $sharedGroups);
    }
}
