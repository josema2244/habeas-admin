<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';

/* ---------------------------------------------------------------
 * Validaciones generales (se usan en todos los controladores)
 * ------------------------------------------------------------- */

function texto($v): string
{
    return trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
}

function largoEntre(string $v, int $min, int $max): bool
{
    $n = mb_strlen($v);
    return $n >= $min && $n <= $max;
}

function entero($v): ?int
{
    if (is_int($v)) {
        return $v;
    }
    if (is_string($v) && preg_match('/^-?\d+$/', trim($v))) {
        return (int) trim($v);
    }
    return null;
}

function booleano($v): bool
{
    return $v === true || $v === 1 || $v === '1' || $v === 'true';
}

// Fecha con formato AAAA-MM-DD y que exista en el calendario.
function fechaValida(string $f): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    return $d !== false && $d->format('Y-m-d') === $f;
}

// Lista de ids sin repetidos (para las tablas intermedias N:M).
function listaIds($v): array
{
    if (!is_array($v)) {
        return [];
    }
    $ids = [];
    foreach ($v as $x) {
        $n = entero($x);
        if ($n !== null && $n > 0) {
            $ids[$n] = $n;
        }
    }
    return array_values($ids);
}

// Tablas a las que se puede preguntar si existe un id (evita inyección en el nombre).
const TABLAS_PERMITIDAS = [
    'areas', 'roles', 'users', 'processing_activities', 'seasons',
    'specialties', 'lawyers', 'risk_rates', 'assessments', 'incidents',
];

function existeId(string $tabla, ?int $id, string $condicion = ''): bool
{
    if ($id === null || $id <= 0 || !in_array($tabla, TABLAS_PERMITIDAS, true)) {
        return false;
    }
    $st = db()->prepare("SELECT 1 FROM $tabla WHERE id = :id" . ($condicion ? " AND $condicion" : ''));
    $st->execute([':id' => $id]);
    return (bool) $st->fetchColumn();
}

// Verifica que TODOS los ids de la lista existan en la tabla.
function existenIds(string $tabla, array $ids): bool
{
    if (!$ids) {
        return true;
    }
    if (!in_array($tabla, TABLAS_PERMITIDAS, true)) {
        return false;
    }
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT COUNT(*) FROM $tabla WHERE id IN ($marcas)");
    $st->execute($ids);
    return (int) $st->fetchColumn() === count($ids);
}

// ¿Ya hay otra fila con ese valor? (para campos únicos, sin distinguir mayúsculas)
function valorRepetido(string $tabla, string $columna, string $valor, ?int $idExcluir = null): bool
{
    $permitidas = [
        'users'                 => ['correo', 'cedula'],
        'areas'                 => ['nombre'],
        'specialties'           => ['nombre'],
        'seasons'               => ['nombre'],
        'lawyers'               => ['correo', 'matricula'],
        'processing_activities' => ['nombre'],
    ];
    if (!in_array($columna, $permitidas[$tabla] ?? [], true)) {
        throw new InvalidArgumentException('Columna no permitida');
    }
    $sql = "SELECT 1 FROM $tabla WHERE LOWER($columna) = LOWER(:v)" . ($idExcluir ? ' AND id <> :id' : '');
    $params = [':v' => $valor];
    if ($idExcluir) {
        $params[':id'] = $idExcluir;
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return (bool) $st->fetchColumn();
}

/* ---------------------------------------------------------------
 * Datos de personas (Ecuador)
 * ------------------------------------------------------------- */

// Valida una cédula ecuatoriana de persona natural (módulo 10).
function cedulaValida(string $c): bool
{
    if (!preg_match('/^\d{10}$/', $c)) {
        return false;
    }
    $provincia = (int) substr($c, 0, 2);
    if ($provincia < 1 || ($provincia > 24 && $provincia !== 30)) {
        return false;
    }
    if ((int) $c[2] > 5) {
        return false;
    }
    $suma = 0;
    for ($i = 0; $i < 9; $i++) {
        $d = (int) $c[$i] * ($i % 2 === 0 ? 2 : 1);
        if ($d > 9) {
            $d -= 9;
        }
        $suma += $d;
    }
    $verificador = (10 - ($suma % 10)) % 10;
    return $verificador === (int) $c[9];
}

// Celular (09 + 8 dígitos) o fijo (0 + código de provincia 2-7 + 7 dígitos).
function telefonoValido(string $t): bool
{
    return (bool) preg_match('/^(09\d{8}|0[2-7]\d{7})$/', $t);
}

// Matrícula del Foro de Abogados: provincia-año-número, por ejemplo 17-2015-120.
function matriculaValida(string $m): bool
{
    if (!preg_match('/^(\d{2})-(\d{4})-(\d{1,5})$/', $m, $p)) {
        return false;
    }
    $provincia = (int) $p[1];
    $anio = (int) $p[2];
    return $provincia >= 1 && ($provincia <= 24 || $provincia === 30)
        && $anio >= 1950 && $anio <= (int) date('Y');
}

// Mínimo 8 caracteres, con al menos una letra y un número.
function passwordValida(string $p): bool
{
    return strlen($p) >= 8 && strlen($p) <= 72 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p);
}

