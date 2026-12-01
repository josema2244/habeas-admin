import { Component, computed, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { ROLES } from '../core/config';

interface Enlace { ruta: string; texto: string; exacto?: boolean; }

// Menú de cada panel. Cada rol solo ve las opciones que el backend le permite usar.
const MENUS: Record<string, Enlace[]> = {
  [ROLES.admin]: [
    { ruta: '/admin', texto: 'Dashboard', exacto: true },
    { ruta: '/admin/usuarios', texto: 'Usuarios' },
    { ruta: '/admin/areas', texto: 'Áreas' },
    { ruta: '/admin/tramites', texto: 'Trámites' },
    { ruta: '/admin/temporadas', texto: 'Temporadas' },
    { ruta: '/admin/tarifas', texto: 'Tarifas' },
    { ruta: '/admin/especialidades', texto: 'Especialidades' },
    { ruta: '/admin/abogados', texto: 'Abogados' },
    { ruta: '/admin/declaraciones', texto: 'Declaraciones' },
    { ruta: '/admin/incidentes', texto: 'Incidentes' },
  ],
  [ROLES.oficial]: [
    { ruta: '/oficial', texto: 'Dashboard', exacto: true },
    { ruta: '/oficial/declaraciones', texto: 'Revisar declaraciones' },
    { ruta: '/oficial/incidentes', texto: 'Incidentes' },
    { ruta: '/oficial/abogados', texto: 'Abogados' },
  ],
  [ROLES.responsable]: [
    { ruta: '/responsable', texto: 'Mi área', exacto: true },
    { ruta: '/responsable/declaraciones', texto: 'Mis declaraciones' },
    { ruta: '/responsable/incidentes', texto: 'Incidentes de mi área' },
  ],
};

@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  template: `
    <header class="barra">
      <strong>Habeas <span class="panel">· {{ auth.rol() }}</span></strong>
      <nav>
        @for (e of menu(); track e.ruta) {
          <a [routerLink]="e.ruta" routerLinkActive="activo" [routerLinkActiveOptions]="{ exact: !!e.exacto }">
            {{ e.texto }}
          </a>
        }
      </nav>
      <span class="usuario">
        <a [routerLink]="rutaPerfil()" routerLinkActive="activo" title="Mi perfil">
          {{ auth.usuario()?.nombre }}
          @if (auth.usuario()?.area) { <small>· {{ auth.usuario()?.area }}</small> }
        </a>
        <button type="button" class="secundario" (click)="auth.logout()">Salir</button>
      </span>
    </header>
    <main class="contenido">
      <router-outlet />
    </main>
  `,
})
export class Shell {
  auth = inject(AuthService);
  menu = computed(() => MENUS[this.auth.rol() ?? ''] ?? []);
  // Cada panel tiene su propia ruta de perfil: /admin/perfil, /oficial/perfil, /responsable/perfil.
  rutaPerfil = computed(() => `${this.auth.inicio()}/perfil`);
}