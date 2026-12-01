<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../validators.php';

class EspecialidadController
{
    // GET /api/especialidades
    // "cobertura" compara la demanda (trámites que la exigen) con la oferta (abogados activos).
    public static function listar(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        responder(db()->query(
            'SELECT sp.id, sp.nombre,
                    (SELECT COUNT(*) FROM lawyer_specialties ls JOIN lawyers l ON l.id = ls.lawyer_id
                      WHERE ls.specialty_id = sp.id AND l.activo) AS abogados,
                    (SELECT COUNT(*) FROM activity_specialties x JOIN processing_activities t ON t.id = x.activity_id
                      WHERE x.specialty_id = sp.id AND t.activa) AS tramites
             FROM specialties sp ORDER BY sp.nombre'
        )->fetchAll());
    }

    private static function validar(string $nombre, ?int $id): void
    {
        if (!largoEntre($nombre, 3, 80)) {
            datosInvalidos(['nombre' => 'El nombre debe tener entre 3 y 80 caracteres']);
        }
        if (valorRepetido('specialties', 'nombre', $nombre, $id)) {
            datosInvalidos(['nombre' => 'Ya existe una especialidad con ese nombre']);
        }
    }

    // POST /api/especialidades
    public static function crear(): void
    {
        exigirRol([ROL_ADMIN]);
        $nombre = texto(leerJson()['nombre'] ?? '');
        self::validar($nombre, null);
        $st = db()->prepare('INSERT INTO specialties (nombre) VALUES (:n) RETURNING id');
        $st->execute([':n' => $nombre]);
        responder(['id' => (int) $st->fetchColumn(), 'mensaje' => 'Especialidad creada'], 201);
    }

    // PUT /api/especialidades/{id}
    public static function actualizar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('specialties', $id)) {
            noEncontrado('Especialidad');
        }
        $nombre = texto(leerJson()['nombre'] ?? '');
        self::validar($nombre, $id);
        db()->prepare('UPDATE specialties SET nombre = :n WHERE id = :id')->execute([':n' => $nombre, ':id' => $id]);
        responder(['mensaje' => 'Especialidad actualizada']);
    }

    // DELETE /api/especialidades/{id}  (solo si ningún abogado ni trámite la usa)
    public static function eliminar(int $id): void
    {
        exigirRol([ROL_ADMIN]);
        if (!existeId('specialties', $id)) {
            noEncontrado('Especialidad');
        }
        $st = db()->prepare(
            'SELECT (SELECT COUNT(*) FROM lawyer_specialties WHERE specialty_id = :a)
                  + (SELECT COUNT(*) FROM activity_specialties WHERE specialty_id = :b)'
        );
        $st->execute([':a' => $id, ':b' => $id]);
        if ((int) $st->fetchColumn() > 0) {
            responder(['error' => 'No se puede eliminar: hay abogados o trámites con esta especialidad'], 409);
        }
        db()->prepare('DELETE FROM specialties WHERE id = :id')->execute([':id' => $id]);
        responder(['mensaje' => 'Especialidad eliminada']);
    }
}