/* ---------------------------------------------------------------
 * Usuarios
 * ------------------------------------------------------------- */

function limpiarUsuario(array $d): array
{
    return [
        'nombre'   => texto($d['nombre'] ?? ''),
        'correo'   => strtolower(texto($d['correo'] ?? '')),
        'cedula'   => preg_replace('/\s+/', '', (string) ($d['cedula'] ?? '')),
        'password' => (string) ($d['password'] ?? ''),
        'role_id'  => entero($d['role_id'] ?? null) ?? 0,
        'area_id'  => entero($d['area_id'] ?? null),
    ];
}

// Devuelve un arreglo campo => mensaje. Vacío significa que todo es válido.
function validarUsuario(array $u, bool $esNuevo, ?int $idActual = null, ?int $idQuienEdita = null): array
{
    $e = [];

    if (!largoEntre($u['nombre'], 3, 100)) {
        $e['nombre'] = 'El nombre debe tener entre 3 y 100 caracteres';
    } elseif (!preg_match('/^[\p{L} .\'-]+$/u', $u['nombre'])) {
        $e['nombre'] = 'El nombre solo puede tener letras y espacios';
    }

    if (!filter_var($u['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($u['correo']) > 120) {
        $e['correo'] = 'El correo no tiene un formato válido';
    } elseif (valorRepetido('users', 'correo', $u['correo'], $idActual)) {
        $e['correo'] = 'Ya existe un usuario con ese correo';
    }

    if (!cedulaValida($u['cedula'])) {
        $e['cedula'] = 'La cédula no es válida';
    } elseif (valorRepetido('users', 'cedula', $u['cedula'], $idActual)) {
        $e['cedula'] = 'Ya existe un usuario con esa cédula';
    }

    if ($esNuevo || $u['password'] !== '') {
        if (!passwordValida($u['password'])) {
            $e['password'] = 'La contraseña debe tener entre 8 y 72 caracteres, con letras y números';
        }
    }

    // La clave foránea debe existir: no se acepta cualquier número.
    $st = db()->prepare('SELECT nombre FROM roles WHERE id = :id');
    $st->execute([':id' => $u['role_id']]);
    $rolNombre = $st->fetchColumn();
    if ($rolNombre === false) {
        $e['role_id'] = 'Selecciona un rol válido';
    }

    if ($u['area_id'] !== null && !existeId('areas', $u['area_id'])) {
        $e['area_id'] = 'Selecciona un área válida';
    } elseif ($u['area_id'] === null && $rolNombre === ROL_RESPONSABLE) {
        $e['area_id'] = 'El responsable de área debe tener un área';
    }

    if ($idActual !== null && $idActual === $idQuienEdita && $rolNombre !== ROL_ADMIN) {
        $e['role_id'] = 'No puedes quitarte a ti mismo el rol de Administrador';
    }

    // Si ya es responsable de trámites, no puede cambiar de área ni dejar de ser responsable.
    if ($idActual !== null && !isset($e['area_id']) && !isset($e['role_id'])) {
        if ($rolNombre !== ROL_RESPONSABLE) {
            $st = db()->prepare('SELECT COUNT(*) FROM processing_activities WHERE responsable_id = :id');
            $st->execute([':id' => $idActual]);
        } else {
            $st = db()->prepare(
                'SELECT COUNT(*) FROM processing_activities
                 WHERE responsable_id = :id AND area_id IS DISTINCT FROM CAST(:area AS INT)'
            );
            $st->execute([':id' => $idActual, ':area' => $u['area_id']]);
        }
        $n = (int) $st->fetchColumn();
        if ($n > 0) {
            $e['area_id'] = "Es responsable de $n trámite(s) de su área actual. Reasígnalos antes de cambiarle el área o el rol";
        }
    }

    return $e;
}