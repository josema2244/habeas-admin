<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';
require_once __DIR__ . '/../models/Riesgo.php';

// Declaraciones de riesgo (assessments).
// El Responsable de área declara, el Oficial de cumplimiento valida o rechaza.
class DeclaracionController
{
    private const VOLUMEN_MAXIMO = 20000000; // más que la población del Ecuador

    private const SELECT_BASE =
        'SELECT d.id, d.activity_id, t.nombre AS tramite, t.categoria_datos, t.area_id, a.nombre AS area,
                d.user_id, u.nombre AS declarante, d.season_id, s.nombre AS temporada,
                d.fecha, d.datos_sensibles, d.transferencia_internacional,
                d.med_cifrado, d.med_control_acceso, d.med_contrato_encargado,
                d.volumen_titulares, d.puntaje, d.nivel, d.version_reglas, d.estado,
                d.revisado_por, rv.nombre AS revisor, d.revisado_en, d.comentario_revision, d.creado_en
         FROM assessments d
         JOIN processing_activities t ON t.id = d.activity_id
         LEFT JOIN areas a ON a.id = t.area_id
         JOIN users u ON u.id = d.user_id
         LEFT JOIN seasons s ON s.id = d.season_id
         LEFT JOIN users rv ON rv.id = d.revisado_por';

    private static function buscar(int $id): array
    {
        $st = db()->prepare(self::SELECT_BASE . ' WHERE d.id = :id');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        if (!$fila) {
            noEncontrado('Declaración');
        }
        return $fila;
    }

    private static function limpiar(array $d): array
    {
        $datos = [
            'activity_id'       => entero($d['activity_id'] ?? null) ?? 0,
            'fecha'             => texto($d['fecha'] ?? ''),
            'volumen_titulares' => entero($d['volumen_titulares'] ?? null),
        ];
        foreach (array_merge(array_keys(Riesgo::RECARGOS), array_keys(Riesgo::DESCUENTOS)) as $campo) {
            $datos[$campo] = booleano($d[$campo] ?? false);
        }
        return $datos;
    }

    // Valida y devuelve la categoría de datos del trámite (la necesita el cálculo).
    private static function validar(array $d, array $usuario, ?int $idActual): array
    {
        $e = [];
        $st = db()->prepare('SELECT categoria_datos, area_id, activa FROM processing_activities WHERE id = :id');
        $st->execute([':id' => $d['activity_id']]);
        $t = $st->fetch();
        if (!$t) {
            $e['activity_id'] = 'Selecciona un trámite válido';
        } elseif (!$t['activa']) {
            $e['activity_id'] = 'El trámite está inactivo';
        } elseif ((int) $t['area_id'] !== $usuario['area_id']) {
            $e['activity_id'] = 'Solo puedes declarar trámites de tu área';
        }

        if (!fechaValida($d['fecha'])) {
            $e['fecha'] = 'La fecha no es válida';
        } elseif ($d['fecha'] > date('Y-m-d')) {
            $e['fecha'] = 'La fecha no puede ser futura';
        } elseif ($d['fecha'] < date('Y-m-d', strtotime('-2 years'))) {
            $e['fecha'] = 'La fecha no puede tener más de dos años de antigüedad';
        }

        if ($d['volumen_titulares'] === null || $d['volumen_titulares'] < 1 || $d['volumen_titulares'] > self::VOLUMEN_MAXIMO) {
            $e['volumen_titulares'] = 'Indica cuántas personas (titulares) maneja el trámite: entre 1 y 20.000.000';
        }

        // Un mismo responsable no declara dos veces el mismo trámite en la misma temporada.
        if (!$e) {
            $temporada = Riesgo::temporadaPara($d['activity_id'], $d['fecha']);
            $sql = "SELECT 1 FROM assessments
                    WHERE user_id = :u AND activity_id = :a AND estado <> 'Rechazada'
                      AND season_id IS NOT DISTINCT FROM CAST(:s AS INT)"
                 . ($temporada === null ? ' AND fecha = CAST(:f AS DATE)' : '')
                 . ($idActual ? ' AND id <> :id' : '');
            $params = [':u' => $usuario['id'], ':a' => $d['activity_id'], ':s' => $temporada];
            if ($temporada === null) {
                $params[':f'] = $d['fecha'];
            }
            if ($idActual) {
                $params[':id'] = $idActual;
            }
            $st = db()->prepare($sql);
            $st->execute($params);
            if ($st->fetchColumn()) {
                $e['activity_id'] = 'Ya declaraste este trámite en esa temporada';
            }
        }

        return [$e, $t['categoria_datos'] ?? null];
    }

