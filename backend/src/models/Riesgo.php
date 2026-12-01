<?php
require_once __DIR__ . '/../db.php';

// Modelo del cálculo de riesgo. Es la única parte del sistema que sabe
// convertir una declaración en puntaje y nivel, usando las tarifas vigentes.
class Riesgo
{
    // Relación entre los campos de la declaración y las claves de risk_rates.
    public const RECARGOS = [
        'datos_sensibles'             => 'datos_sensibles',
        'transferencia_internacional' => 'transferencia_internacional',
    ];
    public const DESCUENTOS = [
        'med_cifrado'            => 'cifrado',
        'med_control_acceso'     => 'control_acceso',
        'med_contrato_encargado' => 'contrato_encargado',
    ];

    public static function version(): int
    {
        $v = db()->query('SELECT MAX(version) FROM rules_meta')->fetchColumn();
        return $v ? (int) $v : 1;
    }

    // Tarifas agrupadas: ['BASE' => ['laborales' => 30, ...], 'RECARGO' => [...], ...]
    public static function tarifas(): array
    {
        $tarifas = ['BASE' => [], 'RECARGO' => [], 'DESCUENTO' => [], 'UMBRAL' => []];
        foreach (db()->query('SELECT tipo_regla, clave, valor FROM risk_rates') as $f) {
            $tarifas[$f['tipo_regla']][$f['clave']] = (int) $f['valor'];
        }
        return $tarifas;
    }

    // Devuelve el puntaje (0 a 100), el nivel y el detalle de cómo se calculó.
    public static function calcular(string $categoria, array $d): array
    {
        $t = self::tarifas();
        $detalle = [['concepto' => "Base: $categoria", 'valor' => $t['BASE'][$categoria] ?? 0]];
        $puntaje = $t['BASE'][$categoria] ?? 0;

        foreach (self::RECARGOS as $campo => $clave) {
            if (!empty($d[$campo])) {
                $v = $t['RECARGO'][$clave] ?? 0;
                $puntaje += $v;
                $detalle[] = ['concepto' => "Recargo: $clave", 'valor' => $v];
            }
        }
        foreach (self::DESCUENTOS as $campo => $clave) {
            if (!empty($d[$campo])) {
                $v = $t['DESCUENTO'][$clave] ?? 0;
                $puntaje -= $v;
                $detalle[] = ['concepto' => "Descuento: $clave", 'valor' => -$v];
            }
        }

        $puntaje = max(0, min(100, $puntaje));
        return [
            'puntaje' => $puntaje,
            'nivel'   => self::nivel($puntaje, $t['UMBRAL']),
            'version' => self::version(),
            'detalle' => $detalle,
        ];
    }

    public static function nivel(int $puntaje, array $umbrales): string
    {
        if ($puntaje <= ($umbrales['bajo_max'] ?? 30)) {
            return 'Bajo';
        }
        if ($puntaje <= ($umbrales['medio_max'] ?? 60)) {
            return 'Medio';
        }
        return 'Alto';
    }

    // Temporada de una declaración: la que contiene la fecha y además incluye el trámite.
    // Si ninguna temporada incluye el trámite, se usa la que contiene la fecha.
    public static function temporadaPara(int $activityId, string $fecha): ?int
    {
        $st = db()->prepare(
            'SELECT s.id
             FROM seasons s
             LEFT JOIN season_activities sa ON sa.season_id = s.id AND sa.activity_id = :a
             WHERE CAST(:f AS DATE) BETWEEN s.fecha_inicio AND s.fecha_fin
             ORDER BY (sa.activity_id IS NULL), s.fecha_inicio DESC
             LIMIT 1'
        );
        $st->execute([':a' => $activityId, ':f' => $fecha]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }
}