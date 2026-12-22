<?php

namespace App\Actions\Agencias;

use App\Actions\Action;
use App\Exceptions\AgenciasNoDisponibles;
use App\Models\Agencia;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * SincronizarAgencias
 *
 * Trae del servicio de agencias de la Lotería la lista completa de agencias y subagencias y actualiza el
 * catálogo local (tabla agencias). Después completa la localidad de los tickets que no la tenían.
 *
 * El servicio es GeneXus con OAuth: primero se pide un token con usuario y contraseña y después la lista,
 * de una vez y sin páginas. Cada sincronización pide un token nuevo, porque el servicio no informa cuándo vence.
 *
 * Del servicio se guardan solo agencia, subagencia, zona, localidad y estado: los datos de los titulares y
 * colaboradores no se guardan. Los puntos de venta que dejan de figurar en el servicio se conservan, para no
 * perder la localidad de tickets viejos. La localidad que un ticket ya tiene no cambia: es la que tenía su
 * punto de venta cuando se cargó el archivo.
 */
abstract class SincronizarAgencias extends Action
{
    public const RUTA_TOKEN = '/gestionjuegos/oauth/access_token';

    public const RUTA_AGENCIAS = '/gestionjuegos/rest/LoteriaAgenciasGet/';

    /** Segundos de espera de cada pedido. La lista (unos 3 MB) tarda menos de 2 s. */
    public const ESPERA_SEGUNDOS = 30;

    private const AGENCIAS_POR_TANDA = 500;

    /**
     * @return array{agencias: int, omitidas: int, tickets_completados: int}
     *
     * @throws AgenciasNoDisponibles
     */
    public static function execute(): array
    {
        $configuracion = self::configuracion();
        $recibidas = self::consultar($configuracion, self::token($configuracion));

        $validas = [];
        $omitidas = 0;
        $ahora = now();

        foreach ($recibidas as $recibida) {
            $agencia = is_array($recibida) ? self::leer($recibida) : null;

            if ($agencia === null) {
                $omitidas++;

                continue;
            }

            $validas[$agencia['agencia'].'/'.$agencia['subagencia']] = [...$agencia, 'sincronizada_en' => $ahora];
        }

        if ($validas === []) {
            throw new AgenciasNoDisponibles('El servicio de agencias no devolvió ninguna agencia válida.');
        }

        DB::transaction(function () use ($validas): void {
            foreach (array_chunk(array_values($validas), self::AGENCIAS_POR_TANDA) as $tanda) {
                Agencia::query()->upsert($tanda, ['agencia', 'subagencia'], ['zona', 'localidad', 'estado', 'sincronizada_en']);
            }
        });

        return [
            'agencias' => count($validas),
            'omitidas' => $omitidas,
            'tickets_completados' => self::completarTickets(),
        ];
    }

    /**
     * Completa, desde el catálogo, la localidad de los tickets que no la tienen: de todos o, con una carga, solo
     * de los suyos. No cambia la de los que ya la tienen. Devuelve cuántos tickets completó, sin contar los
     * descartados al confirmar, que también se completan.
     */
    public static function completarTickets(?int $importLogId = null): int
    {
        $soloDeLaCarga = $importLogId === null ? '' : ' AND tickets_poceada.import_log_id = ?';
        $completados = DB::update(self::completar('tickets_poceada').$soloDeLaCarga, $importLogId === null ? [] : [$importLogId]);

        if ($importLogId === null) {
            DB::update(self::completar('tickets_poceada_descartados'));
        }

        return $completados;
    }

    /**
     * Fecha de la última sincronización y cantidad de puntos de venta del catálogo.
     *
     * @return array{cantidad: int, actualizadas_en: string|null}
     */
    public static function estado(): array
    {
        $catalogo = Agencia::query()->toBase()->selectRaw('count(*) as cantidad, max(sincronizada_en) as ultima')->first();

        return [
            'cantidad' => (int) ($catalogo->cantidad ?? 0),
            'actualizadas_en' => ($catalogo->ultima ?? null) === null ? null : Carbon::parse($catalogo->ultima)->toISOString(),
        ];
    }

    /**
     * UPDATE ... FROM, que PostgreSQL y SQLite (3.33 o posterior) escriben igual.
     */
    private static function completar(string $tabla): string
    {
        return "UPDATE {$tabla} SET localidad = agencias.localidad FROM agencias"
            ." WHERE {$tabla}.localidad IS NULL"
            ." AND agencias.agencia = {$tabla}.agencia"
            ." AND agencias.subagencia = {$tabla}.subagencia";
    }

