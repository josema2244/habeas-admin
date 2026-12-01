<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class TramiteController
{
    private const SELECT_BASE =
        "SELECT t.id, t.nombre, t.descripcion, t.categoria_datos, t.activa,
                t.area_id, a.nombre AS area, t.responsable_id, u.nombre AS responsable,
                (SELECT STRING_AGG(sp.nombre, ', ' ORDER BY sp.nombre)
                   FROM activity_specialties x JOIN specialties sp ON sp.id = x.specialty_id
                  WHERE x.activity_id = t.id) AS especialidades,
                (SELECT COUNT(*) FROM season_activities sa WHERE sa.activity_id = t.id) AS temporadas,
                (SELECT COUNT(*) FROM assessments d WHERE d.activity_id = t.id) AS declaraciones,
                (SELECT COUNT(*) FROM incidents i WHERE i.activity_id = t.id) AS incidentes
         FROM processing_activities t
         LEFT JOIN areas a ON a.id = t.area_id
         LEFT JOIN users u ON u.id = t.responsable_id";

    private static function limpiar(array $d): array
    {
        return [
            'nombre'          => texto($d['nombre'] ?? ''),
            'descripcion'     => texto($d['descripcion'] ?? ''),
            'categoria_datos' => texto($d['categoria_datos'] ?? ''),
            'area_id'         => entero($d['area_id'] ?? null) ?? 0,
            'responsable_id'  => entero($d['responsable_id'] ?? null) ?? 0,
            'especialidades'  => listaIds($d['especialidades'] ?? []),
            'temporadas'      => listaIds($d['temporadas'] ?? []),
        ];
    }

    private static function validar(array $t, ?int $idActual): array
    {
        $e = [];
        $pdo = db();

        if (!largoEntre($t['nombre'], 3, 100)) {
            $e['nombre'] = 'El nombre debe tener entre 3 y 100 caracteres';
        } elseif (valorRepetido('processing_activities', 'nombre', $t['nombre'], $idActual)) {
            $e['nombre'] = 'Ya existe un trámite con ese nombre';
        }

        if (mb_strlen($t['descripcion']) > 250) {
            $e['descripcion'] = 'La descripción no puede superar 250 caracteres';
        }

        // La categoría debe existir como tarifa BASE (no se acepta texto libre).
        $st = $pdo->prepare("SELECT 1 FROM risk_rates WHERE tipo_regla = 'BASE' AND clave = :c");
        $st->execute([':c' => $t['categoria_datos']]);
        if (!$st->fetchColumn()) {
            $e['categoria_datos'] = 'Selecciona una categoría de datos válida';
        }

        if (!existeId('areas', $t['area_id'])) {
            $e['area_id'] = 'Selecciona un área válida';
        }

        // El responsable debe ser un Responsable de área activo y de ESA área.
        $st = $pdo->prepare(
            'SELECT u.area_id
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id AND u.activo = TRUE AND r.nombre = :rol'
        );
        $st->execute([':id' => $t['responsable_id'], ':rol' => ROL_RESPONSABLE]);
        $areaResp = $st->fetch();
        if (!$areaResp) {
            $e['responsable_id'] = 'Selecciona un responsable válido';
        } elseif ((int) $areaResp['area_id'] !== $t['area_id']) {
            $e['responsable_id'] = 'El responsable no pertenece al área seleccionada';
        }

        // Al menos una especialidad: es la que permite recomendar abogados ante un incidente.
        if (!$t['especialidades']) {
            $e['especialidades'] = 'Selecciona al menos una especialidad legal';
        } elseif (!existenIds('specialties', $t['especialidades'])) {
            $e['especialidades'] = 'Hay especialidades que no existen';
        }

        if (!existenIds('seasons', $t['temporadas'])) {
            $e['temporadas'] = 'Hay temporadas que no existen';
        }

        return $e;
    }

    // Guarda las tablas intermedias (activity_specialties y season_activities).
    private static function guardarRelaciones(int $id, array $t): void
    {
        $pdo = db();
        $pdo->prepare('DELETE FROM activity_specialties WHERE activity_id = :id')->execute([':id' => $id]);
        $ins = $pdo->prepare('INSERT INTO activity_specialties (activity_id, specialty_id) VALUES (:a, :s)');
        foreach ($t['especialidades'] as $s) {
            $ins->execute([':a' => $id, ':s' => $s]);
        }
        $pdo->prepare('DELETE FROM season_activities WHERE activity_id = :id')->execute([':id' => $id]);
        $ins = $pdo->prepare('INSERT INTO season_activities (season_id, activity_id) VALUES (:s, :a)');
        foreach ($t['temporadas'] as $s) {
            $ins->execute([':s' => $s, ':a' => $id]);
        }
    }

    // GET /api/tramites?area_id=2&activa=1
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $where = [];
        $params = [];
        if ($area = idQuery('area_id')) {
            $where[] = 't.area_id = :area';
            $params[':area'] = $area;
        }
        if (isset($_GET['activa']) && $_GET['activa'] !== '') {
            $where[] = 't.activa = :activa';
            $params[':activa'] = $_GET['activa'] === '1' ? 'true' : 'false';
        }
        $st = db()->prepare(self::SELECT_BASE . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.nombre');
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/tramites/{id}  (incluye los ids de especialidades y temporadas)
    public static function ver(int $id): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $st = db()->prepare(self::SELECT_BASE . ' WHERE t.id = :id');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        if (!$fila) {
            noEncontrado('Trámite');
        }
        $st = db()->prepare('SELECT specialty_id FROM activity_specialties WHERE activity_id = :id ORDER BY specialty_id');
        $st->execute([':id' => $id]);
        $fila['especialidades_ids'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        $st = db()->prepare('SELECT season_id FROM season_activities WHERE activity_id = :id ORDER BY season_id');
        $st->execute([':id' => $id]);
        $fila['temporadas_ids'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        responder($fila);
    }

    // POST /api/tramites
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $t = self::limpiar(leerJson());
        $errores = self::validar($t, null);
        if ($errores) {
            datosInvalidos($errores);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO processing_activities (nombre, descripcion, categoria_datos, activa, area_id, responsable_id)
                 VALUES (:nombre, :descripcion, :categoria, TRUE, :area, :resp)
                 RETURNING id'
            );
            $st->execute([
                ':nombre'      => $t['nombre'],
                ':descripcion' => $t['descripcion'] !== '' ? $t['descripcion'] : null,
                ':categoria'   => $t['categoria_datos'],
                ':area'        => $t['area_id'],
                ':resp'        => $t['responsable_id'],
            ]);
            $id = (int) $st->fetchColumn();
            self::guardarRelaciones($id, $t);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['id' => $id, 'mensaje' => 'Trámite creado'], 201);
    }

    // PUT /api/tramites/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('processing_activities', $id)) {
            noEncontrado('Trámite');
        }
        $t = self::limpiar(leerJson());
        $errores = self::validar($t, $id);

        // No se cambia la categoría si ya hay declaraciones: cambiaría el sentido de su puntaje.
        $st = db()->prepare('SELECT categoria_datos, (SELECT COUNT(*) FROM assessments WHERE activity_id = :a) AS n
                             FROM processing_activities WHERE id = :id');
        $st->execute([':a' => $id, ':id' => $id]);
        $actual = $st->fetch();
        if ((int) $actual['n'] > 0 && $actual['categoria_datos'] !== $t['categoria_datos']) {
            $errores['categoria_datos'] = 'El trámite ya tiene declaraciones; no se puede cambiar su categoría de datos';
        }
        if ($errores) {
            datosInvalidos($errores);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE processing_activities
                 SET nombre = :nombre, descripcion = :descripcion, categoria_datos = :categoria,
                     area_id = :area, responsable_id = :resp
                 WHERE id = :id'
            )->execute([
                ':nombre'      => $t['nombre'],
                ':descripcion' => $t['descripcion'] !== '' ? $t['descripcion'] : null,
                ':categoria'   => $t['categoria_datos'],
                ':area'        => $t['area_id'],
                ':resp'        => $t['responsable_id'],
                ':id'          => $id,
            ]);
            self::guardarRelaciones($id, $t);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['mensaje' => 'Trámite actualizado']);
    }

    // PUT /api/tramites/{id}/estado  (activa o desactiva; no se borra para no perder el historial)
    public static function cambiarEstado(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        $st = db()->prepare(
            "SELECT t.activa,
                    (SELECT COUNT(*) FROM assessments d WHERE d.activity_id = t.id AND d.estado = 'Pendiente') AS pendientes
             FROM processing_activities t WHERE t.id = :id"
        );
        $st->execute([':id' => $id]);
        $t = $st->fetch();
        if (!$t) {
            noEncontrado('Trámite');
        }
        if ($t['activa'] && (int) $t['pendientes'] > 0) {
            responder(['error' => 'El trámite tiene declaraciones pendientes de revisión; no se puede desactivar'], 409);
        }
        $st = db()->prepare('UPDATE processing_activities SET activa = NOT activa WHERE id = :id RETURNING activa');
        $st->execute([':id' => $id]);
        responder(['activa' => (bool) $st->fetchColumn()]);
    }
}