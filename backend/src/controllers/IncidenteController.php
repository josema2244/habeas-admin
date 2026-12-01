<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';
require_once __DIR__ . '/CatalogoController.php';

// Incidentes reales (reclamos, demandas, sanciones, brechas) sobre un trámite.
// La temporada no se guarda: se obtiene cruzando la fecha con las temporadas del trámite.
class IncidenteController
{
    private const SELECT_BASE =
        "SELECT i.id, i.activity_id, t.nombre AS tramite, t.area_id, a.nombre AS area,
                i.lawyer_id, l.nombre AS abogado, i.tipo, i.descripcion, i.fecha, i.estado,
                i.registrado_por, r.nombre AS registrado_por_nombre,
                (SELECT s.nombre FROM seasons s
                   JOIN season_activities sa ON sa.season_id = s.id AND sa.activity_id = i.activity_id
                  WHERE i.fecha BETWEEN s.fecha_inicio AND s.fecha_fin
                  ORDER BY s.fecha_inicio DESC LIMIT 1) AS temporada,
                (SELECT d.nivel FROM assessments d
                  WHERE d.activity_id = i.activity_id AND d.estado = 'Validada' AND d.fecha <= i.fecha
                  ORDER BY d.fecha DESC, d.id DESC LIMIT 1) AS nivel_declarado
         FROM incidents i
         JOIN processing_activities t ON t.id = i.activity_id
         LEFT JOIN areas a ON a.id = t.area_id
         LEFT JOIN lawyers l ON l.id = i.lawyer_id
         LEFT JOIN users r ON r.id = i.registrado_por";

    private static function limpiar(array $d): array
    {
        return [
            'activity_id' => entero($d['activity_id'] ?? null) ?? 0,
            'lawyer_id'   => entero($d['lawyer_id'] ?? null),
            'tipo'        => texto($d['tipo'] ?? ''),
            'descripcion' => texto($d['descripcion'] ?? ''),
            'fecha'       => texto($d['fecha'] ?? ''),
            'estado'      => texto($d['estado'] ?? 'Abierto'),
        ];
    }

    private static function validar(array $i): array
    {
        $e = [];
        if (!existeId('processing_activities', $i['activity_id'])) {
            $e['activity_id'] = 'Selecciona un trámite válido';
        }
        if (!in_array($i['tipo'], CatalogoController::TIPOS_INCIDENTE, true)) {
            $e['tipo'] = 'Selecciona un tipo de incidente válido';
        }
        if (!in_array($i['estado'], CatalogoController::ESTADOS_INCIDENTE, true)) {
            $e['estado'] = 'Selecciona un estado válido';
        }
        if (!largoEntre($i['descripcion'], 10, 500)) {
            $e['descripcion'] = 'Describe el incidente (entre 10 y 500 caracteres)';
        }
        if (!fechaValida($i['fecha'])) {
            $e['fecha'] = 'La fecha no es válida';
        } elseif ($i['fecha'] > date('Y-m-d')) {
            $e['fecha'] = 'La fecha no puede ser futura';
        }

        // El abogado (segundo dropdown de la cascada) debe estar activo y cubrir
        // al menos una de las especialidades que exige el trámite.
        if ($i['lawyer_id'] !== null && !isset($e['activity_id'])) {
            $st = db()->prepare(
                'SELECT l.activo,
                        EXISTS (SELECT 1 FROM lawyer_specialties ls
                                JOIN activity_specialties x ON x.specialty_id = ls.specialty_id
                                WHERE ls.lawyer_id = l.id AND x.activity_id = :a) AS cubre
                 FROM lawyers l WHERE l.id = :l'
            );
            $st->execute([':a' => $i['activity_id'], ':l' => $i['lawyer_id']]);
            $l = $st->fetch();
            if (!$l) {
                $e['lawyer_id'] = 'Selecciona un abogado válido';
            } elseif (!$l['activo']) {
                $e['lawyer_id'] = 'El abogado está inactivo';
            } elseif (!$l['cubre']) {
                $e['lawyer_id'] = 'El abogado no tiene ninguna especialidad que exija este trámite';
            }
        }
        if ($i['estado'] !== 'Abierto' && $i['lawyer_id'] === null) {
            $e['lawyer_id'] = 'Asigna un abogado antes de pasar el caso a "' . $i['estado'] . '"';
        }
        return $e;
    }

