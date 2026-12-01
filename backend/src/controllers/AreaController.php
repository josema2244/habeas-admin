<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class AreaController
{
    // GET /api/areas  (con cuántos usuarios y trámites tiene cada una)
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN]);
        responder(db()->query(
            'SELECT a.id, a.nombre,
                    (SELECT COUNT(*) FROM users u WHERE u.area_id = a.id) AS usuarios,
                    (SELECT COUNT(*) FROM processing_activities t WHERE t.area_id = a.id) AS tramites
             FROM areas a ORDER BY a.nombre'
        )->fetchAll());
    }

    private static function validar(string $nombre, ?int $id): void
    {
        if (!largoEntre($nombre, 3, 100)) {
            datosInvalidos(['nombre' => 'El nombre debe tener entre 3 y 100 caracteres']);
        }
        if (valorRepetido('areas', 'nombre', $nombre, $id)) {
            datosInvalidos(['nombre' => 'Ya existe un área con ese nombre']);
        }
    }

    // POST /api/areas  { "nombre": "..." }
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $nombre = texto(leerJson()['nombre'] ?? '');
        self::validar($nombre, null);
        $st = db()->prepare('INSERT INTO areas (nombre) VALUES (:n) RETURNING id');
        $st->execute([':n' => $nombre]);
        responder(['id' => (int) $st->fetchColumn(), 'mensaje' => 'Área creada'], 201);
    }

    // PUT /api/areas/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('areas', $id)) {
            noEncontrado('Área');
        }
        $nombre = texto(leerJson()['nombre'] ?? '');
        self::validar($nombre, $id);
        db()->prepare('UPDATE areas SET nombre = :n WHERE id = :id')->execute([':n' => $nombre, ':id' => $id]);
        responder(['mensaje' => 'Área actualizada']);
    }

    // DELETE /api/areas/{id}  (solo si nadie la usa)
    public static function eliminar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('areas', $id)) {
            noEncontrado('Área');
        }
        $st = db()->prepare(
            'SELECT (SELECT COUNT(*) FROM users WHERE area_id = :a)
                  + (SELECT COUNT(*) FROM processing_activities WHERE area_id = :b)'
        );
        $st->execute([':a' => $id, ':b' => $id]);
        if ((int) $st->fetchColumn() > 0) {
            responder(['error' => 'No se puede eliminar: el área tiene usuarios o trámites'], 409);
        }
        db()->prepare('DELETE FROM areas WHERE id = :id')->execute([':id' => $id]);
        responder(['mensaje' => 'Área eliminada']);
    }
}