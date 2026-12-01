<?php
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/http.php';
require_once __DIR__ . '/../src/jwt.php';
require_once __DIR__ . '/../src/router.php';
foreach (glob(__DIR__ . '/../src/controllers/*.php') as $controlador) {
    require_once $controlador;
}

// CORS: permite que Angular llame a este backend (dominio configurado en .env).
header('Access-Control-Allow-Origin: ' . env('CORS_ORIGIN', 'http://localhost:4200'));
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$r = new Router();

// Estado del servidor
$r->get('/health', function () {
    $pdo = db();
    $tablas = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'"
    )->fetchColumn();
    responder(['estado' => 'OK', 'tablas' => (int) $tablas]);
});

// Autenticación
$r->post('/api/login', [AuthController::class, 'login']);
$r->get('/api/me', [AuthController::class, 'me']);
$r->get('/api/perfil', [AuthController::class, 'perfil']);
$r->put('/api/perfil', [AuthController::class, 'actualizarPerfil']);
$r->put('/api/perfil/password', [AuthController::class, 'cambiarPassword']);

// Catálogos para los dropdowns
$r->get('/api/catalogos/roles', [CatalogoController::class, 'roles']);
$r->get('/api/catalogos/areas', [CatalogoController::class, 'areas']);
$r->get('/api/catalogos/categorias', [CatalogoController::class, 'categorias']);
$r->get('/api/catalogos/tipos-regla', [CatalogoController::class, 'tiposRegla']);
$r->get('/api/catalogos/responsables', [CatalogoController::class, 'responsables']);
$r->get('/api/catalogos/temporadas', [CatalogoController::class, 'temporadas']);
$r->get('/api/catalogos/tipos-temporada', [CatalogoController::class, 'tiposTemporada']);
$r->get('/api/catalogos/especialidades', [CatalogoController::class, 'especialidades']);
$r->get('/api/catalogos/incidentes', [CatalogoController::class, 'incidentes']);
$r->get('/api/catalogos/tramites', [CatalogoController::class, 'tramites']);
$r->get('/api/catalogos/abogados', [CatalogoController::class, 'abogadosPorTramite']);

// Usuarios (users + roles + areas)
$r->get('/api/usuarios', [UserController::class, 'listar']);
$r->post('/api/usuarios', [UserController::class, 'crear']);
$r->get('/api/usuarios/(\d+)', [UserController::class, 'ver']);
$r->put('/api/usuarios/(\d+)', [UserController::class, 'actualizar']);
$r->put('/api/usuarios/(\d+)/estado', [UserController::class, 'cambiarEstado']);

// Áreas
$r->get('/api/areas', [AreaController::class, 'listar']);
$r->post('/api/areas', [AreaController::class, 'crear']);
$r->put('/api/areas/(\d+)', [AreaController::class, 'actualizar']);
$r->delete('/api/areas/(\d+)', [AreaController::class, 'eliminar']);

// Trámites (processing_activities + activity_specialties + season_activities)
$r->get('/api/tramites', [TramiteController::class, 'listar']);
$r->post('/api/tramites', [TramiteController::class, 'crear']);
$r->get('/api/tramites/(\d+)', [TramiteController::class, 'ver']);
$r->put('/api/tramites/(\d+)', [TramiteController::class, 'actualizar']);
$r->put('/api/tramites/(\d+)/estado', [TramiteController::class, 'cambiarEstado']);

// Tarifas de riesgo (risk_rates + rules_meta)
$r->get('/api/tarifas', [TarifaController::class, 'listar']);
$r->put('/api/tarifas/(\d+)', [TarifaController::class, 'actualizar']);

// Temporadas (seasons + season_activities)
$r->get('/api/temporadas', [TemporadaController::class, 'listar']);
$r->post('/api/temporadas', [TemporadaController::class, 'crear']);
$r->get('/api/temporadas/(\d+)', [TemporadaController::class, 'ver']);
$r->put('/api/temporadas/(\d+)', [TemporadaController::class, 'actualizar']);
$r->delete('/api/temporadas/(\d+)', [TemporadaController::class, 'eliminar']);

// Especialidades
$r->get('/api/especialidades', [EspecialidadController::class, 'listar']);
$r->post('/api/especialidades', [EspecialidadController::class, 'crear']);
$r->put('/api/especialidades/(\d+)', [EspecialidadController::class, 'actualizar']);
$r->delete('/api/especialidades/(\d+)', [EspecialidadController::class, 'eliminar']);

// Abogados (lawyers + lawyer_specialties)
$r->get('/api/abogados', [AbogadoController::class, 'listar']);
$r->post('/api/abogados', [AbogadoController::class, 'crear']);
$r->get('/api/abogados/(\d+)', [AbogadoController::class, 'ver']);
$r->put('/api/abogados/(\d+)', [AbogadoController::class, 'actualizar']);
$r->put('/api/abogados/(\d+)/estado', [AbogadoController::class, 'cambiarEstado']);

// Declaraciones de riesgo (assessments)
$r->get('/api/declaraciones', [DeclaracionController::class, 'listar']);
$r->post('/api/declaraciones', [DeclaracionController::class, 'crear']);
$r->post('/api/declaraciones/simular', [DeclaracionController::class, 'simular']);
$r->get('/api/declaraciones/(\d+)', [DeclaracionController::class, 'ver']);
$r->put('/api/declaraciones/(\d+)', [DeclaracionController::class, 'actualizar']);
$r->delete('/api/declaraciones/(\d+)', [DeclaracionController::class, 'eliminar']);
$r->put('/api/declaraciones/(\d+)/revision', [DeclaracionController::class, 'revisar']);
$r->get('/api/mi-resumen', [DeclaracionController::class, 'miResumen']);

// Incidentes
$r->get('/api/incidentes', [IncidenteController::class, 'listar']);
$r->post('/api/incidentes', [IncidenteController::class, 'crear']);
$r->get('/api/incidentes/(\d+)', [IncidenteController::class, 'ver']);
$r->put('/api/incidentes/(\d+)', [IncidenteController::class, 'actualizar']);

// Dashboard comparativo
$r->get('/api/dashboard', [DashboardController::class, 'ver']);

$metodo = $_SERVER['REQUEST_METHOD'];
$ruta = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

try {
    $r->despachar($metodo, $ruta);
} catch (PDOException $e) {
    // Errores de la base traducidos a mensajes entendibles (sin mostrar el SQL).
    $estado = $e->getCode();
    if ($estado === '23505') {
        responder(['error' => 'Ya existe un registro con esos datos'], 409);
    }
    if ($estado === '23503') {
        responder(['error' => 'El registro está relacionado con otros datos y no se puede modificar así'], 409);
    }
    if ($estado === '23514' || $estado === '22P02' || $estado === '22007' || $estado === '22008') {
        responder(['error' => 'Algún dato no cumple las reglas de la base de datos'], 422);
    }
    error_log('[habeas] ' . $e->getMessage());
    responder(['error' => 'Error interno del servidor'], 500);
} catch (Throwable $e) {
    error_log('[habeas] ' . $e->getMessage());
    responder(['error' => 'Error interno del servidor'], 500);
}