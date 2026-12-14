<?php

use App\Actions\Participantes\CleanParticipantesAction;
use App\Enums\ImportStatus;
use App\Enums\InstanciaStatus;
use App\Enums\ModalidadSorteo;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\ImportLog;
use App\Models\InstanciaSorteo;
use App\Models\Sorteo;
use App\Models\SorteoAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Actualización de una base con datos de producción: se migra solo lo que había en producción (las migraciones
 * de la rama main antes de la promoción Poceada), se cargan datos como los reales, se corren las migraciones
 * nuevas y se comprueba que los datos sigan iguales y que la aplicación los lea. Solo en PostgreSQL, la base de
 * producción. La prueba arma el esquema ella misma: no usa RefreshDatabase (ver tests/Pest.php).
 */

afterAll(function () {
    RefreshDatabaseState::$migrated = false;
});

/**
 * Migraciones que existen en la rama main (git ls-tree main database/migrations), las que tiene aplicadas la
 * base de producción. Si main avanza, esta lista sigue describiendo una actualización real desde esa versión.
 *
 * @return list<string>
 */
function migracionesDeProduccion(): array
{
    return [
        '0001_01_01_000000_create_users_table.php',
        '0001_01_01_000001_create_cache_table.php',
        '0001_01_01_000002_create_jobs_table.php',
        '2025_08_26_100418_add_two_factor_columns_to_users_table.php',
        '2026_03_09_144409_create_sorteos_tables.php',
        '2026_03_09_144410_create_premios_tables.php',
        '2026_03_09_144411_create_participantes_tables.php',
        '2026_03_09_144412_create_ganadores_tables.php',
        '2026_03_09_144413_create_audit_tables.php',
        '2026_03_10_150615_add_user_id_to_ganadores_table.php',
        '2026_04_16_115522_add_import_log_id_to_inscriptos.php',
        '2026_12_02_121455_add_status_to_import_logs.php',
        '2026_12_02_132325_add_import_log_id_to_instancias_sorteo_table.php',
        '2026_12_02_132325_add_processed_chunks_to_import_logs_table.php',
        '2026_12_02_155718_add_hidden_at_to_sorteos_table.php',
    ];
}

/**
 * Columnas que una migración nueva cambia a propósito en las filas existentes, con el valor que deben quedar.
 *
 * @return array<string, array<string, mixed>> tabla => [columna => valor esperado]
 */
function cambiosEsperadosEnDatosViejos(): array
{
    return [
        'users' => ['remember_token' => null],
    ];
}

/**
 * Huella de cada tabla: SHA-256 de sus filas, con las columnas que tenía en producción, en orden. Las columnas
 * que una migración nueva cambia a propósito se dejan afuera (se verifican aparte).
 *
 * @param  array<string, list<string>>  $columnasPorTabla
 * @return array<string, string>
 */
function huellasDeLasTablas(array $columnasPorTabla): array
{
    $huellas = [];

    foreach ($columnasPorTabla as $tabla => $columnas) {
        $columnas = array_values(array_diff($columnas, array_keys(cambiosEsperadosEnDatosViejos()[$tabla] ?? [])));
        $filas = DB::table($tabla)->select($columnas)->orderBy($columnas[0])->get()->map(fn (object $fila): array => (array) $fila)->all();
        $huellas[$tabla] = count($filas).' filas, '.hash('sha256', json_encode($filas, JSON_THROW_ON_ERROR));
    }

    return $huellas;
}

/**
 * Columnas de cada tabla del esquema actual, salvo la tabla de migraciones.
 *
 * @return array<string, list<string>>
 */
function columnasDeLasTablas(): array
{
    return collect(Schema::getTableListing(schema: 'public', schemaQualified: false))
        ->reject(fn (string $tabla): bool => $tabla === 'migrations')
        ->sort()
        ->mapWithKeys(fn (string $tabla): array => [$tabla => Schema::getColumnListing($tabla)])
        ->all();
}

