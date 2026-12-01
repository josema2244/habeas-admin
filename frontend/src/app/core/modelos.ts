// Tipos de los datos que devuelve la API.

export interface Opcion { id: number; nombre: string; }
export interface Categoria { clave: string; base: number; }
export interface Respuesta { mensaje: string; id?: number; version?: number | null; }

export interface UsuarioFila {
  id: number;
  nombre: string;
  correo: string;
  cedula: string | null;
  activo: boolean;
  role_id: number;
  rol: string;
  area_id: number | null;
  area: string | null;
  tramites: number;
  declaraciones: number;
}

export interface AreaFila { id: number; nombre: string; usuarios: number; tramites: number; }

export interface Tarifa { id: number; tipo_regla: string; clave: string; valor: number; }
export interface RespuestaTarifas { version: number | null; tarifas: Tarifa[]; }

export interface TramiteFila {
  id: number;
  nombre: string;
  descripcion: string | null;
  categoria_datos: string;
  activa: boolean;
  area_id: number | null;
  area: string | null;
  responsable_id: number | null;
  responsable: string | null;
  especialidades: string | null;
  temporadas: number;
  declaraciones: number;
  incidentes: number;
  especialidades_ids?: number[];
  temporadas_ids?: number[];
}

export interface TramiteOpcion { id: number; nombre: string; categoria_datos: string; area_id: number; area: string; }

export interface TemporadaFila {
  id: number;
  nombre: string;
  tipo: string;
  fecha_inicio: string;
  fecha_fin: string;
  tramites: number;
  declaraciones: number;
  incidentes: number;
  situacion: string;
  tramites_ids?: number[];
}

export interface TemporadaOpcion { id: number; nombre: string; tipo: string; fecha_inicio: string; fecha_fin: string; }

export interface EspecialidadFila { id: number; nombre: string; abogados: number; tramites: number; }

export interface AbogadoFila {
  id: number;
  nombre: string;
  correo: string;
  telefono: string | null;
  matricula: string;
  activo: boolean;
  especialidades: string | null;
  casos: number;
  casos_abiertos: number;
  especialidades_ids?: number[];
}

export interface AbogadoRecomendado {
  id: number;
  nombre: string;
  cubre: number;
  requeridas: number;
  especialidades: string;
  casos_abiertos: number;
}

export type EstadoDeclaracion = 'Pendiente' | 'Validada' | 'Rechazada';
export type Nivel = 'Bajo' | 'Medio' | 'Alto';

export interface Declaracion {
  id: number;
  activity_id: number;
  tramite: string;
  categoria_datos: string;
  area_id: number;
  area: string;
  user_id: number;
  declarante: string;
  season_id: number | null;
  temporada: string | null;
  fecha: string;
  datos_sensibles: boolean;
  transferencia_internacional: boolean;
  med_cifrado: boolean;
  med_control_acceso: boolean;
  med_contrato_encargado: boolean;
  volumen_titulares: number;
  puntaje: number;
  nivel: Nivel;
  version_reglas: number;
  estado: EstadoDeclaracion;
  revisor: string | null;
  revisado_en: string | null;
  comentario_revision: string | null;
}

export interface Simulacion {
  puntaje: number;
  nivel: Nivel;
  version: number;
  detalle: { concepto: string; valor: number }[];
  temporada_id: number | null;
}

export interface Incidente {
  id: number;
  activity_id: number;
  tramite: string;
  area: string;
  lawyer_id: number | null;
  abogado: string | null;
  tipo: string;
  descripcion: string;
  fecha: string;
  estado: string;
  registrado_por_nombre: string | null;
  temporada: string | null;
  nivel_declarado: Nivel | null;
}

export interface CatalogoIncidentes { tipos: string[]; estados: string[]; }

export interface MiResumen {
  area: string | null;
  total: number;
  pendientes: number;
  validadas: number;
  rechazadas: number;
  altos: number;
  promedio: number | null;
  tramites: {
    id: number;
    nombre: string;
    categoria_datos: string;
    ultimo_nivel: Nivel | null;
    ultimo_puntaje: number | null;
    incidentes_abiertos: number;
  }[];
}

export interface Dashboard {
  temporada: TemporadaOpcion & { validadas: number } | null;
  anterior: { id: number; nombre: string } | null;
  version_reglas: number;
  umbrales: { bajo_max: number; medio_max: number };
  temporadas: (TemporadaOpcion & { validadas: number })[];
  resumen: {
    declaraciones: number;
    pendientes: number;
    validadas: number;
    rechazadas: number;
    promedio: number | null;
    altos: number;
    cambian_nivel: number;
    titulares: number;
    incidentes: number;
  };
  ranking: {
    id: number;
    nombre: string;
    area: string;
    categoria_datos: string;
    declaraciones: number;
    evaluadores: number;
    promedio: number;
    maximo: number;
    dispersion: number;
    titulares: number;
    indice_exposicion: number;
    promedio_anterior: number | null;
    variacion: number | null;
    incidentes: number;
    nivel: Nivel;
    alerta_dispersion: boolean;
  }[];
  areas: {
    id: number;
    nombre: string;
    tramites: number;
    declaraciones: number;
    promedio: number;
    altos: number;
    titulares: number;
    incidentes: number;
  }[];
  abogados: { id: number; nombre: string; casos: number; abiertos: number; tipos: string; especialidades: string }[];
  incidentes_sin_abogado: number;
  cobertura: { id: number; nombre: string; tramites_alto_riesgo: number; abogados_activos: number }[];
  tendencia: {
    id: number;
    nombre: string;
    tipo: string;
    fecha_inicio: string;
    promedio: number;
    declaraciones: number;
    altos: number;
    incidentes: number;
  }[];
  proyeccion: {
    id: number;
    nombre: string;
    puntos: number;
    actual: number;
    pendiente: number;
    proyectado: number;
    nivel_proyectado: Nivel;
    confiable: boolean;
  }[];
  
}

export interface Perfil {
  id: number;
  nombre: string;
  correo: string;
  cedula: string | null;
  rol: string;
  area: string | null;
  declaraciones: number;
  tramites: number;
  revisadas: number;
  incidentes_registrados: number;
}