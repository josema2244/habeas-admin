<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../http.php';
require_once __DIR__ . '/../jwt.php';
require_once __DIR__ . '/../models/Riesgo.php';

// Dashboard comparativo: cruza las 14 tablas para una temporada.
// Solo cuentan declaraciones VALIDADAS por el oficial de cumplimiento.
// Los puntajes salen de la vista v_declaraciones_vigentes, que los recalcula
// con las tarifas actuales: así todas las temporadas se comparan con la misma regla.
class DashboardController
{
    // PostgreSQL entrega los decimales como texto en PHP; aquí se convierten a número
    // para que el JSON lleve números (en este controlador no hay cédulas ni teléfonos).
    private static function consulta(string $sql, array $params = []): array
    {
        $st = db()->prepare($sql);
        $st->execute($params);
        $filas = $st->fetchAll();
        foreach ($filas as &$f) {
            foreach ($f as $k => $v) {
                if (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v)) {
                    $f[$k] = $v + 0;
                }
            }
        }
        return $filas;
    }

    // GET /api/dashboard?season_id=3
    public static function ver(): void
    {
        exigirRol([ROL_ADMIN, ROL_OFICIAL]);

        $temporadas = self::consulta(
            "SELECT s.id, s.nombre, s.tipo, s.fecha_inicio, s.fecha_fin,
                    (SELECT COUNT(*) FROM assessments d WHERE d.season_id = s.id AND d.estado = 'Validada') AS validadas
             FROM seasons s ORDER BY s.fecha_inicio DESC"
        );
        if (!$temporadas) {
            responder(['temporadas' => [], 'temporada' => null]);
        }

        // Temporada: la pedida, o la más reciente que ya empezó y tiene declaraciones validadas.
        $sid = idQuery('season_id');
        $temporada = null;
        foreach ($temporadas as $t) {
            $coincide = $sid !== null
                ? (int) $t['id'] === $sid
                : ($t['fecha_inicio'] <= date('Y-m-d') && (int) $t['validadas'] > 0);
            if ($coincide) {
                $temporada = $t;
                break;
            }
        }
        if ($temporada === null) {
            if ($sid !== null) {
                noEncontrado('Temporada');
            }
            $temporada = $temporadas[0];
        }
        $S = (int) $temporada['id'];
        $rango = [':ini' => $temporada['fecha_inicio'], ':fin' => $temporada['fecha_fin']];

        // Temporada anterior del mismo tipo (para comparar).
        $anterior = self::consulta(
            'SELECT id, nombre FROM seasons
             WHERE tipo = :tipo AND fecha_inicio < CAST(:ini AS DATE)
             ORDER BY fecha_inicio DESC LIMIT 1',
            [':tipo' => $temporada['tipo'], ':ini' => $temporada['fecha_inicio']]
        )[0] ?? null;
        $P = $anterior ? (int) $anterior['id'] : 0;

        // 1. Tarjetas de resumen
        $resumen = self::consulta(
            "SELECT COUNT(*) AS declaraciones,
                    COUNT(*) FILTER (WHERE estado = 'Pendiente') AS pendientes,
                    COUNT(*) FILTER (WHERE estado = 'Validada')  AS validadas,
                    COUNT(*) FILTER (WHERE estado = 'Rechazada') AS rechazadas,
                    ROUND(AVG(puntaje) FILTER (WHERE estado = 'Validada'), 1)::float AS promedio,
                    COUNT(*) FILTER (WHERE estado = 'Validada' AND nivel = 'Alto') AS altos,
                    COUNT(*) FILTER (WHERE estado = 'Validada' AND nivel <> nivel_declarado) AS cambian_nivel,
                    COALESCE(SUM(volumen_titulares) FILTER (WHERE estado = 'Validada'), 0) AS titulares
             FROM v_declaraciones_vigentes WHERE season_id = :s",
            [':s' => $S]
        )[0];
        $resumen['incidentes'] = (int) self::consulta(
            'SELECT COUNT(*) AS n FROM incidents i
             JOIN season_activities sa ON sa.activity_id = i.activity_id AND sa.season_id = :s
             WHERE i.fecha BETWEEN CAST(:ini AS DATE) AND CAST(:fin AS DATE)',
            [':s' => $S] + $rango
        )[0]['n'];

        // 2. Ranking de trámites por índice de exposición = puntaje promedio × log10(titulares)
        //    (un trámite de puntaje 50 con 500.000 personas expone más que uno de 50 con 500)
        $ranking = self::consulta(
            "WITH d AS (SELECT * FROM v_declaraciones_vigentes WHERE season_id = :s AND estado = 'Validada')
             SELECT t.id, t.nombre, a.nombre AS area, t.categoria_datos,
                    COUNT(*) AS declaraciones,
                    COUNT(DISTINCT d.user_id) AS evaluadores,
                    ROUND(AVG(d.puntaje), 1)::float AS promedio,
                    MAX(d.puntaje) AS maximo,
                    ROUND(COALESCE(STDDEV_SAMP(d.puntaje), 0), 1)::float AS dispersion,
                    ROUND(AVG(d.volumen_titulares))::bigint AS titulares,
                    ROUND(AVG(d.puntaje) * LOG(AVG(d.volumen_titulares) + 10))::int AS indice_exposicion,
                    (SELECT ROUND(AVG(p.puntaje), 1)::float FROM v_declaraciones_vigentes p
                      WHERE p.activity_id = t.id AND p.season_id = :p AND p.estado = 'Validada') AS promedio_anterior,
                    (SELECT COUNT(*) FROM incidents i
                      WHERE i.activity_id = t.id AND i.fecha BETWEEN CAST(:ini AS DATE) AND CAST(:fin AS DATE)) AS incidentes
             FROM d
             JOIN processing_activities t ON t.id = d.activity_id
             LEFT JOIN areas a ON a.id = t.area_id
             GROUP BY t.id, t.nombre, a.nombre, t.categoria_datos
             ORDER BY indice_exposicion DESC, promedio DESC",
            [':s' => $S, ':p' => $P] + $rango
        );
        $umbrales = Riesgo::tarifas()['UMBRAL'];
        foreach ($ranking as &$r) {
            $r['nivel'] = Riesgo::nivel((int) round($r['promedio']), $umbrales);
            $r['variacion'] = $r['promedio_anterior'] !== null ? round($r['promedio'] - $r['promedio_anterior'], 1) : null;
            // Si dos evaluadores difieren mucho, el problema es de criterio y no de riesgo.
            $r['alerta_dispersion'] = $r['dispersion'] >= 15;
        }
        unset($r);

        // 3. Comparación por área
        $areas = self::consulta(
            "SELECT a.id, a.nombre,
                    COUNT(DISTINCT d.activity_id) AS tramites,
                    COUNT(d.id) AS declaraciones,
                    ROUND(AVG(d.puntaje), 1)::float AS promedio,
                    COUNT(d.id) FILTER (WHERE d.nivel = 'Alto') AS altos,
                    COALESCE(SUM(d.volumen_titulares), 0) AS titulares,
                    (SELECT COUNT(*) FROM incidents i JOIN processing_activities t2 ON t2.id = i.activity_id
                      WHERE t2.area_id = a.id AND i.fecha BETWEEN CAST(:ini AS DATE) AND CAST(:fin AS DATE)) AS incidentes
             FROM areas a
             JOIN v_declaraciones_vigentes d ON d.area_id = a.id AND d.season_id = :s AND d.estado = 'Validada'
             GROUP BY a.id, a.nombre
             ORDER BY promedio DESC",
            [':s' => $S] + $rango
        );

        // 4. Abogados con casos en el rango de la temporada
        $abogados = self::consulta(
            "SELECT l.id, l.nombre,
                    COUNT(i.id) AS casos,
                    COUNT(i.id) FILTER (WHERE i.estado <> 'Cerrado') AS abiertos,
                    STRING_AGG(DISTINCT i.tipo, ', ') AS tipos,
                    (SELECT STRING_AGG(sp.nombre, ', ' ORDER BY sp.nombre) FROM lawyer_specialties ls
                      JOIN specialties sp ON sp.id = ls.specialty_id WHERE ls.lawyer_id = l.id) AS especialidades
             FROM lawyers l
             JOIN incidents i ON i.lawyer_id = l.id AND i.fecha BETWEEN CAST(:ini AS DATE) AND CAST(:fin AS DATE)
             GROUP BY l.id, l.nombre
             ORDER BY casos DESC, l.nombre",
            $rango
        );
        $sinAbogado = (int) self::consulta(
            'SELECT COUNT(*) AS n FROM incidents i
             WHERE i.lawyer_id IS NULL AND i.fecha BETWEEN CAST(:ini AS DATE) AND CAST(:fin AS DATE)',
            $rango
        )[0]['n'];

        // 5. Cobertura legal: especialidades que exigen los trámites de riesgo alto vs. abogados activos
        $cobertura = self::consulta(
            "WITH altos AS (
               SELECT activity_id FROM v_declaraciones_vigentes
               WHERE season_id = :s AND estado = 'Validada'
               GROUP BY activity_id
               HAVING AVG(puntaje) > :medio
             )
             SELECT sp.id, sp.nombre,
                    COUNT(DISTINCT x.activity_id) AS tramites_alto_riesgo,
                    (SELECT COUNT(*) FROM lawyer_specialties ls JOIN lawyers l ON l.id = ls.lawyer_id
                      WHERE ls.specialty_id = sp.id AND l.activo) AS abogados_activos
             FROM specialties sp
             JOIN activity_specialties x ON x.specialty_id = sp.id
             JOIN altos ON altos.activity_id = x.activity_id
             GROUP BY sp.id, sp.nombre
             ORDER BY abogados_activos ASC, tramites_alto_riesgo DESC",
            [':s' => $S, ':medio' => $umbrales['medio_max'] ?? 60]
        );

        // 6. Tendencia histórica: todas las temporadas, en orden
        $tendencia = self::consulta(
            "SELECT s.id, s.nombre, s.tipo, s.fecha_inicio,
                    ROUND(AVG(d.puntaje), 1)::float AS promedio,
                    COUNT(d.id) AS declaraciones,
                    COUNT(d.id) FILTER (WHERE d.nivel = 'Alto') AS altos,
                    (SELECT COUNT(*) FROM incidents i JOIN season_activities sa
                       ON sa.activity_id = i.activity_id AND sa.season_id = s.id
                      WHERE i.fecha BETWEEN s.fecha_inicio AND s.fecha_fin) AS incidentes
             FROM seasons s
             JOIN v_declaraciones_vigentes d ON d.season_id = s.id AND d.estado = 'Validada'
             GROUP BY s.id, s.nombre, s.tipo, s.fecha_inicio
             ORDER BY s.fecha_inicio"
        );

        // 7. Proyección con datos históricos: regresión lineal (mínimos cuadrados) del promedio
        //    de cada trámite en las temporadas del MISMO tipo; estima la próxima temporada de ese tipo.
        $proyeccion = self::consulta(
            "WITH serie AS (
               SELECT d.activity_id,
                      DENSE_RANK() OVER (ORDER BY s.fecha_inicio) AS x,
                      AVG(d.puntaje) AS y
               FROM v_declaraciones_vigentes d JOIN seasons s ON s.id = d.season_id
               WHERE s.tipo = :tipo AND s.fecha_inicio <= CAST(:ini AS DATE) AND d.estado = 'Validada'
               GROUP BY d.activity_id, s.id, s.fecha_inicio
             ), modelo AS (
               SELECT activity_id, COUNT(*) AS puntos, MAX(x) AS ultimo_x,
                      REGR_SLOPE(y, x) AS pendiente, REGR_INTERCEPT(y, x) AS corte
               FROM serie GROUP BY activity_id
             )
             SELECT t.id, t.nombre, m.puntos,
                    ROUND(s.y, 1)::float AS actual,
                    ROUND(COALESCE(m.pendiente, 0)::numeric, 2)::float AS pendiente,
                    ROUND(GREATEST(0, LEAST(100, COALESCE(m.pendiente * (m.ultimo_x + 1) + m.corte, s.y)))::numeric, 1)::float AS proyectado
             FROM modelo m
             JOIN serie s ON s.activity_id = m.activity_id AND s.x = m.ultimo_x
             JOIN processing_activities t ON t.id = m.activity_id
             WHERE m.puntos >= 2
             ORDER BY proyectado DESC",
            [':tipo' => $temporada['tipo'], ':ini' => $temporada['fecha_inicio']]
        );
        foreach ($proyeccion as &$p) {
            $p['nivel_proyectado'] = Riesgo::nivel((int) round($p['proyectado']), $umbrales);
            $p['confiable'] = (int) $p['puntos'] >= 3;
        }
        unset($p);

        responder([
            'temporada'              => $temporada,
            'anterior'               => $anterior,
            'version_reglas'         => Riesgo::version(),
            'umbrales'               => $umbrales,
            'temporadas'             => $temporadas,
            'resumen'                => $resumen,
            'ranking'                => $ranking,
            'areas'                  => $areas,
            'abogados'               => $abogados,
            'incidentes_sin_abogado' => $sinAbogado,
            'cobertura'              => $cobertura,
            'tendencia'              => $tendencia,
            'proyeccion'             => $proyeccion,
        ]);
    }
}