<?php
require_once __DIR__ . '/http.php';

// Enrutador simple: cada ruta es método + patrón + función del controlador.
// Los grupos (\d+) del patrón se pasan como parámetros enteros.
class Router
{
    private array $rutas = [];

    public function get(string $patron, callable $accion): void    { $this->agregar('GET', $patron, $accion); }
    public function post(string $patron, callable $accion): void   { $this->agregar('POST', $patron, $accion); }
    public function put(string $patron, callable $accion): void    { $this->agregar('PUT', $patron, $accion); }
    public function delete(string $patron, callable $accion): void { $this->agregar('DELETE', $patron, $accion); }

    private function agregar(string $metodo, string $patron, callable $accion): void
    {
        $this->rutas[] = [$metodo, '#^' . $patron . '$#', $accion];
    }

    public function despachar(string $metodo, string $ruta): void
    {
        $existeRuta = false;
        foreach ($this->rutas as [$m, $regex, $accion]) {
            if (!preg_match($regex, $ruta, $coincidencias)) {
                continue;
            }
            $existeRuta = true;
            if ($m !== $metodo) {
                continue;
            }
            $parametros = array_map('intval', array_slice($coincidencias, 1));
            $accion(...$parametros);
            return;
        }
        if ($existeRuta) {
            responder(['error' => 'Método no permitido'], 405);
        }
        responder(['error' => 'Ruta no encontrada'], 404);
    }
}