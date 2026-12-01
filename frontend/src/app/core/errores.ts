import { HttpErrorResponse } from '@angular/common/http';

// Lee el error que devuelve el backend: mensaje general y errores por campo.
export function leerError(e: unknown): { mensaje: string; campos: Record<string, string> } {
  const cuerpo = e instanceof HttpErrorResponse ? e.error : null;
  return {
    mensaje: cuerpo?.error ?? 'No se pudo conectar con el servidor',
    campos: cuerpo?.campos ?? {},
  };
}

// Fecha de hoy en formato AAAA-MM-DD (hora local, no UTC).
export function hoy(): string {
  const d = new Date();
  const dos = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;
}