    // GET /api/incidentes?estado=Abierto&activity_id=2&lawyer_id=1&season_id=3
    // El responsable de área solo ve los incidentes de los trámites de su área.
    public static function listar(): void
    {
        $u = exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        $where = [];
        $params = [];
        if ($u['rol'] === ROL_RESPONSABLE) {
            $where[] = 't.area_id = :mi_area';
            $params[':mi_area'] = $u['area_id'] ?? 0;
        }
        if (in_array($_GET['estado'] ?? '', CatalogoController::ESTADOS_INCIDENTE, true)) {
            $where[] = 'i.estado = :estado';
            $params[':estado'] = $_GET['estado'];
        }
        foreach (['activity_id' => 'i.activity_id', 'lawyer_id' => 'i.lawyer_id', 'area_id' => 't.area_id'] as $p => $col) {
            if ($v = idQuery($p)) {
                $where[] = "$col = :$p";
                $params[":$p"] = $v;
            }
        }
        if ($s = idQuery('season_id')) {
            $where[] = 'EXISTS (SELECT 1 FROM seasons s JOIN season_activities sa ON sa.season_id = s.id
                                WHERE s.id = :season AND sa.activity_id = i.activity_id
                                  AND i.fecha BETWEEN s.fecha_inicio AND s.fecha_fin)';
            $params[':season'] = $s;
        }
        $sql = self::SELECT_BASE . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY (i.estado = 'Cerrado'), i.fecha DESC, i.id DESC";
        $st = db()->prepare($sql);
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/incidentes/{id}
    public static function ver(int $id): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $st = db()->prepare(self::SELECT_BASE . ' WHERE i.id = :id');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        if (!$fila) {
            noEncontrado('Incidente');
        }
        responder($fila);
    }

    // POST /api/incidentes
    public static function crear(): void
    {
        $u = exigirRol([ROL_OFICIAL]);
        $i = self::limpiar(leerJson());
        if ($e = self::validar($i)) {
            datosInvalidos($e);
        }
        $st = db()->prepare(
            'INSERT INTO incidents (activity_id, lawyer_id, tipo, descripcion, fecha, estado, registrado_por)
             VALUES (:a, :l, :t, :d, :f, :e, :r) RETURNING id'
        );
        $st->execute([
            ':a' => $i['activity_id'], ':l' => $i['lawyer_id'], ':t' => $i['tipo'],
            ':d' => $i['descripcion'], ':f' => $i['fecha'], ':e' => $i['estado'], ':r' => $u['id'],
        ]);
        responder(['id' => (int) $st->fetchColumn(), 'mensaje' => 'Incidente registrado'], 201);
    }

    // PUT /api/incidentes/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_OFICIAL]);
        $st = db()->prepare('SELECT estado FROM incidents WHERE id = :id');
        $st->execute([':id' => $id]);
        $estadoActual = $st->fetchColumn();
        if ($estadoActual === false) {
            noEncontrado('Incidente');
        }
        if ($estadoActual === 'Cerrado') {
            responder(['error' => 'El caso está cerrado y ya no se puede modificar'], 409);
        }
        $i = self::limpiar(leerJson());
        if ($e = self::validar($i)) {
            datosInvalidos($e);
        }
        db()->prepare(
            'UPDATE incidents SET activity_id = :a, lawyer_id = :l, tipo = :t, descripcion = :d, fecha = :f, estado = :e
             WHERE id = :id'
        )->execute([
            ':a' => $i['activity_id'], ':l' => $i['lawyer_id'], ':t' => $i['tipo'],
            ':d' => $i['descripcion'], ':f' => $i['fecha'], ':e' => $i['estado'], ':id' => $id,
        ]);
        responder(['mensaje' => 'Incidente actualizado']);
    }
}