    /**
     * @return array{url: string, client_id: string, username: string, password: string}
     *
     * @throws AgenciasNoDisponibles
     */
    private static function configuracion(): array
    {
        $configuracion = [];

        foreach (['url', 'client_id', 'username', 'password'] as $clave) {
            $valor = trim((string) config("services.agencias.{$clave}"));

            if ($valor === '') {
                throw new AgenciasNoDisponibles('Falta configurar el servicio de agencias (REST_CLIENT, WS_CLIENT_ID, WS_USERNAME y WS_PASSWORD).');
            }

            $configuracion[$clave] = $valor;
        }

        $configuracion['url'] = rtrim($configuracion['url'], '/');

        return $configuracion;
    }

    /**
     * @param  array{url: string, client_id: string, username: string, password: string}  $configuracion
     *
     * @throws AgenciasNoDisponibles
     */
    private static function token(array $configuracion): string
    {
        $respuesta = self::pedir(fn (): Response => Http::asForm()
            ->acceptJson()
            ->timeout(self::ESPERA_SEGUNDOS)
            ->post($configuracion['url'].self::RUTA_TOKEN, [
                'client_id' => $configuracion['client_id'],
                'grant_type' => 'password',
                'scope' => 'FullControl',
                'username' => $configuracion['username'],
                'password' => $configuracion['password'],
            ]));

        $token = $respuesta->json('access_token');

        if (! $respuesta->successful() || ! is_string($token) || $token === '') {
            throw new AgenciasNoDisponibles('El servicio de agencias rechazó el ingreso'.self::motivo($respuesta).'.');
        }

        return $token;
    }

    /**
     * @param  array{url: string, client_id: string, username: string, password: string}  $configuracion
     * @return list<mixed>
     *
     * @throws AgenciasNoDisponibles
     */
    private static function consultar(array $configuracion, string $token): array
    {
        $respuesta = self::pedir(fn (): Response => Http::withHeaders(['Authorization' => 'OAuth '.$token])
            ->acceptJson()
            ->timeout(self::ESPERA_SEGUNDOS)
            ->get($configuracion['url'].self::RUTA_AGENCIAS));

        if (! $respuesta->successful()) {
            throw new AgenciasNoDisponibles('El servicio de agencias no entregó la lista'.self::motivo($respuesta).'.');
        }

        $lista = $respuesta->json();

        if (! is_array($lista) || ! array_is_list($lista)) {
            throw new AgenciasNoDisponibles('El servicio de agencias devolvió algo que no es una lista de agencias.');
        }

        return $lista;
    }

    /**
     * @param  callable(): Response  $pedido
     *
     * @throws AgenciasNoDisponibles
     */
    private static function pedir(callable $pedido): Response
    {
        try {
            return $pedido();
        } catch (ConnectionException) {
            throw new AgenciasNoDisponibles('No se pudo conectar con el servicio de agencias.');
        }
    }

    /**
     * Código HTTP y, si el servicio lo explica, su mensaje (GeneXus: {"error": {"message": ...}}).
     */
    private static function motivo(Response $respuesta): string
    {
        $mensaje = $respuesta->json('error.message');

        return ' (HTTP '.$respuesta->status().(is_string($mensaje) && $mensaje !== '' ? ': '.$mensaje : '').')';
    }

    /**
     * Los datos de una agencia de la lista, o null si le falta alguno o no tiene el tipo esperado.
     *
     * @param  array<mixed>  $recibida
     * @return array{agencia: int, subagencia: int, zona: int, localidad: string, estado: string}|null
     */
    private static function leer(array $recibida): ?array
    {
        $agencia = $recibida['Agencia'] ?? null;
        $subagencia = $recibida['Subagencia'] ?? null;
        $zona = $recibida['Zona'] ?? null;
        $localidad = is_string($recibida['Localidad'] ?? null) ? self::normalizar($recibida['Localidad']) : '';
        $estado = is_string($recibida['Estado'] ?? null) ? trim($recibida['Estado']) : '';

        $enRango = fn (mixed $valor, int $maximo): bool => is_int($valor) && $valor >= 0 && $valor <= $maximo;

        if (! $enRango($agencia, 999) || ! $enRango($subagencia, 99) || ! $enRango($zona, 9) || $localidad === '') {
            return null;
        }

        return [
            'agencia' => $agencia,
            'subagencia' => $subagencia,
            'zona' => $zona,
            'localidad' => mb_substr($localidad, 0, 100),
            'estado' => mb_substr($estado, 0, 20),
        ];
    }

    /**
     * En mayúsculas y sin espacios de más, como figura en el servicio.
     */
    private static function normalizar(string $localidad): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $localidad)));
    }
}
