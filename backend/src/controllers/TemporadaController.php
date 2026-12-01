<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';
require_once __DIR__ . '/CatalogoController.php';

class TemporadaController
{
    private const SELECT_BASE =
        "SELECT s.id, s.nombre, s.tipo, s.fecha_inicio, s.fecha_fin,
                (SELECT COUNT(*) FROM season_activities sa WHERE sa.season_id = s.id) AS tramites,
                (SELECT COUNT(*) FROM assessments d WHERE d.season_id = s.id) AS declaraciones,
                (SELECT COUNT(*) FROM incidents i
                   JOIN season_activities sa ON sa.activity_id = i.activity_id AND sa.season_id = s.id
                  WHERE i.fecha BETWEEN s.fecha_inicio AND s.fecha_fin) AS incidentes,
                CASE WHEN CURRENT_DATE < s.fecha_inicio THEN 'Próxima'
                     WHEN CURRENT_DATE > s.fecha_fin THEN 'Cerrada'
                     ELSE 'En curso' END AS situacion
         FROM seasons s";

    private static function limpiar(array $d): array
    {
        return [
            'nombre'       => texto($d['nombre'] ?? ''),
            'tipo'         => strtoupper(texto($d['tipo'] ?? '')),
            'fecha_inicio' => texto($d['fecha_inicio'] ?? ''),
            'fecha_fin'    => texto($d['fecha_fin'] ?? ''),
            'tramites'     => listaIds($d['tramites'] ?? []),
        ];
    }

    private static function validar(array $s, ?int $id): array
    {
        $e = [];
        if (!largoEntre($s['nombre'], 3, 100)) {
            $e['nombre'] = 'El nombre debe tener entre 3 y 100 caracteres';
        } elseif (valorRepetido('seasons', 'nombre', $s['nombre'], $id)) {
            $e['nombre'] = 'Ya existe una temporada con ese nombre';
        }
        if (!in_array($s['tipo'], CatalogoController::TIPOS_TEMPORADA, true)) {
            $e['tipo'] = 'Selecciona un tipo de temporada válido';
        }
        if (!fechaValida($s['fecha_inicio'])) {
            $e['fecha_inicio'] = 'La fecha de inicio no es válida';
        }
        if (!fechaValida($s['fecha_fin'])) {
            $e['fecha_fin'] = 'La fecha de fin no es válida';
        } elseif (!isset($e['fecha_inicio'])) {
            $dias = (new DateTime($s['fecha_inicio']))->diff(new DateTime($s['fecha_fin']));
            if ($s['fecha_fin'] < $s['fecha_inicio']) {
                $e['fecha_fin'] = 'La fecha de fin no puede ser anterior a la de inicio';
            } elseif ($dias->days > 366) {
                $e['fecha_fin'] = 'Una temporada no puede durar más de un año';
            }
        }
        // Dos temporadas del mismo tipo no se pueden cruzar en fechas.
        if (!$e) {
            $st = db()->prepare(
                'SELECT nombre FROM seasons
                 WHERE tipo = :tipo AND fecha_inicio <= CAST(:fin AS DATE) AND fecha_fin >= CAST(:ini AS DATE)'
                . ($id ? ' AND id <> :id' : '') . ' LIMIT 1'
            );
            $params = [':tipo' => $s['tipo'], ':ini' => $s['fecha_inicio'], ':fin' => $s['fecha_fin']];
            if ($id) {
                $params[':id'] = $id;
            }
            $st->execute($params);
            if ($otra = $st->fetchColumn()) {
                $e['fecha_inicio'] = "Se cruza con la temporada \"$otra\" del mismo tipo";
            }
        }
        if (!existenIds('processing_activities', $s['tramites'])) {
            $e['tramites'] = 'Hay trámites que no existen';
        }
        // Si ya hay declaraciones, las fechas no pueden dejarlas fuera de la temporada.
        if ($id && !$e) {
            $st = db()->prepare(
                'SELECT COUNT(*) FROM assessments
                 WHERE season_id = :id AND (fecha < CAST(:ini AS DATE) OR fecha > CAST(:fin AS DATE))'
            );
            $st->execute([':id' => $id, ':ini' => $s['fecha_inicio'], ':fin' => $s['fecha_fin']]);
            if ((int) $st->fetchColumn() > 0) {
                $e['fecha_inicio'] = 'Con esas fechas quedarían declaraciones fuera de la temporada';
            }
        }
        return $e;
    }

    private static function guardarTramites(int $id, array $tramites): void
    {
        db()->prepare('DELETE FROM season_activities WHERE season_id = :id')->execute([':id' => $id]);
        $ins = db()->prepare('INSERT INTO season_activities (season_id, activity_id) VALUES (:s, :a)');
        foreach ($tramites as $a) {
            $ins->execute([':s' => $id, ':a' => $a]);
        }
    }

    // GET /api/temporadas?tipo=ELECTORAL
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $sql = self::SELECT_BASE;
        $params = [];
        if (!empty($_GET['tipo'])) {
            $sql .= ' WHERE s.tipo = :tipo';
            $params[':tipo'] = strtoupper((string) $_GET['tipo']);
        }
        $st = db()->prepare($sql . ' ORDER BY s.fecha_inicio DESC');
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/temporadas/{id}
    public static function ver(int $id): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $st = db()->prepare(self::SELECT_BASE . ' WHERE s.id = :id');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        if (!$fila) {
            noEncontrado('Temporada');
        }
        $st = db()->prepare('SELECT activity_id FROM season_activities WHERE season_id = :id ORDER BY activity_id');
        $st->execute([':id' => $id]);
        $fila['tramites_ids'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        responder($fila);
    }

    // POST /api/temporadas
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $s = self::limpiar(leerJson());
        if ($e = self::validar($s, null)) {
            datosInvalidos($e);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO seasons (nombre, tipo, fecha_inicio, fecha_fin)
                 VALUES (:n, :t, :i, :f) RETURNING id'
            );
            $st->execute([':n' => $s['nombre'], ':t' => $s['tipo'], ':i' => $s['fecha_inicio'], ':f' => $s['fecha_fin']]);
            $id = (int) $st->fetchColumn();
            self::guardarTramites($id, $s['tramites']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['id' => $id, 'mensaje' => 'Temporada creada'], 201);
    }

    // PUT /api/temporadas/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('seasons', $id)) {
            noEncontrado('Temporada');
        }
        $s = self::limpiar(leerJson());
        if ($e = self::validar($s, $id)) {
            datosInvalidos($e);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE seasons SET nombre = :n, tipo = :t, fecha_inicio = :i, fecha_fin = :f WHERE id = :id'
            )->execute([':n' => $s['nombre'], ':t' => $s['tipo'], ':i' => $s['fecha_inicio'], ':f' => $s['fecha_fin'], ':id' => $id]);
            self::guardarTramites($id, $s['tramites']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['mensaje' => 'Temporada actualizada']);
    }

    // DELETE /api/temporadas/{id}  (solo si no tiene declaraciones)
    public static function eliminar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('seasons', $id)) {
            noEncontrado('Temporada');
        }
        $st = db()->prepare('SELECT COUNT(*) FROM assessments WHERE season_id = :id');
        $st->execute([':id' => $id]);
        if ((int) $st->fetchColumn() > 0) {
            responder(['error' => 'No se puede eliminar: la temporada ya tiene declaraciones'], 409);
        }
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM season_activities WHERE season_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM seasons WHERE id = :id')->execute([':id' => $id]);
        $pdo->commit();
        responder(['mensaje' => 'Temporada eliminada']);
    }
}