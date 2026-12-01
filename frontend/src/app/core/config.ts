// En local (ng serve) usa el backend de la máquina; publicado usa el de Render.
const enLocal = typeof location !== 'undefined' && ['localhost', '127.0.0.1'].includes(location.hostname);

export const API_URL = enLocal ? 'http://localhost:8000' : 'https://habeas-api.onrender.com';

// Nombres de los roles tal como están en la tabla roles.
export const ROLES = {
  admin: 'Administrador',
  oficial: 'Oficial de cumplimiento',
  responsable: 'Responsable de área',
} as const;

// Página de inicio de cada rol.
export const INICIO_POR_ROL: Record<string, string> = {
  [ROLES.admin]: '/admin',
  [ROLES.oficial]: '/oficial',
  [ROLES.responsable]: '/responsable',
};