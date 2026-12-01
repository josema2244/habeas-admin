<?php
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/db.php';

// Nombres de los roles tal como están en la tabla roles.
const ROL_ADMIN       = 'Administrador';
const ROL_OFICIAL     = 'Oficial de cumplimiento';
const ROL_RESPONSABLE = 'Responsable de área';

function b64url(string $d): string
{
    return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
}

function b64urlDecode(string $d): string
{
    return base64_decode(strtr($d, '-_', '+/'));
}

// Crea un token firmado (JWT, algoritmo HS256) que dura 2 horas.
function crearToken(array $datos, int $segundos = 7200): string
{
    $cabecera = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $datos['exp'] = time() + $segundos;
    $cuerpo = b64url(json_encode($datos));
    $firma = b64url(hash_hmac('sha256', "$cabecera.$cuerpo", env('JWT_SECRET'), true));
    return "$cabecera.$cuerpo.$firma";
}

function verificarToken(string $token): ?array
{
    $partes = explode('.', $token);
    if (count($partes) !== 3) {
        return null;
    }
    [$cabecera, $cuerpo, $firma] = $partes;
    $esperada = b64url(hash_hmac('sha256', "$cabecera.$cuerpo", env('JWT_SECRET'), true));
    if (!hash_equals($esperada, $firma)) {
        return null;
    }
    $datos = json_decode(b64urlDecode($cuerpo), true);
    if (!is_array($datos) || ($datos['exp'] ?? 0) < time()) {
        return null;
    }
    return $datos;
}

// Middleware: exige un token válido y que el usuario siga activo.
// El rol y el área se leen de la base, así un cambio del administrador
// se aplica de inmediato aunque el token todavía no haya vencido.
function usuarioActual(): array
{
    static $usuario = null;
    if ($usuario !== null) {
        return $usuario;
    }
    $cabecera = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', $cabecera, $m)) {
        responder(['error' => 'Falta el token de acceso'], 401);
    }
    $datos = verificarToken($m[1]);
    if ($datos === null) {
        responder(['error' => 'Token inválido o vencido'], 401);
    }
    $st = db()->prepare(
        'SELECT u.id, u.nombre, u.correo, u.area_id, a.nombre AS area, r.nombre AS rol
         FROM users u
         JOIN roles r ON r.id = u.role_id
         LEFT JOIN areas a ON a.id = u.area_id
         WHERE u.id = :id AND u.activo = TRUE'
    );
    $st->execute([':id' => (int) ($datos['id'] ?? 0)]);
    $fila = $st->fetch();
    if (!$fila) {
        responder(['error' => 'Tu usuario está inactivo o ya no existe'], 401);
    }
    $fila['id'] = (int) $fila['id'];
    $fila['area_id'] = $fila['area_id'] !== null ? (int) $fila['area_id'] : null;
    return $usuario = $fila;
}

// Middleware por rol: solo deja pasar a los roles indicados.
function exigirRol(array $rolesPermitidos): array
{
    $usuario = usuarioActual();
    if (!in_array($usuario['rol'], $rolesPermitidos, true)) {
        responder(['error' => 'No tienes permiso para esta acción'], 403);
    }
    return $usuario;
}