/**
 * Datos como los de producción antes de la promoción: sorteos de padrón con instancias finalizadas y pendientes,
 * cargas completas y fallidas, inscriptos con un cartón compartido, lista armada, ganadores, una entrega con
 * foto y auditorías con el formato de entonces. Se insertan con el constructor de consultas, como los dejó la
 * versión anterior, sin pasar por los modelos actuales.
 *
 * @return array<string, int> Ids de referencia
 */
function cargarDatosDeProduccion(): array
{
    $ahora = '2026-12-10 21:00:00';
    $antes = '2026-12-05 10:00:00';

    $operador = DB::table('users')->insertGetId(['name' => 'Operador', 'email' => 'operador@example.com', 'email_verified_at' => $antes, 'password' => bcrypt('secreto'), 'remember_token' => 'recordarme123', 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('users')->insert(['name' => 'Supervisor', 'email' => 'supervisor@example.com', 'email_verified_at' => $antes, 'password' => bcrypt('secreto'), 'two_factor_secret' => 'cifrado', 'two_factor_recovery_codes' => 'cifrados', 'two_factor_confirmed_at' => $antes, 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('sessions')->insert(['id' => 'sesion-1', 'user_id' => $operador, 'ip_address' => '10.0.0.1', 'user_agent' => 'Navegador', 'payload' => 'cGF5bG9hZA==', 'last_activity' => 1765400000]);
    DB::table('cache')->insert(['key' => 'laravel-cache-algo', 'value' => 's:4:"dato";', 'expiration' => 1765400000]);
    DB::table('failed_jobs')->insert(['uuid' => 'b7c1f0a2-0000-4000-8000-000000000001', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'Error', 'failed_at' => $antes]);

    $navidad = DB::table('sorteos')->insertGetId(['nombre' => 'Sorteo de Navidad', 'descripcion' => 'Padrón de cartones', 'instancias_por_sorteo' => 2, 'is_active' => true, 'created_at' => $antes, 'updated_at' => $antes]);
    $viejo = DB::table('sorteos')->insertGetId(['nombre' => 'Sorteo anterior', 'descripcion' => null, 'instancias_por_sorteo' => 1, 'is_active' => false, 'hidden_at' => $antes, 'created_at' => $antes, 'updated_at' => $antes]);

    $padronViejo = DB::table('import_logs')->insertGetId(['sorteo_id' => $navidad, 'status' => 'completada', 'file_name' => 'padron-1.csv', 'file_size' => 2048, 'total_rows' => 4, 'imported_rows' => 4, 'skipped_rows' => 0, 'processed_chunks' => '[1]', 'error_log' => '[]', 'user_id' => $operador, 'created_at' => $antes, 'updated_at' => $antes]);
    $padron = DB::table('import_logs')->insertGetId(['sorteo_id' => $navidad, 'status' => 'completada', 'file_name' => 'padrón-2.csv', 'file_size' => 4096, 'total_rows' => 8, 'imported_rows' => 7, 'skipped_rows' => 1, 'processed_chunks' => '[1]', 'error_log' => '[{"line":8,"error":"DNI vacío"}]', 'user_id' => $operador, 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('import_logs')->insert(['sorteo_id' => $viejo, 'status' => 'fallida', 'file_name' => 'cortado.csv', 'file_size' => 100, 'total_rows' => 0, 'imported_rows' => 0, 'skipped_rows' => 0, 'processed_chunks' => null, 'error_log' => null, 'user_id' => null, 'created_at' => $antes, 'updated_at' => $antes]);

    $inscriptos = [];
    foreach (['1001', '1002', '1003', '1004', '1005', '1006'] as $indice => $carton) {
        $inscriptos[$carton] = DB::table('inscriptos')->insertGetId(['sorteo_id' => $navidad, 'import_log_id' => $padron, 'full_name' => "Titular {$carton}", 'dni' => (string) (30000000 + $indice), 'carton_number' => $carton, 'phone' => '343-155'.$indice, 'location' => 'Paraná', 'province' => 'Entre Ríos', 'created_at' => $antes, 'updated_at' => $antes]);
    }
    $cotitular = DB::table('inscriptos')->insertGetId(['sorteo_id' => $navidad, 'import_log_id' => $padron, 'full_name' => 'Cotitular 1001', 'dni' => '29999999', 'carton_number' => '1001', 'phone' => null, 'location' => null, 'province' => null, 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('inscriptos')->insert(['sorteo_id' => $navidad, 'import_log_id' => $padronViejo, 'full_name' => 'Ya no figura', 'dni' => '20000000', 'carton_number' => '0999', 'created_at' => $antes, 'updated_at' => $antes]);

    $primera = DB::table('instancias_sorteo')->insertGetId(['sorteo_id' => $navidad, 'nombre' => 'Primera noche', 'fecha_ejecucion' => $ahora, 'estado' => 'finalizada', 'import_log_id' => $padron, 'created_at' => $antes, 'updated_at' => $ahora]);
    $segunda = DB::table('instancias_sorteo')->insertGetId(['sorteo_id' => $navidad, 'nombre' => 'Segunda noche', 'fecha_ejecucion' => '2026-12-12 21:00:00', 'estado' => 'pendiente', 'import_log_id' => $padron, 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('instancias_sorteo')->insert(['sorteo_id' => $viejo, 'nombre' => 'Única', 'fecha_ejecucion' => $antes, 'estado' => 'pendiente', 'import_log_id' => null, 'created_at' => $antes, 'updated_at' => $antes]);

    $moto = DB::table('premios')->insertGetId(['nombre' => 'Moto', 'descripcion' => '110 cc', 'imagen_path' => 'premios/moto.jpg', 'created_at' => $antes, 'updated_at' => $antes]);
    $tele = DB::table('premios')->insertGetId(['nombre' => 'Televisor', 'descripcion' => null, 'imagen_path' => null, 'created_at' => $antes, 'updated_at' => $antes]);
    $primerPremio = DB::table('premio_instancia')->insertGetId(['instancia_sorteo_id' => $primera, 'premio_id' => $moto, 'posicion' => 1, 'cantidad' => 1, 'created_at' => $antes, 'updated_at' => $antes]);
    $segundoPremio = DB::table('premio_instancia')->insertGetId(['instancia_sorteo_id' => $primera, 'premio_id' => $tele, 'posicion' => 2, 'cantidad' => 1, 'created_at' => $antes, 'updated_at' => $antes]);
    DB::table('premio_instancia')->insert(['instancia_sorteo_id' => $segunda, 'premio_id' => $moto, 'posicion' => 1, 'cantidad' => 1, 'created_at' => $antes, 'updated_at' => $antes]);

    foreach (['1003', '1004', '1005', '1006'] as $carton) {
        DB::table('participantes_sorteo')->insert(['instancia_sorteo_id' => $primera, 'carton_number' => $carton, 'procesado_en' => $ahora]);
    }
    foreach (['1001', '1002', '1003', '1004', '1005', '1006'] as $carton) {
        DB::table('participantes_sorteo')->insert(['instancia_sorteo_id' => $segunda, 'carton_number' => $carton, 'procesado_en' => $antes]);
    }

    $ganadorTele = DB::table('ganadores')->insertGetId(['instancia_sorteo_id' => $primera, 'carton_number' => '1002', 'premio_instancia_id' => $segundoPremio, 'winning_position' => 2, 'inscripto_id' => $inscriptos['1002'], 'user_id' => $operador, 'created_at' => $ahora, 'updated_at' => $ahora]);
    $titular = DB::table('ganadores')->insertGetId(['instancia_sorteo_id' => $primera, 'carton_number' => '1001', 'premio_instancia_id' => $primerPremio, 'winning_position' => 1, 'inscripto_id' => $inscriptos['1001'], 'user_id' => $operador, 'created_at' => $ahora, 'updated_at' => $ahora]);
    $cotitularGanador = DB::table('ganadores')->insertGetId(['instancia_sorteo_id' => $primera, 'carton_number' => '1001', 'premio_instancia_id' => $primerPremio, 'winning_position' => 1, 'inscripto_id' => $cotitular, 'user_id' => null, 'created_at' => $ahora, 'updated_at' => $ahora]);

    DB::table('entregas_premios')->insert(['ganador_id' => $titular, 'fecha_entrega' => '2026-12-11 10:30:00', 'dni_receptor' => '30000000', 'nombre_receptor' => 'Titular 1001', 'observaciones' => 'Retiró en sede', 'foto_evidencia_path' => 'entregas/foto-1.jpg', 'created_at' => $ahora, 'updated_at' => $ahora]);

    DB::table('sorteo_audits')->insert([
        ['instancia_sorteo_id' => $primera, 'winning_carton_number' => '1002', 'participants_pool_size' => 6, 'execution_time_ms' => 12, 'user_id' => $operador, 'snapshot_data' => json_encode(['premio' => 'Televisor', 'posicion_sorteo' => 2, 'total_ganadores_registrados' => 1, 'random_index_selected' => 1, 'ganadores_ids' => [$ganadorTele], 'import_log_id' => $padron, 'pool_sha256' => hash('sha256', "1001\n1002\n1003\n1004\n1005\n1006\n")]), 'created_at' => $ahora, 'updated_at' => $ahora],
        ['instancia_sorteo_id' => $primera, 'winning_carton_number' => '1001', 'participants_pool_size' => 5, 'execution_time_ms' => 9, 'user_id' => $operador, 'snapshot_data' => json_encode(['premio' => 'Moto', 'posicion_sorteo' => 1, 'total_ganadores_registrados' => 2, 'random_index_selected' => 0, 'ganadores_ids' => [$titular, $cotitularGanador], 'import_log_id' => $padron, 'pool_sha256' => hash('sha256', "1001\n1003\n1004\n1005\n1006\n")]), 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    return compact('operador', 'navidad', 'viejo', 'padron', 'primera', 'segunda', 'titular');
}

it('keeps the production data and reads it after running the new migrations', function () {
    $rutas = array_map(fn (string $archivo): string => database_path("migrations/{$archivo}"), migracionesDeProduccion());

    expect(array_filter($rutas, 'is_file'))->toHaveCount(count($rutas));

    $this->artisan('migrate:fresh', ['--path' => $rutas, '--realpath' => true])->assertSuccessful();

    expect(Schema::hasColumn('sorteos', 'modalidad'))->toBeFalse()
        ->and(Schema::hasTable('tickets_poceada'))->toBeFalse();

    $ids = cargarDatosDeProduccion();
    $columnasDeProduccion = columnasDeLasTablas();
    $antes = huellasDeLasTablas($columnasDeProduccion);
    $nuevas = collect(glob(database_path('migrations/*.php')))->map(fn (string $ruta): string => basename($ruta))->diff(migracionesDeProduccion());

    $this->artisan('migrate')->assertSuccessful();

    expect(DB::table('migrations')->count())->toBe(count(migracionesDeProduccion()) + $nuevas->count())
        ->and(huellasDeLasTablas($columnasDeProduccion))->toBe($antes)
        ->and(DB::table('users')->whereNotNull('remember_token')->exists())->toBeFalse()
        ->and(DB::table('sorteos')->pluck('modalidad')->unique()->all())->toBe(['padron'])
        ->and(DB::table('instancias_sorteo')->whereNotNull('tipo')->orWhereNotNull('fecha_venta')->orWhereNotNull('lista_armada_en')->exists())->toBeFalse()
        ->and(DB::table('ganadores')->whereNotNull('ticket_poceada_id')->exists())->toBeFalse();

    $sorteo = Sorteo::findOrFail($ids['navidad']);
    $primera = InstanciaSorteo::findOrFail($ids['primera']);
    $titular = Ganador::with(['inscripto', 'premioInstancia.premio', 'entregaPremio', 'user'])->findOrFail($ids['titular']);
    $auditorias = SorteoAudit::where('instancia_sorteo_id', $primera->id)->orderBy('id')->get();

    expect($sorteo->modalidad)->toBe(ModalidadSorteo::Padron)
        ->and($sorteo->esPoceada())->toBeFalse()
        ->and($sorteo->ganadores()->count())->toBe(3)
        ->and(Sorteo::findOrFail($ids['viejo'])->hidden_at)->not->toBeNull()
        ->and($primera->estado)->toBe(InstanciaStatus::Finalizada)
        ->and($primera->tipo)->toBeNull()
        ->and($titular->inscripto->full_name)->toBe('Titular 1001')
        ->and($titular->premioInstancia->premio->nombre)->toBe('Moto')
        ->and($titular->entregaPremio->foto_evidencia_path)->toBe('entregas/foto-1.jpg')
        ->and($titular->user->id)->toBe($ids['operador'])
        ->and(EntregaPremio::sole()->ganador->carton_number)->toBe('1001')
        ->and(ImportLog::findOrFail($ids['padron'])->status)->toBe(ImportStatus::Completada)
        ->and(ImportLog::findOrFail($ids['padron'])->error_log)->toBe([['line' => 8, 'error' => 'DNI vacío']])
        ->and(ImportLog::where('status', ImportStatus::Fallida)->count())->toBe(1)
        ->and($auditorias->pluck('snapshot_data.premio')->all())->toBe(['Televisor', 'Moto'])
        ->and($auditorias[1]->snapshot_data['ganadores_ids'])->toHaveCount(2);

    $this->withoutVite()->actingAs(User::findOrFail($ids['operador']));
    $this->get(route('sorteo.show', $sorteo))->assertOk();
    $this->get(route('instancias.show', $primera))->assertOk();

    $segunda = InstanciaSorteo::findOrFail($ids['segunda']);
    CleanParticipantesAction::execute($segunda->id);
    $resultado = sortear($segunda);

    expect($segunda->participantesSorteo()->count())->toBe(3)
        ->and($resultado['carton_number'])->toBeIn(['1003', '1004', '1005', '1006'])
        ->and(SorteoAudit::where('instancia_sorteo_id', $segunda->id)->sole()->snapshot_data)->toMatchArray(['modalidad' => 'padron', 'import_log_id' => $ids['padron']]);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('migraciones');

it('rolls the new migrations back without losing the production data', function () {
    $rutas = array_map(fn (string $archivo): string => database_path("migrations/{$archivo}"), migracionesDeProduccion());
    $this->artisan('migrate:fresh', ['--path' => $rutas, '--realpath' => true])->assertSuccessful();
    cargarDatosDeProduccion();
    $columnasDeProduccion = columnasDeLasTablas();
    $antes = huellasDeLasTablas($columnasDeProduccion);

    $this->artisan('migrate')->assertSuccessful();
    $nuevas = DB::table('migrations')->count() - count(migracionesDeProduccion());
    $this->artisan('migrate:rollback', ['--step' => $nuevas])->assertSuccessful();

    expect(DB::table('migrations')->orderBy('id')->pluck('migration')->map(fn (string $nombre): string => "{$nombre}.php")->all())->toBe(migracionesDeProduccion())
        ->and(columnasDeLasTablas())->toBe($columnasDeProduccion)
        ->and(huellasDeLasTablas($columnasDeProduccion))->toBe($antes);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Requiere PostgreSQL.')->group('migraciones');
