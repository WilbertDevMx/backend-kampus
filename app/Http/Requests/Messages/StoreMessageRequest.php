<?php

namespace App\Http\Requests\Messages;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Un mensaje es texto (`body`, T-14), una imagen (`image`, T-15) con un texto opcional, o una ubicación
 * (`latitude` y `longitude`, T-32) sin texto.
 */
class StoreMessageRequest extends FormRequest
{
    /** Tamaño máximo de una imagen del chat, en kilobytes (5 MB). */
    public const MAX_IMAGE_KB = 5120;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'body' => ['required_without_all:image,latitude', 'nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_IMAGE_KB],
            // La app manda la ubicación solo después de que el estudiante la confirma (RNF-11).
            'latitude' => ['bail', 'nullable', 'required_with:longitude', 'prohibits:image,body', 'numeric', 'between:-90,90'],
            'longitude' => ['bail', 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required_without_all' => 'El mensaje no puede estar vacío.',
            'body.string' => 'El mensaje debe ser texto.',
            'body.max' => 'El mensaje no puede exceder 5000 caracteres.',
            // Si el archivo pasa del límite de PHP (6 MB en producción), llega con error y falla `uploaded`.
            'image.uploaded' => 'La imagen no se pudo subir. Revisa que pese menos de 5 MB.',
            'image.file' => 'La imagen no se pudo subir. Revisa que pese menos de 5 MB.',
            'image.image' => 'El archivo debe ser una imagen JPG o PNG.',
            'image.mimes' => 'El archivo debe ser una imagen JPG o PNG.',
            'image.max' => 'La imagen no puede pesar más de 5 MB.',
            'latitude.required_with' => 'Falta la latitud de la ubicación.',
            'longitude.required_with' => 'Falta la longitud de la ubicación.',
            'latitude.prohibits' => 'La ubicación se envía sola, sin imagen ni texto.',
            'latitude.numeric' => 'La ubicación no es válida.',
            'longitude.numeric' => 'La ubicación no es válida.',
            'latitude.between' => 'La ubicación no es válida.',
            'longitude.between' => 'La ubicación no es válida.',
        ];
    }
}
