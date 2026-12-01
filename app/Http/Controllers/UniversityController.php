<?php

namespace App\Http\Controllers;

use App\Http\Resources\UniversityResource;
use App\Models\University;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Universidades', 'Catálogo de universidades participantes (T-58).', weight: 4)]
class UniversityController extends Controller
{
    /**
     * Universidades activas, por nombre corto. La app las usa para sus filtros y formularios en lugar de
     * tener fijos los ids, que cambian entre bases de datos. Es corto, así que no se pagina.
     */
    public function index(): AnonymousResourceCollection
    {
        $universities = University::query()
            ->where('is_active', true)
            ->orderBy('short_name')
            ->get();

        return UniversityResource::collection($universities);
    }
}
