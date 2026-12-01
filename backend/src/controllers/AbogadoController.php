<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class AbogadoController
{
    private const SELECT_BASE =
        "SELECT l.id, l.nombre, l.correo, l.telefono, l.matricula, l.activo,
                (SELECT STRING_AGG(sp.nombre, ', ' ORDER BY sp.nombre)
                   FROM lawyer_specialties ls JOIN specialties sp ON sp.id = ls.specialty_id
                  WHERE ls.lawyer_id = l.id) AS especialidades,
                (SELECT COUNT(*) FROM incidents i WHERE i.lawyer_id = l.id) AS casos,
                (SELECT COUNT(*) FROM incidents i WHERE i.lawyer_id = l.id AND i.estado <> 'Cerrado') AS casos_abiertos
         FROM lawyers l";

    private static function limpiar(array $d): array
    {
        return [
            'nombre'         => texto($d['nombre'] ?? ''),
            'correo'         => strtolower(texto($d['correo'] ?? '')),
            'telefono'       => preg_replace('/[\s-]+/', '', (string) ($d['telefono'] ?? '')),
            'matricula'      => texto($d['matricula'] ?? ''),
            'especialidades' => listaIds($d['especialidades'] ?? []),
        ];
    }

    private static function validar(array $a, ?int $id): array
    {
        $e = [];
        if (!largoEntre($a['nombre'], 3, 100)) {
            $e['nombre'] = 'El nombre debe tener entre 3 y 100 caracteres';
        } elseif (!preg_match('/^[\p{L} .\'-]+$/u', $a['nombre'])) {
            $e['nombre'] = 'El nombre solo puede tener letras y espacios';
        }
        if (!filter_var($a['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($a['correo']) > 120) {
            $e['correo'] = 'El correo no tiene un formato válido';
        } elseif (valorRepetido('lawyers', 'correo', $a['correo'], $id)) {
            $e['correo'] = 'Ya existe un abogado con ese correo';
        }
        if ($a['telefono'] !== '' && !telefonoValido($a['telefono'])) {
            $e['telefono'] = 'Teléfono no válido: celular 09XXXXXXXX o fijo 0XXXXXXXX';
        }
        if (!matriculaValida($a['matricula'])) {
            $e['matricula'] = 'Matrícula no válida. Formato: provincia-año-número (ej. 17-2015-120)';
        } elseif (valorRepetido('lawyers', 'matricula', $a['matricula'], $id)) {
            $e['matricula'] = 'Ya existe un abogado con esa matrícula';
        }
        if (!$a['especialidades']) {
            $e['especialidades'] = 'Selecciona al menos una especialidad';
        } elseif (!existenIds('specialties', $a['especialidades'])) {
            $e['especialidades'] = 'Hay especialidades que no existen';
        }
        // Si se le quita una especialidad, no puede quedarse con casos abiertos que ya no cubre.
        if ($id && !isset($e['especialidades'])) {
            $marcas = implode(',', array_fill(0, count($a['especialidades']), '?'));
            $st = db()->prepare(
                "SELECT t.nombre FROM incidents i JOIN processing_activities t ON t.id = i.activity_id
                 WHERE i.lawyer_id = ? AND i.estado <> 'Cerrado'
                   AND NOT EXISTS (SELECT 1 FROM activity_specialties x
                                   WHERE x.activity_id = i.activity_id AND x.specialty_id IN ($marcas))
                 LIMIT 1"
            );
            $st->execute(array_merge([$id], $a['especialidades']));
            if ($tramite = $st->fetchColumn()) {
                $e['especialidades'] = "Tiene un caso abierto de \"$tramite\" que ya no cubriría con esas especialidades";
            }
        }
        return $e;
    }

    private static function guardarEspecialidades(int $id, array $ids): void
    {
        db()->prepare('DELETE FROM lawyer_specialties WHERE lawyer_id = :id')->execute([':id' => $id]);
        $ins = db()->prepare('INSERT INTO lawyer_specialties (lawyer_id, specialty_id) VALUES (:l, :s)');
        foreach ($ids as $s) {
            $ins->execute([':l' => $id, ':s' => $s]);
        }
    }

    // GET /api/abogados?specialty_id=2
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $sql = self::SELECT_BASE;
        $params = [];
        if ($sp = idQuery('specialty_id')) {
            $sql .= ' WHERE EXISTS (SELECT 1 FROM lawyer_specialties ls WHERE ls.lawyer_id = l.id AND ls.specialty_id = :sp)';
            $params[':sp'] = $sp;
        }
        $st = db()->prepare($sql . ' ORDER BY l.nombre');
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/abogados/{id}
    public static function ver(int $id): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $st = db()->prepare(self::SELECT_BASE . ' WHERE l.id = :id');
        $st->execute([':id' => $id]);
        $fila = $st->fetch();
        if (!$fila) {
            noEncontrado('Abogado');
        }
        $st = db()->prepare('SELECT specialty_id FROM lawyer_specialties WHERE lawyer_id = :id ORDER BY specialty_id');
        $st->execute([':id' => $id]);
        $fila['especialidades_ids'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        responder($fila);
    }

    // POST /api/abogados
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $a = self::limpiar(leerJson());
        if ($e = self::validar($a, null)) {
            datosInvalidos($e);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO lawyers (nombre, correo, telefono, matricula, activo)
                 VALUES (:n, :c, :t, :m, TRUE) RETURNING id'
            );
            $st->execute([
                ':n' => $a['nombre'], ':c' => $a['correo'],
                ':t' => $a['telefono'] !== '' ? $a['telefono'] : null, ':m' => $a['matricula'],
            ]);
            $id = (int) $st->fetchColumn();
            self::guardarEspecialidades($id, $a['especialidades']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['id' => $id, 'mensaje' => 'Abogado registrado'], 201);
    }

    // PUT /api/abogados/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('lawyers', $id)) {
            noEncontrado('Abogado');
        }
        $a = self::limpiar(leerJson());
        if ($e = self::validar($a, $id)) {
            datosInvalidos($e);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE lawyers SET nombre = :n, correo = :c, telefono = :t, matricula = :m WHERE id = :id'
            )->execute([
                ':n' => $a['nombre'], ':c' => $a['correo'],
                ':t' => $a['telefono'] !== '' ? $a['telefono'] : null, ':m' => $a['matricula'], ':id' => $id,
            ]);
            self::guardarEspecialidades($id, $a['especialidades']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        responder(['mensaje' => 'Abogado actualizado']);
    }

    // PUT /api/abogados/{id}/estado
    public static function cambiarEstado(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        $st = db()->prepare(
            "SELECT l.activo, (SELECT COUNT(*) FROM incidents i WHERE i.lawyer_id = l.id AND i.estado <> 'Cerrado') AS abiertos
             FROM lawyers l WHERE l.id = :id"
        );
        $st->execute([':id' => $id]);
        $l = $st->fetch();
        if (!$l) {
            noEncontrado('Abogado');
        }
        if ($l['activo'] && (int) $l['abiertos'] > 0) {
            responder(['error' => "Tiene {$l['abiertos']} caso(s) abierto(s). Reasígnalos o ciérralos antes de desactivarlo"], 409);
        }
        $st = db()->prepare('UPDATE lawyers SET activo = NOT activo WHERE id = :id RETURNING activo');
        $st->execute([':id' => $id]);
        responder(['activo' => (bool) $st->fetchColumn()]);
    }
}