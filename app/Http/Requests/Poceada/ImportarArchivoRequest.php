<?php

namespace App\Http\Requests\Poceada;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ImportarArchivoRequest extends FormRequest
{
    /** 300 MB: un archivo de la Poceada puede llegar a unos 175 MB (1,5 millones de tickets). */
    public const MAX_UPLOAD_KB = 307200;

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
     * El navegador envía el archivo comprimido con gzip; también se acepta sin comprimir. El tamaño máximo
     * rige para lo que llega y, descomprimido, para el archivo original (ImportarArchivoPoceada).
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimetypes:text/plain,application/octet-stream,application/gzip,application/x-gzip', 'max:'.self::maxUploadKb()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limite = 'El archivo no debe superar los '.intdiv(self::maxUploadKb(), 1024).' MB.';

        return [
            'file.required' => 'El archivo es requerido.',
            'file.file' => 'Debes subir un archivo válido.',
            'file.mimetypes' => 'El archivo debe ser de texto (.txt).',
            'file.max' => $limite,
            'file.uploaded' => $limite,
        ];
    }
}