    // GET /api/declaraciones?estado=Pendiente&season_id=2&area_id=1&activity_id=3
    // El responsable de área solo ve las suyas.
    public static function listar(): void
    {
        $u = exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        $where = [];
        $params = [];
        if ($u['rol'] === ROL_RESPONSABLE) {
            $where[] = 'd.user_id = :yo';
            $params[':yo'] = $u['id'];
        }
        if (in_array($_GET['estado'] ?? '', ['Pendiente', 'Validada', 'Rechazada'], true)) {
            $where[] = 'd.estado = :estado';
            $params[':estado'] = $_GET['estado'];
        }
        foreach (['season_id' => 'd.season_id', 'area_id' => 't.area_id', 'activity_id' => 'd.activity_id'] as $p => $col) {
            if ($v = idQuery($p)) {
                $where[] = "$col = :$p";
                $params[":$p"] = $v;
            }
        }
        $sql = self::SELECT_BASE . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY (d.estado = 'Pendiente') DESC, d.fecha DESC, d.id DESC";
        $st = db()->prepare($sql);
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/declaraciones/{id}
    public static function ver(int $id): void
    {
        $u = exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        $d = self::buscar($id);
        if ($u['rol'] === ROL_RESPONSABLE && (int) $d['user_id'] !== $u['id']) {
            responder(['error' => 'No tienes permiso para ver esta declaración'], 403);
        }
        responder($d);
    }

    // POST /api/declaraciones/simular  (calcula sin guardar, para mostrar el puntaje antes de enviar)
    public static function simular(): void
    {
        $u = exigirRol([ROL_RESPONSABLE]);
        $d = self::limpiar(leerJson());
        $st = db()->prepare('SELECT categoria_datos FROM processing_activities WHERE id = :id AND area_id = :area');
        $st->execute([':id' => $d['activity_id'], ':area' => $u['area_id'] ?? 0]);
        $categoria = $st->fetchColumn();
        if ($categoria === false) {
            datosInvalidos(['activity_id' => 'Selecciona un trámite de tu área']);
        }
        $r = Riesgo::calcular($categoria, $d);
        $r['temporada_id'] = fechaValida($d['fecha']) ? Riesgo::temporadaPara($d['activity_id'], $d['fecha']) : null;
        responder($r);
    }

    // POST /api/declaraciones
    public static function crear(): void
    {
        $u = exigirRol([ROL_RESPONSABLE]);
        $d = self::limpiar(leerJson());
        [$e, $categoria] = self::validar($d, $u, null);
        if ($e) {
            datosInvalidos($e);
        }
        $r = Riesgo::calcular($categoria, $d);
        $st = db()->prepare(
            "INSERT INTO assessments (activity_id, user_id, season_id, fecha, datos_sensibles, transferencia_internacional,
                                      med_cifrado, med_control_acceso, med_contrato_encargado, volumen_titulares,
                                      puntaje, nivel, version_reglas, estado)
             VALUES (:a, :u, :s, :f, :ds, :ti, :mc, :mca, :mce, :v, :p, :n, :ver, 'Pendiente')
             RETURNING id"
        );
        $st->execute(self::parametros($d, $r) + [':a' => $d['activity_id'], ':u' => $u['id']]);
        responder([
            'id' => (int) $st->fetchColumn(),
            'mensaje' => "Declaración enviada: puntaje {$r['puntaje']} ({$r['nivel']}). Queda pendiente de revisión",
        ], 201);
    }

    // PUT /api/declaraciones/{id}  (solo el autor y solo mientras está pendiente)
    public static function actualizar(int $id): void
    {
        $u = exigirRol([ROL_RESPONSABLE]);
        $actual = self::buscar($id);
        if ((int) $actual['user_id'] !== $u['id']) {
            responder(['error' => 'Solo puedes editar tus declaraciones'], 403);
        }
        if ($actual['estado'] !== 'Pendiente') {
            responder(['error' => 'La declaración ya fue revisada y no se puede editar'], 409);
        }
        $d = self::limpiar(leerJson());
        [$e, $categoria] = self::validar($d, $u, $id);
        if ($e) {
            datosInvalidos($e);
        }
        $r = Riesgo::calcular($categoria, $d);
        $st = db()->prepare(
            "UPDATE assessments SET activity_id = :a, season_id = :s, fecha = :f, datos_sensibles = :ds,
                    transferencia_internacional = :ti, med_cifrado = :mc, med_control_acceso = :mca,
                    med_contrato_encargado = :mce, volumen_titulares = :v, puntaje = :p, nivel = :n,
                    version_reglas = :ver
             WHERE id = :id AND estado = 'Pendiente'"
        );
        $st->execute(self::parametros($d, $r) + [':a' => $d['activity_id'], ':id' => $id]);
        responder(['mensaje' => "Declaración actualizada: puntaje {$r['puntaje']} ({$r['nivel']})"]);
    }

    // DELETE /api/declaraciones/{id}  (el autor puede retirar una declaración pendiente)
    public static function eliminar(int $id): void
    {
        $u = exigirRol([ROL_RESPONSABLE]);
        $actual = self::buscar($id);
        if ((int) $actual['user_id'] !== $u['id']) {
            responder(['error' => 'Solo puedes retirar tus declaraciones'], 403);
        }
        if ($actual['estado'] !== 'Pendiente') {
            responder(['error' => 'Una declaración revisada no se puede retirar'], 409);
        }
        db()->prepare("DELETE FROM assessments WHERE id = :id AND estado = 'Pendiente'")->execute([':id' => $id]);
        responder(['mensaje' => 'Declaración retirada']);
    }

