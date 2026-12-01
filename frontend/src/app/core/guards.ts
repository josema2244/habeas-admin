import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

// Solo deja entrar a la ruta a quien tenga sesión y el rol que pide la ruta (data.rol).
// Si tiene sesión pero otro rol, lo manda a su propio panel.
// Es solo para la navegación: la seguridad real la aplica el backend en cada endpoint.
export const rolGuard: CanActivateFn = (route) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  if (!auth.token || !auth.usuario()) {
    return router.createUrlTree(['/login']);
  }
  if (auth.rol() === route.data['rol']) {
    return true;
  }
  return router.createUrlTree([auth.inicio()]);
};

// Para la ruta raíz: con sesión va al panel de su rol; sin sesión, al login.
export const inicioGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);
  return router.createUrlTree([auth.token && auth.usuario() ? auth.inicio() : '/login']);
};