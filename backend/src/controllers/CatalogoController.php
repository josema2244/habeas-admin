<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';

// Listas para llenar los dropdowns de los formularios.
class CatalogoController
{
    public const TIPOS_TEMPORADA = ['ELECTORAL', 'VIVIENDA', 'TRIBUTARIA', 'EDUCATIVA', 'LABORAL', 'OTRA'];
    public const TIPOS_INCIDENTE = ['Reclamo', 'Demanda', 'Sanción', 'Brecha de seguridad'];
    public const ESTADOS_INCIDENTE = ['Abierto', 'En proceso', 'Cerrado'];

    // GET /api/catalogos/roles
    public static function roles(): void
    {
        exigirRol([ROL_ADMIN]);
        responder(db()->query('SELECT id, nombre FROM roles ORDER BY id')->fetchAll());
    }

    // GET /api/catalogos/areas
    public static function areas(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        responder(db()->query('SELECT id, nombre FROM areas ORDER BY nombre')->fetchAll());
    }

    // GET /api/catalogos/categorias  (categorías de datos = tarifas BASE)
    public static function categorias(): void
    {
        exigirRol([ROL_ADMIN]);
        responder(db()->query(
            "SELECT clave, valor AS base FROM risk_rates WHERE tipo_regla = 'BASE' ORDER BY clave"
        )->fetchAll());
    }

    // GET /api/catalogos/tipos-regla
    public static function tiposRegla(): void
    {
        exigirRol([ROL_ADMIN]);
        responder(db()->query(
            'SELECT DISTINCT tipo_regla FROM risk_rates ORDER BY tipo_regla'
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    // GET /api/catalogos/responsables?area_id=3   (segundo dropdown de la cascada)
    public static function responsables(): void
    {
        exigirRol([ROL_ADMIN]);
        $areaId = idQuery('area_id');
        if ($areaId === null) {
            responder(['error' => 'Falta el área'], 422);
        }
        $st = db()->prepare(
            'SELECT u.id, u.nombre
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.area_id = :area AND u.activo = TRUE AND r.nombre = :rol
             ORDER BY u.nombre'
        );
        $st->execute([':area' => $areaId, ':rol' => ROL_RESPONSABLE]);
        responder($st->fetchAll());
    }

    // GET /api/catalogos/temporadas
    public static function temporadas(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        responder(db()->query(
            "SELECT id, nombre || ' (' || TO_CHAR(fecha_inicio, 'DD/MM/YYYY') || ' - ' || TO_CHAR(fecha_fin, 'DD/MM/YYYY') || ')' AS nombre,
                    tipo, fecha_inicio, fecha_fin
             FROM seasons ORDER BY fecha_inicio DESC"
        )->fetchAll());
    }

    // GET /api/catalogos/tipos-temporada
    public static function tiposTemporada(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        responder(self::TIPOS_TEMPORADA);
    }

    // GET /api/catalogos/especialidades
    public static function especialidades(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        responder(db()->query('SELECT id, nombre FROM specialties ORDER BY nombre')->fetchAll());
    }

    // GET /api/catalogos/incidentes  (tipos y estados de un incidente)
    public static function incidentes(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        responder(['tipos' => self::TIPOS_INCIDENTE, 'estados' => self::ESTADOS_INCIDENTE]);
    }

    // GET /api/catalogos/tramites
    // El responsable de área solo recibe los trámites activos de SU área.
    public static function tramites(): void
    {
        $u = exigirRol([ROL_ADMIN, ROL_OFICIAL, ROL_RESPONSABLE]);
        $sql = 'SELECT t.id, t.nombre, t.categoria_datos, t.area_id, a.nombre AS area
                FROM processing_activities t LEFT JOIN areas a ON a.id = t.area_id
                WHERE t.activa';
        $params = [];
        if ($u['rol'] === ROL_RESPONSABLE) {
            $sql .= ' AND t.area_id = :area';
            $params[':area'] = $u['area_id'] ?? 0;
        } elseif ($area = idQuery('area_id')) {
            $sql .= ' AND t.area_id = :area';
            $params[':area'] = $area;
        }
        $st = db()->prepare($sql . ' ORDER BY t.nombre');
        $st->execute($params);
        responder($st->fetchAll());
    }

    // GET /api/catalogos/abogados?activity_id=4   (cascada trámite -> abogados)
    // Solo abogados activos que cubren al menos una especialidad que exige el trámite.
    // Primero salen los que cubren más especialidades y tienen menos casos abiertos.
    public static function abogadosPorTramite(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);
        $activityId = idQuery('activity_id');
        if ($activityId === null) {
            responder(['error' => 'Falta el trámite'], 422);
        }
        $st = db()->prepare(
            "SELECT l.id, l.nombre,
                    COUNT(DISTINCT ls.specialty_id) AS cubre,
                    (SELECT COUNT(*) FROM activity_specialties x WHERE x.activity_id = :a1) AS requeridas,
                    STRING_AGG(DISTINCT sp.nombre, ', ') AS especialidades,
                    (SELECT COUNT(*) FROM incidents i WHERE i.lawyer_id = l.id AND i.estado <> 'Cerrado') AS casos_abiertos
             FROM lawyers l
             JOIN lawyer_specialties ls ON ls.lawyer_id = l.id
             JOIN activity_specialties x ON x.specialty_id = ls.specialty_id AND x.activity_id = :a2
             JOIN specialties sp ON sp.id = ls.specialty_id
             WHERE l.activo
             GROUP BY l.id, l.nombre
             ORDER BY cubre DESC, casos_abiertos ASC, l.nombre"
        );
        $st->execute([':a1' => $activityId, ':a2' => $activityId]);
        responder($st->fetchAll());
    }
}