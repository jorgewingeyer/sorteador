<?php

namespace App\Http\Requests\Participantes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ImportRequest extends FormRequest
{
    private const MAX_UPLOAD_KB = 51200;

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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimetypes:text/csv,application/vnd.ms-excel,text/plain,application/csv,application/octet-stream', 'max:'.self::maxUploadKb()],
            'sorteo_id' => ['required', 'integer', 'exists:sorteos,id'],
        ];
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
