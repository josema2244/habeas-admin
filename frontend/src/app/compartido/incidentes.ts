import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { ROLES } from '../core/config';
import { AbogadoRecomendado, Incidente, TemporadaOpcion, TramiteOpcion } from '../core/modelos';
import { hoy, leerError } from '../core/errores';
import { EstadoEtiqueta, NivelEtiqueta } from './etiquetas';

// Incidentes reales (reclamos, demandas, sanciones, brechas).
// El Oficial de cumplimiento los registra y les asigna abogado.
// El Administrador los consulta todos y el Responsable de área solo los de su área.
@Component({
  selector: 'app-incidentes',
  imports: [ReactiveFormsModule, FormsModule, DatePipe, EstadoEtiqueta, NivelEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>{{ esResponsable() ? 'Incidentes de mi área' : 'Incidentes' }}</h2>
        @if (puedeEditar()) { <button type="button" (click)="nuevo()">Registrar incidente</button> }
      </div>

      <div class="filtros">
        <label>
          Estado
          <select [(ngModel)]="filtros.estado" (ngModelChange)="cargar()">
            <option value="">Todos</option>
            @for (e of estados(); track e) { <option [value]="e">{{ e }}</option> }
          </select>
        </label>
        <label>
          Temporada
          <select [(ngModel)]="filtros.season_id" (ngModelChange)="cargar()">
            <option [ngValue]="null">Todas</option>
            @for (t of temporadas(); track t.id) { <option [ngValue]="t.id">{{ t.nombre }}</option> }
          </select>
        </label>
        <label>
          Trámite
          <select [(ngModel)]="filtros.activity_id" (ngModelChange)="cargar()">
            <option [ngValue]="null">Todos</option>
            @for (t of tramites(); track t.id) { <option [ngValue]="t.id">{{ t.nombre }}</option> }
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Fecha</th><th>Tipo</th><th>Trámite</th><th>Área</th><th>Temporada</th>
            <th>Riesgo declarado</th><th>Abogado</th><th>Estado</th>
            @if (puedeEditar()) { <th></th> }
          </tr>
        </thead>
        <tbody>
          @for (i of incidentes(); track i.id) {
            <tr>
              <td>{{ i.fecha | date: 'dd/MM/yyyy' }}</td>
              <td>{{ i.tipo }}</td>
              <td>
                {{ i.tramite }}
                <div class="pequeno">{{ i.descripcion }}</div>
              </td>
              <td>{{ i.area }}</td>
              <td class="pequeno">{{ i.temporada ?? 'Fuera de temporada' }}</td>
              <td><app-nivel [nivel]="i.nivel_declarado" /></td>
              <td>{{ i.abogado ?? 'Sin asignar' }}</td>
              <td><app-estado [estado]="i.estado" /></td>
              @if (puedeEditar()) {
                <td>
                  <div class="acciones">
                    @if (i.estado !== 'Cerrado') {
                      <button type="button" class="secundario" (click)="editar(i)">Gestionar</button>
                    }
                  </div>
                </td>
              }
            </tr>
          } @empty {
            <tr><td colspan="9" class="vacio">No hay incidentes con esos filtros</td></tr>
          }
        </tbody>
      </table>
      <p class="ayuda">
        “Riesgo declarado” es el nivel de la última declaración validada del trámite antes del incidente:
        permite ver si los incidentes ocurren donde el riesgo ya se había advertido.
      </p>
    </section>

    @if (mostrarForm()) {
      <section class="card">
        <h3>{{ editandoId() ? 'Gestionar incidente' : 'Registrar incidente' }}</h3>
        <form [formGroup]="form" (ngSubmit)="guardar()">
          <div class="grid">
            <label>
              Trámite afectado
              <select formControlName="activity_id">
                <option [ngValue]="null">Selecciona un trámite</option>
                @for (t of tramites(); track t.id) { <option [ngValue]="t.id">{{ t.nombre }} ({{ t.area }})</option> }
              </select>
              @if (errores()['activity_id']) { <span class="campo-error">{{ errores()['activity_id'] }}</span> }
            </label>

            <label>
              Abogado (según las especialidades del trámite)
              <select formControlName="lawyer_id">
                <option [ngValue]="null">
                  {{ form.controls.activity_id.value ? 'Sin asignar' : 'Primero elige un trámite' }}
                </option>
                @for (a of recomendados(); track a.id) {
                  <option [ngValue]="a.id">
                    {{ a.nombre }} · cubre {{ a.cubre }}/{{ a.requeridas }} · {{ a.casos_abiertos }} abiertos
                  </option>
                }
              </select>
              @if (form.controls.activity_id.value && recomendados().length === 0) {
                <span class="campo-error">Ningún abogado activo cubre las especialidades de este trámite</span>
              }
              @if (errores()['lawyer_id']) { <span class="campo-error">{{ errores()['lawyer_id'] }}</span> }
            </label>

            <label>
              Tipo
              <select formControlName="tipo">
                <option [ngValue]="null">Selecciona un tipo</option>
                @for (t of tipos(); track t) { <option [ngValue]="t">{{ t }}</option> }
              </select>
              @if (errores()['tipo']) { <span class="campo-error">{{ errores()['tipo'] }}</span> }
            </label>

            <label>
              Fecha
              <input type="date" formControlName="fecha" [max]="hoy" />
              @if (errores()['fecha']) { <span class="campo-error">{{ errores()['fecha'] }}</span> }
            </label>

            <label>
              Estado del caso
              <select formControlName="estado">
                @for (e of estados(); track e) { <option [ngValue]="e">{{ e }}</option> }
              </select>
              @if (errores()['estado']) { <span class="campo-error">{{ errores()['estado'] }}</span> }
            </label>
          </div>

          <label>
            Descripción
            <textarea rows="3" formControlName="descripcion" maxlength="500"></textarea>
            @if (errores()['descripcion']) { <span class="campo-error">{{ errores()['descripcion'] }}</span> }
          </label>

          @if (error()) { <p class="error">{{ error() }}</p> }

          <div class="acciones">
            <button type="submit">Guardar</button>
            <button type="button" class="secundario" (click)="cancelar()">Cancelar</button>
          </div>
        </form>
      </section>
    }
  `,
})
export class Incidentes implements OnInit {
  private api = inject(ApiService);
  private auth = inject(AuthService);
  private fb = inject(FormBuilder);

  readonly hoy = hoy();
  puedeEditar = computed(() => this.auth.rol() === ROLES.oficial);
  esResponsable = computed(() => this.auth.rol() === ROLES.responsable);
  incidentes = signal<Incidente[]>([]);
  tramites = signal<TramiteOpcion[]>([]);
  temporadas = signal<TemporadaOpcion[]>([]);
  recomendados = signal<AbogadoRecomendado[]>([]);
  tipos = signal<string[]>([]);
  estados = signal<string[]>([]);
  mostrarForm = signal(false);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  mensaje = signal('');
  filtros: { estado: string; season_id: number | null; activity_id: number | null } = {
    estado: '',
    season_id: null,
    activity_id: null,
  };

  form = this.fb.group({
    activity_id: this.fb.control<number | null>(null),
    lawyer_id: this.fb.control<number | null>(null),
    tipo: this.fb.control<string | null>(null),
    fecha: this.fb.nonNullable.control(hoy()),
    estado: this.fb.nonNullable.control('Abierto'),
    descripcion: this.fb.nonNullable.control(''),
  });

  constructor() {
    // Cascada: al elegir el trámite se cargan solo los abogados que cubren sus especialidades.
    this.form.controls.activity_id.valueChanges.pipe(takeUntilDestroyed()).subscribe((id) => {
      this.form.controls.lawyer_id.setValue(null);
      this.cargarRecomendados(id);
    });
  }

  ngOnInit(): void {
    this.api.catalogoIncidentes().subscribe((c) => {
      this.tipos.set(c.tipos);
      this.estados.set(c.estados);
    });
    this.api.temporadasCatalogo().subscribe((t) => this.temporadas.set(t));
    this.api.tramitesCatalogo().subscribe((t) => this.tramites.set(t));
    this.cargar();
  }

  cargar(): void {
    this.api.incidentes(this.filtros).subscribe((i) => this.incidentes.set(i));
  }

  private cargarRecomendados(activityId: number | null): void {
    if (!activityId) {
      this.recomendados.set([]);
      return;
    }
    this.api.abogadosPorTramite(activityId).subscribe((a) => this.recomendados.set(a));
  }

  private limpiarMensajes(): void {
    this.error.set('');
    this.errores.set({});
    this.mensaje.set('');
  }

  nuevo(): void {
    this.limpiarMensajes();
    this.form.reset(
      { activity_id: null, lawyer_id: null, tipo: null, fecha: hoy(), estado: 'Abierto', descripcion: '' },
      { emitEvent: false },
    );
    this.recomendados.set([]);
    this.editandoId.set(null);
    this.mostrarForm.set(true);
  }

  editar(i: Incidente): void {
    this.limpiarMensajes();
    this.form.reset(
      {
        activity_id: i.activity_id,
        lawyer_id: i.lawyer_id,
        tipo: i.tipo,
        fecha: i.fecha,
        estado: i.estado,
        descripcion: i.descripcion,
      },
      { emitEvent: false },
    );
    this.cargarRecomendados(i.activity_id);
    this.editandoId.set(i.id);
    this.mostrarForm.set(true);
  }

  cancelar(): void {
    this.mostrarForm.set(false);
    this.limpiarMensajes();
  }

  guardar(): void {
    this.error.set('');
    this.errores.set({});
    const id = this.editandoId();
    const datos = this.form.getRawValue();
    (id ? this.api.actualizarIncidente(id, datos) : this.api.crearIncidente(datos)).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.mostrarForm.set(false);
        this.cargar();
      },
      error: (e) => {
        const r = leerError(e);
        this.error.set(r.mensaje);
        this.errores.set(r.campos);
      },
    });
  }
}