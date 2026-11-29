<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GroupMemberRole;
use App\Enums\GroupStatus;
use App\Enums\ModerationActionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOfficialGroupRequest;
use App\Http\Resources\AdminGroupResource;
use App\Models\Group;
use App\Models\ModerationAction;
use App\Models\User;
use App\Support\Images\ImageSanitizer;
use Dedoc\Scramble\Attributes\Group as ApiGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Grupos oficiales (T-42, RF-23): los crea el staff, se publican sin revisión y llevan la insignia "Oficial".
 */
#[ApiGroup('Administración', weight: 12)]
class OfficialGroupController extends Controller
{
    /**
     * Crea un grupo oficial. Con `image` (multipart) se guarda también su portada (T-61).
     */
    public function store(StoreOfficialGroupRequest $request, ImageSanitizer $sanitizer): JsonResponse
    {
        $staff = $request->user();
        $groupAdmin = $request->groupAdmin();

        // Portada opcional: se limpia antes de crear nada, igual que en GroupImageController (RNF-11: sin EXIF).
        $image = $request->file('image');
        $cleanImage = null;
        if ($image !== null) {
            try {
                $cleanImage = $sanitizer->sanitize($image);
            } catch (InvalidArgumentException $error) {
                throw ValidationException::withMessages(['image' => $error->getMessage()]);
            }
        }

        try {
            $group = $this->createGroup($request, $staff, $groupAdmin, $cleanImage, $image?->extension());
        } catch (RuntimeException) {
            // Si el bucket no guardó la portada, se deshace todo: no queda un grupo a medias.
            return response()->json(['message' => 'No fue posible guardar la imagen.'], 503);
        }

        return (new AdminGroupResource($group->load(['university', 'creator', 'reviewer'])->loadCount('members')))
            ->response()
            ->setStatusCode(201);
    }

    private function createGroup(
        StoreOfficialGroupRequest $request,
        User $staff,
        ?User $groupAdmin,
        ?string $cleanImage,
        ?string $extension,
    ): Group {
        return DB::transaction(function () use ($request, $staff, $groupAdmin, $cleanImage, $extension): Group {
            $group = new Group([
                ...$request->safe()->only(['name', 'description', 'category']),
                'university_id' => $request->universityId(),
                'created_by' => $staff->getKey(),
            ]);
            $group->forceFill([
                'status' => GroupStatus::Approved,
                'is_official' => true,
                'reviewed_by' => $staff->getKey(),
                'reviewed_at' => now(),
            ])->save();

            // El staff no usa las funciones sociales: un estudiante administra el grupo y publica actividades.
            if ($groupAdmin !== null) {
                $group->members()->attach($groupAdmin->getKey(), ['role' => GroupMemberRole::Admin->value]);
            }

            ModerationAction::recordOnGroup($staff, ModerationActionType::ApproveGroup, $group, 'Grupo oficial creado por el staff.');

            if ($cleanImage !== null) {
                $disk = Storage::disk(config('filesystems.group_images_disk'));
                $path = 'groups/'.$group->getKey().'/'.Str::uuid().'.'.$extension;

                if (! $disk->put($path, $cleanImage, ['visibility' => 'private'])) {
                    throw new RuntimeException('No fue posible guardar la imagen del grupo oficial.');
                }

                $group->update(['image_path' => $path]);
            }

            return $group;
        });
    }
}
