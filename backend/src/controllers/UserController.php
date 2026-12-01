<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class UserController
{
    private const SELECT_BASE =
        'SELECT u.id, u.nombre, u.correo, u.cedula, u.activo, u.role_id, r.nombre AS rol,
                u.area_id, a.nombre AS area,
                (SELECT COUNT(*) FROM processing_activities t WHERE t.responsable_id = u.id) AS tramites,
                (SELECT COUNT(*) FROM assessments d WHERE d.user_id = u.id) AS declaraciones
         FROM users u
         JOIN roles r ON r.id = u.role_id
         LEFT JOIN areas a ON a.id = u.area_id';

    private static function enmascarar(string $cedula): string
    {
        return substr($cedula, 0, 2) . '******' . substr($cedula, -2);
    }

    // GET /api/usuarios?area_id=1&role_id=3
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN]);
        $where = [];
        $params = [];
        if ($area = idQuery('area_id')) {
            $where[] = 'u.area_id = :area_id';
            $params[':area_id'] = $area;
        }
        if ($rol = idQuery('role_id')) {
            $where[] = 'u.role_id = :role_id';
            $params[':role_id'] = $rol;
        }
        $sql = self::SELECT_BASE . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY u.nombre';
        $st = db()->prepare($sql);
        $st->execute($params);
        $filas = $st->fetchAll();
        // En el listado la cédula va enmascarada (dato sensible).
        foreach ($filas as &$f) {
            $f['cedula'] = $f['cedula'] ? self::enmascarar($f['cedula']) : null;
        }
        responder($filas);
    }

    // GET /api/usuarios/{id}  (la cédula completa solo sale en el detalle)
    public static function ver(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        $st = db()->prepare(self::SELECT_BASE . ' WHERE u.id = :id');
        $st->execute([':id' => $id]);
        $usuario = $st->fetch();
        if (!$usuario) {
            noEncontrado('Usuario');
        }
        responder($usuario);
    }

    // POST /api/usuarios
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $u = limpiarUsuario(leerJson());
        $errores = validarUsuario($u, true);
        if ($errores) {
            datosInvalidos($errores);
        }

        $st = db()->prepare(
            'INSERT INTO users (role_id, nombre, correo, password_hash, area_id, cedula, activo)
             VALUES (:role_id, :nombre, :correo, :hash, :area_id, :cedula, TRUE)
             RETURNING id'
        );
        $st->execute([
            ':role_id' => $u['role_id'],
            ':nombre'  => $u['nombre'],
            ':correo'  => $u['correo'],
            ':hash'    => password_hash($u['password'], PASSWORD_BCRYPT),
            ':area_id' => $u['area_id'],
            ':cedula'  => $u['cedula'],
        ]);
        responder(['id' => (int) $st->fetchColumn(), 'mensaje' => 'Usuario creado'], 201);
    }

    // PUT /api/usuarios/{id}  (la contraseña es opcional al editar)
    public static function actualizar(int $id): void
    {
        $admin = exigirRol([ROL_ADMIN]);
        if (!existeId('users', $id)) {
            noEncontrado('Usuario');
        }
        $u = limpiarUsuario(leerJson());
        $errores = validarUsuario($u, false, $id, $admin['id']);
        if ($errores) {
            datosInvalidos($errores);
        }

        $sql = 'UPDATE users SET role_id = :role_id, nombre = :nombre, correo = :correo,
                       area_id = :area_id, cedula = :cedula';
        $params = [
            ':role_id' => $u['role_id'],
            ':nombre'  => $u['nombre'],
            ':correo'  => $u['correo'],
            ':area_id' => $u['area_id'],
            ':cedula'  => $u['cedula'],
            ':id'      => $id,
        ];
        if ($u['password'] !== '') {
            $sql .= ', password_hash = :hash';
            $params[':hash'] = password_hash($u['password'], PASSWORD_BCRYPT);
        }
        db()->prepare($sql . ' WHERE id = :id')->execute($params);
        responder(['mensaje' => 'Usuario actualizado']);
    }

    // PUT /api/usuarios/{id}/estado  (activa o desactiva; no se borra para no perder el historial)
    public static function cambiarEstado(int $id): void
    {
        $admin = exigirRol([ROL_ADMIN]);
        if ($admin['id'] === $id) {
            responder(['error' => 'No puedes desactivar tu propio usuario'], 422);
        }
        $st = db()->prepare('SELECT activo FROM users WHERE id = :id');
        $st->execute([':id' => $id]);
        $activo = $st->fetchColumn();
        if ($activo === false) {
            noEncontrado('Usuario');
        }
        if ($activo) {
            $st = db()->prepare('SELECT COUNT(*) FROM processing_activities WHERE responsable_id = :id AND activa');
            $st->execute([':id' => $id]);
            $n = (int) $st->fetchColumn();
            if ($n > 0) {
                responder(['error' => "Es responsable de $n trámite(s) activo(s). Reasígnalos antes de desactivarlo"], 409);
            }
        }
        $st = db()->prepare('UPDATE users SET activo = NOT activo WHERE id = :id RETURNING activo');
        $st->execute([':id' => $id]);
        responder(['activo' => (bool) $st->fetchColumn()]);
    }
}