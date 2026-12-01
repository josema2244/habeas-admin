<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class AuthController
{
    // POST /api/login  { "correo": "...", "password": "..." }
    public static function login(): void
    {
        $datos = leerJson();
        $correo = trim((string) ($datos['correo'] ?? ''));
        $password = (string) ($datos['password'] ?? '');

        if ($correo === '' || $password === '') {
            responder(['error' => 'Correo y contraseña son obligatorios'], 422);
        }

        $st = db()->prepare(
            'SELECT u.id, u.nombre, u.correo, u.password_hash, u.activo, r.nombre AS rol, a.nombre AS area
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN areas a ON a.id = u.area_id
             WHERE LOWER(u.correo) = LOWER(:correo)'
        );
        $st->execute([':correo' => $correo]);
        $usuario = $st->fetch();

        // Mismo mensaje para correo o clave incorrectos (no revela cuál falló).
        if (!$usuario || !$usuario['activo'] || !password_verify($password, $usuario['password_hash'])) {
            responder(['error' => 'Credenciales incorrectas'], 401);
        }

        $token = crearToken([
            'id'     => (int) $usuario['id'],
            'nombre' => $usuario['nombre'],
            'rol'    => $usuario['rol'],
        ]);

        responder([
            'token'   => $token,
            'usuario' => [
                'id'     => (int) $usuario['id'],
                'nombre' => $usuario['nombre'],
                'correo' => $usuario['correo'],
                'rol'    => $usuario['rol'],
                'area'   => $usuario['area'],
            ],
        ]);
    }

    // GET /api/me  (requiere token)
    public static function me(): void
    {
        responder(usuarioActual());
    }

    // GET /api/perfil  (cualquier usuario con sesión: solo ve el suyo)
    public static function perfil(): void
    {
        $yo = usuarioActual();
        $st = db()->prepare(
            'SELECT u.id, u.nombre, u.correo, u.cedula, r.nombre AS rol, a.nombre AS area,
                    (SELECT COUNT(*) FROM assessments d WHERE d.user_id = u.id) AS declaraciones,
                    (SELECT COUNT(*) FROM processing_activities t WHERE t.responsable_id = u.id AND t.activa = TRUE) AS tramites,
                    (SELECT COUNT(*) FROM assessments d WHERE d.revisado_por = u.id) AS revisadas,
                    (SELECT COUNT(*) FROM incidents i WHERE i.registrado_por = u.id) AS incidentes_registrados
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN areas a ON a.id = u.area_id
             WHERE u.id = :id'
        );
        $st->execute([':id' => $yo['id']]);
        $p = $st->fetch();
        if (!$p) {
            noEncontrado('Usuario');
        }
        // La cédula siempre va enmascarada, también en el perfil propio.
        $p['cedula'] = $p['cedula'] ? substr($p['cedula'], 0, 2) . '******' . substr($p['cedula'], -2) : null;
        foreach (['id', 'declaraciones', 'tramites', 'revisadas', 'incidentes_registrados'] as $k) {
            $p[$k] = (int) $p[$k];
        }
        responder($p);
    }

    // PUT /api/perfil  { "nombre": "..." }
    // Solo se puede cambiar el nombre: correo, rol y área los define el administrador.
    public static function actualizarPerfil(): void
    {
        $yo = usuarioActual();
        $nombre = texto(leerJson()['nombre'] ?? '');

        $errores = [];
        if (!largoEntre($nombre, 3, 100)) {
            $errores['nombre'] = 'El nombre debe tener entre 3 y 100 caracteres';
        } elseif (!preg_match('/^[\p{L} .\'-]+$/u', $nombre)) {
            $errores['nombre'] = 'El nombre solo puede tener letras y espacios';
        }
        if ($errores) {
            datosInvalidos($errores);
        }

        $st = db()->prepare('UPDATE users SET nombre = :nombre WHERE id = :id');
        $st->execute([':nombre' => $nombre, ':id' => $yo['id']]);
        responder(['mensaje' => 'Perfil actualizado', 'nombre' => $nombre]);
    }

    // PUT /api/perfil/password  { "actual": "...", "nueva": "...", "confirmar": "..." }
    public static function cambiarPassword(): void
    {
        $yo = usuarioActual();
        $d = leerJson();
        $actual = (string) ($d['actual'] ?? '');
        $nueva = (string) ($d['nueva'] ?? '');
        $confirmar = (string) ($d['confirmar'] ?? '');

        $st = db()->prepare('SELECT password_hash FROM users WHERE id = :id');
        $st->execute([':id' => $yo['id']]);
        $hash = (string) $st->fetchColumn();

        $errores = [];
        if ($actual === '' || !password_verify($actual, $hash)) {
            $errores['actual'] = 'La contraseña actual no es correcta';
        }
        if (!passwordValida($nueva)) {
            $errores['nueva'] = 'La contraseña debe tener entre 8 y 72 caracteres, con letras y números';
        } elseif ($actual !== '' && hash_equals($actual, $nueva)) {
            $errores['nueva'] = 'La nueva contraseña debe ser distinta de la actual';
        }
        if ($nueva !== $confirmar) {
            $errores['confirmar'] = 'La confirmación no coincide con la nueva contraseña';
        }
        if ($errores) {
            datosInvalidos($errores);
        }

        $st = db()->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $st->execute([':hash' => password_hash($nueva, PASSWORD_BCRYPT), ':id' => $yo['id']]);
        responder(['mensaje' => 'Contraseña actualizada']);
    }
}