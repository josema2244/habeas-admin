import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { API_URL } from './config';
import {
  AbogadoFila, AbogadoRecomendado, AreaFila, CatalogoIncidentes, Categoria, Dashboard, Declaracion,
  EspecialidadFila, Incidente, MiResumen, Opcion, Perfil, Respuesta, RespuestaTarifas, Simulacion,
  TemporadaFila, TemporadaOpcion, TramiteFila, TramiteOpcion, UsuarioFila,
} from './modelos';

// Filtros opcionales: solo se mandan los que tienen valor.
type Filtros = Record<string, string | number | null | undefined>;

@Injectable({ providedIn: 'root' })
export class ApiService {
  private http = inject(HttpClient);

  private u(ruta: string): string {
    return `${API_URL}${ruta}`;
  }

  private params(f: Filtros = {}): HttpParams {
    let p = new HttpParams();
    for (const [k, v] of Object.entries(f)) {
      if (v !== null && v !== undefined && v !== '') {
        p = p.set(k, String(v));
      }
    }
    return p;
  }

  // Catálogos (dropdowns)
  roles() { return this.http.get<Opcion[]>(this.u('/api/catalogos/roles')); }
  areas() { return this.http.get<Opcion[]>(this.u('/api/catalogos/areas')); }
  categorias() { return this.http.get<Categoria[]>(this.u('/api/catalogos/categorias')); }
  tiposRegla() { return this.http.get<string[]>(this.u('/api/catalogos/tipos-regla')); }
  responsables(areaId: number) {
    return this.http.get<Opcion[]>(this.u('/api/catalogos/responsables'), { params: this.params({ area_id: areaId }) });
  }
  temporadasCatalogo() { return this.http.get<TemporadaOpcion[]>(this.u('/api/catalogos/temporadas')); }
  tiposTemporada() { return this.http.get<string[]>(this.u('/api/catalogos/tipos-temporada')); }
  especialidadesCatalogo() { return this.http.get<Opcion[]>(this.u('/api/catalogos/especialidades')); }
  catalogoIncidentes() { return this.http.get<CatalogoIncidentes>(this.u('/api/catalogos/incidentes')); }
  tramitesCatalogo(areaId?: number | null) {
    return this.http.get<TramiteOpcion[]>(this.u('/api/catalogos/tramites'), { params: this.params({ area_id: areaId }) });
  }
  abogadosPorTramite(activityId: number) {
    return this.http.get<AbogadoRecomendado[]>(this.u('/api/catalogos/abogados'), {
      params: this.params({ activity_id: activityId }),
    });
  }

  // Perfil propio
  perfil() { return this.http.get<Perfil>(this.u('/api/perfil')); }
  actualizarPerfil(datos: { nombre: string }) {
    return this.http.put<Respuesta & { nombre: string }>(this.u('/api/perfil'), datos);
  }
  cambiarPassword(datos: { actual: string; nueva: string; confirmar: string }) {
    return this.http.put<Respuesta>(this.u('/api/perfil/password'), datos);
  }

