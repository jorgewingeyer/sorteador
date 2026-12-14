<?php

namespace App\Http\Requests\Participantes;

use App\Enums\ModalidadSorteo;
use App\Models\Sorteo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ImportRequest extends FormRequest
{
    private const MAX_UPLOAD_KB = 51200;

    public const SORTEO_POCEADA = 'Este sorteo es de modalidad Estímulo Poceada: carga el archivo .txt desde la página del sorteo.';

    /**
     * Tamaño máximo real: el de la aplicación o el que acepta PHP, el que sea menor.
     */
    public static function maxUploadKb(): int
    {
        return (int) min(self::MAX_UPLOAD_KB, UploadedFile::getMaxFilesize() / 1024);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimetypes:text/csv,application/vnd.ms-excel,text/plain,application/csv,application/octet-stream', 'max:'.self::maxUploadKb()],
            'sorteo_id' => ['bail', 'required', 'integer', 'exists:sorteos,id', $this->rechazarSorteoPoceada(...)],
        ];
    }

    /**
     * Los tickets de la Poceada no se cargan como padrón CSV: tienen su propia carga, en la página del sorteo.
     */
    private function rechazarSorteoPoceada(string $attribute, mixed $value, Closure $fail): void
    {
        if (Sorteo::query()->whereKey($value)->where('modalidad', ModalidadSorteo::Poceada)->exists()) {
            $fail(self::SORTEO_POCEADA);
        }
    }

    public function messages(): array
    {
        return [
            'file.required' => 'El archivo CSV es requerido.',
            'file.file' => 'Debe subir un archivo válido.',
            'file.mimetypes' => 'El archivo debe ser CSV válido.',
            'file.max' => 'El archivo no debe superar los '.intdiv(self::maxUploadKb(), 1024).' MB.',
            'file.uploaded' => 'El archivo no debe superar los '.intdiv(self::maxUploadKb(), 1024).' MB.',
            'sorteo_id.required' => 'Debes seleccionar un sorteo.',
            'sorteo_id.exists' => 'El sorteo seleccionado no existe.',
        ];
    }
}
