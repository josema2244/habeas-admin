<?php
// Utilidades compartidas para responder y leer JSON.
function responder($datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function leerJson(): array
{
    $crudo = file_get_contents('php://input');
    $datos = json_decode($crudo, true);
    return is_array($datos) ? $datos : [];
}

// 422 con el mensaje de cada campo que falló.
function datosInvalidos(array $campos): void
{
    responder(['error' => 'Datos inválidos', 'campos' => $campos], 422);
}

function noEncontrado(string $que): void
{
    responder(['error' => "$que no encontrado"], 404);
}

// Lee un id de un parámetro GET (?area_id=3). Devuelve null si no viene.
function idQuery(string $nombre): ?int
{
    $v = $_GET[$nombre] ?? '';
    return preg_match('/^\d+$/', (string) $v) && (int) $v > 0 ? (int) $v : null;
}