  // Usuarios
  usuarios(f: Filtros = {}) { return this.http.get<UsuarioFila[]>(this.u('/api/usuarios'), { params: this.params(f) }); }
  usuario(id: number) { return this.http.get<UsuarioFila>(this.u(`/api/usuarios/${id}`)); }
  crearUsuario(datos: object) { return this.http.post<Respuesta>(this.u('/api/usuarios'), datos); }
  actualizarUsuario(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/usuarios/${id}`), datos); }
  estadoUsuario(id: number) { return this.http.put<{ activo: boolean }>(this.u(`/api/usuarios/${id}/estado`), {}); }

  // Áreas
  areasDetalle() { return this.http.get<AreaFila[]>(this.u('/api/areas')); }
  crearArea(datos: object) { return this.http.post<Respuesta>(this.u('/api/areas'), datos); }
  actualizarArea(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/areas/${id}`), datos); }
  eliminarArea(id: number) { return this.http.delete<Respuesta>(this.u(`/api/areas/${id}`)); }

  // Tarifas
  tarifas(tipo?: string) { return this.http.get<RespuestaTarifas>(this.u('/api/tarifas'), { params: this.params({ tipo }) }); }
  actualizarTarifa(id: number, valor: number | null) {
    return this.http.put<Respuesta>(this.u(`/api/tarifas/${id}`), { valor });
  }

  // Trámites
  tramites(f: Filtros = {}) { return this.http.get<TramiteFila[]>(this.u('/api/tramites'), { params: this.params(f) }); }
  tramite(id: number) { return this.http.get<TramiteFila>(this.u(`/api/tramites/${id}`)); }
  crearTramite(datos: object) { return this.http.post<Respuesta>(this.u('/api/tramites'), datos); }
  actualizarTramite(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/tramites/${id}`), datos); }
  estadoTramite(id: number) { return this.http.put<{ activa: boolean }>(this.u(`/api/tramites/${id}/estado`), {}); }

  // Temporadas
  temporadas(f: Filtros = {}) { return this.http.get<TemporadaFila[]>(this.u('/api/temporadas'), { params: this.params(f) }); }
  temporada(id: number) { return this.http.get<TemporadaFila>(this.u(`/api/temporadas/${id}`)); }
  crearTemporada(datos: object) { return this.http.post<Respuesta>(this.u('/api/temporadas'), datos); }
  actualizarTemporada(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/temporadas/${id}`), datos); }
  eliminarTemporada(id: number) { return this.http.delete<Respuesta>(this.u(`/api/temporadas/${id}`)); }

  // Especialidades
  especialidades() { return this.http.get<EspecialidadFila[]>(this.u('/api/especialidades')); }
  crearEspecialidad(datos: object) { return this.http.post<Respuesta>(this.u('/api/especialidades'), datos); }
  actualizarEspecialidad(id: number, datos: object) {
    return this.http.put<Respuesta>(this.u(`/api/especialidades/${id}`), datos);
  }
  eliminarEspecialidad(id: number) { return this.http.delete<Respuesta>(this.u(`/api/especialidades/${id}`)); }

  // Abogados
  abogados(f: Filtros = {}) { return this.http.get<AbogadoFila[]>(this.u('/api/abogados'), { params: this.params(f) }); }
  abogado(id: number) { return this.http.get<AbogadoFila>(this.u(`/api/abogados/${id}`)); }
  crearAbogado(datos: object) { return this.http.post<Respuesta>(this.u('/api/abogados'), datos); }
  actualizarAbogado(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/abogados/${id}`), datos); }
  estadoAbogado(id: number) { return this.http.put<{ activo: boolean }>(this.u(`/api/abogados/${id}/estado`), {}); }

  // Declaraciones
  declaraciones(f: Filtros = {}) {
    return this.http.get<Declaracion[]>(this.u('/api/declaraciones'), { params: this.params(f) });
  }
  declaracion(id: number) { return this.http.get<Declaracion>(this.u(`/api/declaraciones/${id}`)); }
  simularDeclaracion(datos: object) { return this.http.post<Simulacion>(this.u('/api/declaraciones/simular'), datos); }
  crearDeclaracion(datos: object) { return this.http.post<Respuesta>(this.u('/api/declaraciones'), datos); }
  actualizarDeclaracion(id: number, datos: object) {
    return this.http.put<Respuesta>(this.u(`/api/declaraciones/${id}`), datos);
  }
  retirarDeclaracion(id: number) { return this.http.delete<Respuesta>(this.u(`/api/declaraciones/${id}`)); }
  revisarDeclaracion(id: number, decision: string, comentario: string) {
    return this.http.put<Respuesta>(this.u(`/api/declaraciones/${id}/revision`), { decision, comentario });
  }
  miResumen() { return this.http.get<MiResumen>(this.u('/api/mi-resumen')); }

  // Incidentes
  incidentes(f: Filtros = {}) { return this.http.get<Incidente[]>(this.u('/api/incidentes'), { params: this.params(f) }); }
  incidente(id: number) { return this.http.get<Incidente>(this.u(`/api/incidentes/${id}`)); }
  crearIncidente(datos: object) { return this.http.post<Respuesta>(this.u('/api/incidentes'), datos); }
  actualizarIncidente(id: number, datos: object) { return this.http.put<Respuesta>(this.u(`/api/incidentes/${id}`), datos); }

  // Dashboard
  dashboard(seasonId?: number | null) {
    return this.http.get<Dashboard>(this.u('/api/dashboard'), { params: this.params({ season_id: seasonId }) });
  }
}