    // PUT /api/declaraciones/{id}/revision  { "decision": "Validada" | "Rechazada", "comentario": "..." }
    public static function revisar(int $id): void
    {
        $oficial = exigirRol([ROL_OFICIAL]);
        $actual = self::buscar($id);
        if ($actual['estado'] !== 'Pendiente') {
            responder(['error' => 'La declaración ya fue revisada'], 409);
        }
        $datos = leerJson();
        $decision = (string) ($datos['decision'] ?? '');
        $comentario = texto($datos['comentario'] ?? '');
        $e = [];
        if (!in_array($decision, ['Validada', 'Rechazada'], true)) {
            $e['decision'] = 'Elige validar o rechazar';
        }
        if ($decision === 'Rechazada' && !largoEntre($comentario, 10, 250)) {
            $e['comentario'] = 'Para rechazar explica el motivo (entre 10 y 250 caracteres)';
        } elseif (mb_strlen($comentario) > 250) {
            $e['comentario'] = 'El comentario no puede superar 250 caracteres';
        }
        if ($e) {
            datosInvalidos($e);
        }

        // Si las tarifas cambiaron desde que se declaró, se valida con las reglas vigentes.
        $mensaje = "Declaración $decision";
        $recalculo = [];
        if ($decision === 'Validada' && (int) $actual['version_reglas'] !== Riesgo::version()) {
            $r = Riesgo::calcular($actual['categoria_datos'], $actual);
            $recalculo = ['puntaje' => $r['puntaje'], 'nivel' => $r['nivel'], 'version_reglas' => $r['version']];
            $mensaje .= " y recalculada con las reglas v{$r['version']}: {$r['puntaje']} ({$r['nivel']})";
        }

        $sets = 'estado = :estado, revisado_por = :rev, revisado_en = NOW(), comentario_revision = :com';
        $params = [':estado' => $decision, ':rev' => $oficial['id'], ':com' => $comentario !== '' ? $comentario : null, ':id' => $id];
        foreach ($recalculo as $col => $v) {
            $sets .= ", $col = :$col";
            $params[":$col"] = $v;
        }
        db()->prepare("UPDATE assessments SET $sets WHERE id = :id AND estado = 'Pendiente'")->execute($params);
        responder(['mensaje' => $mensaje]);
    }

    // GET /api/mi-resumen  (tarjetas del panel del responsable de área)
    public static function miResumen(): void
    {
        $u = exigirRol([ROL_RESPONSABLE]);
        $st = db()->prepare(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE estado = 'Pendiente') AS pendientes,
                    COUNT(*) FILTER (WHERE estado = 'Validada')  AS validadas,
                    COUNT(*) FILTER (WHERE estado = 'Rechazada') AS rechazadas,
                    COUNT(*) FILTER (WHERE estado = 'Validada' AND nivel = 'Alto') AS altos,
                    ROUND(AVG(puntaje) FILTER (WHERE estado = 'Validada'), 1)::float AS promedio
             FROM assessments WHERE user_id = :u"
        );
        $st->execute([':u' => $u['id']]);
        $resumen = $st->fetch();
        $resumen['promedio'] = $resumen['promedio'] !== null ? (float) $resumen['promedio'] : null;

        $st = db()->prepare(
            "SELECT t.id, t.nombre, t.categoria_datos,
                    (SELECT d.nivel FROM assessments d WHERE d.activity_id = t.id AND d.estado = 'Validada'
                      ORDER BY d.fecha DESC, d.id DESC LIMIT 1) AS ultimo_nivel,
                    (SELECT d.puntaje FROM assessments d WHERE d.activity_id = t.id AND d.estado = 'Validada'
                      ORDER BY d.fecha DESC, d.id DESC LIMIT 1) AS ultimo_puntaje,
                    (SELECT COUNT(*) FROM incidents i WHERE i.activity_id = t.id AND i.estado <> 'Cerrado') AS incidentes_abiertos
             FROM processing_activities t
             WHERE t.area_id = :area AND t.activa
             ORDER BY t.nombre"
        );
        $st->execute([':area' => $u['area_id'] ?? 0]);
        $resumen['tramites'] = $st->fetchAll();
        $resumen['area'] = $u['area'];
        responder($resumen);
    }

    private static function parametros(array $d, array $r): array
    {
        return [
            ':s'   => Riesgo::temporadaPara($d['activity_id'], $d['fecha']),
            ':f'   => $d['fecha'],
            ':ds'  => $d['datos_sensibles'] ? 'true' : 'false',
            ':ti'  => $d['transferencia_internacional'] ? 'true' : 'false',
            ':mc'  => $d['med_cifrado'] ? 'true' : 'false',
            ':mca' => $d['med_control_acceso'] ? 'true' : 'false',
            ':mce' => $d['med_contrato_encargado'] ? 'true' : 'false',
            ':v'   => $d['volumen_titulares'],
            ':p'   => $r['puntaje'],
            ':n'   => $r['nivel'],
            ':ver' => $r['version'],
        ];
    }
}