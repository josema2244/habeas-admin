import { Routes } from '@angular/router';
import { Login } from './login';
import { Shell } from './compartido/shell';
import { Dashboard } from './compartido/dashboard';
import { Declaraciones } from './compartido/declaraciones';
import { Incidentes } from './compartido/incidentes';
import { Abogados } from './compartido/abogados';
import { PerfilUsuario } from './compartido/perfil';
import { Usuarios } from './admin/usuarios';
import { Areas } from './admin/areas';
import { Tramites } from './admin/tramites';
import { Temporadas } from './admin/temporadas';
import { Tarifas } from './admin/tarifas';
import { Especialidades } from './admin/especialidades';
import { MiArea } from './responsable/mi-area';
import { MisDeclaraciones } from './responsable/mis-declaraciones';
import { inicioGuard, rolGuard } from './core/guards';
import { ROLES } from './core/config';

export const routes: Routes = [
  { path: 'login', component: Login, title: 'Habeas · Ingreso' },

  // Panel del Administrador: configura todo el sistema.
  {
    path: 'admin',
    component: Shell,
    canActivate: [rolGuard],
    data: { rol: ROLES.admin },
    children: [
      { path: '', component: Dashboard, title: 'Dashboard' },
      { path: 'usuarios', component: Usuarios, title: 'Usuarios' },
      { path: 'areas', component: Areas, title: 'Áreas' },
      { path: 'tramites', component: Tramites, title: 'Trámites' },
      { path: 'temporadas', component: Temporadas, title: 'Temporadas' },
      { path: 'tarifas', component: Tarifas, title: 'Tarifas' },
      { path: 'especialidades', component: Especialidades, title: 'Especialidades' },
      { path: 'abogados', component: Abogados, title: 'Abogados' },
      { path: 'declaraciones', component: Declaraciones, title: 'Declaraciones' },
      { path: 'incidentes', component: Incidentes, title: 'Incidentes' },
      { path: 'perfil', component: PerfilUsuario, title: 'Mi perfil' },
    ],
  },

  // Panel del Oficial de cumplimiento: valida declaraciones y gestiona incidentes.
  {
    path: 'oficial',
    component: Shell,
    canActivate: [rolGuard],
    data: { rol: ROLES.oficial },
    children: [
      { path: '', component: Dashboard, title: 'Dashboard' },
      { path: 'declaraciones', component: Declaraciones, title: 'Revisar declaraciones' },
      { path: 'incidentes', component: Incidentes, title: 'Incidentes' },
      { path: 'abogados', component: Abogados, title: 'Abogados' },
      { path: 'perfil', component: PerfilUsuario, title: 'Mi perfil' },
    ],
  },

  // Panel del Responsable de área: declara el riesgo de los trámites de su área.
  {
    path: 'responsable',
    component: Shell,
    canActivate: [rolGuard],
    data: { rol: ROLES.responsable },
    children: [
      { path: '', component: MiArea, title: 'Mi área' },
      { path: 'declaraciones', component: MisDeclaraciones, title: 'Mis declaraciones' },
      { path: 'incidentes', component: Incidentes, title: 'Incidentes de mi área' },
      { path: 'perfil', component: PerfilUsuario, title: 'Mi perfil' },
    ],
  },

  { path: '', pathMatch: 'full', canActivate: [inicioGuard], children: [] },
  { path: '**', canActivate: [inicioGuard], children: [] },
];