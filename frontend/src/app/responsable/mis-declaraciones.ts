import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { debounceTime } from 'rxjs';
import { ApiService } from '../core/api.service';
import { Declaracion, Simulacion, TemporadaOpcion, TramiteOpcion } from '../core/modelos';
import { hoy, leerError } from '../core/errores';
import { EstadoEtiqueta, NivelEtiqueta } from '../compartido/etiquetas';

// El Responsable de área declara el riesgo de los trámites de su área.
// El puntaje lo calcula siempre el servidor; aquí solo se muestra la vista previa.
@Component({
  selector: 'app-mis-declaraciones',
  imports: [ReactiveFormsModule, FormsModule, DatePipe, DecimalPipe, NivelEtiqueta, EstadoEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>Mis declaraciones de riesgo</h2>
        <button type="button" (click)="nuevo()">Nueva declaración</button>
      </div>

      <div class="filtros">
        <label>
          Estado
          <select [(ngModel)]="filtroEstado" (ngModelChange)="cargar()">
            <option value="">Todos</option>
            <option value="Pendiente">Pendientes</option>
            <option value="Validada">Validadas</option>
            <option value="Rechazada">Rechazadas</option>
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (errorLista()) { <p class="error">{{ errorLista() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Fecha</th><th>Trámite</th><th>Temporada</th><th class="num">Titulares</th>
            <th class="num">Puntaje</th><th>Nivel</th><th>Estado</th><th>Revisión</th><th></th>
          </tr>
        </thead>
        <tbody>
          @for (d of declaraciones(); track d.id) {
            <tr>
              <td>{{ d.fecha | date: 'dd/MM/yyyy' }}</td>
              <td>{{ d.tramite }}</td>
              <td class="pequeno">{{ d.temporada ?? 'Sin temporada' }}</td>
              <td class="num">{{ d.volumen_titulares | number }}</td>
              <td class="num">{{ d.puntaje }}</td>
              <td><app-nivel [nivel]="d.nivel" /></td>
              <td><app-estado [estado]="d.estado" /></td>
              <td class="pequeno">
                @if (d.revisor) { {{ d.revisor }}@if (d.comentario_revision) {: “{{ d.comentario_revision }}”} }
              </td>
              <td>
                <div class="acciones">
                  @if (d.estado === 'Pendiente') {
                    <button type="button" class="secundario" (click)="editar(d)">Editar</button>
                    <button type="button" class="secundario" (click)="retirar(d)">Retirar</button>
                  }
                </div>
              </td>
            </tr>
          } @empty {
            <tr><td colspan="9" class="vacio">Todavía no tienes declaraciones</td></tr>
          }
        </tbody>
      </table>
    </section>

    @if (mostrarForm()) {
      <section class="card">
        <h3>{{ editandoId() ? 'Editar declaración' : 'Nueva declaración' }}</h3>
        <form [formGroup]="form" (ngSubmit)="guardar()">
          <div class="grid">
            <label>
              Trámite de mi área
              <select formControlName="activity_id">
                <option [ngValue]="null">Selecciona un trámite</option>
                @for (t of tramites(); track t.id) {
                  <option [ngValue]="t.id">{{ t.nombre }} ({{ t.categoria_datos }})</option>
                }
              </select>
              @if (errores()['activity_id']) { <span class="campo-error">{{ errores()['activity_id'] }}</span> }
            </label>

            <label>
              Fecha de la evaluación
              <input type="date" formControlName="fecha" [max]="hoy" />
              @if (errores()['fecha']) { <span class="campo-error">{{ errores()['fecha'] }}</span> }
            </label>

            <label>
              Titulares (personas cuyos datos maneja)
              <input type="number" formControlName="volumen_titulares" min="1" step="1" />
              @if (errores()['volumen_titulares']) {
                <span class="campo-error">{{ errores()['volumen_titulares'] }}</span>
              }
            </label>
          </div>

          <div class="grid">
            <fieldset>
              <legend>¿Qué datos trata? (suben el riesgo)</legend>
              <label class="casilla"><input type="checkbox" formControlName="datos_sensibles" />
                Datos sensibles (salud, biométricos, origen étnico, etc.)</label>
              <label class="casilla"><input type="checkbox" formControlName="transferencia_internacional" />
                Los datos salen del país</label>
            </fieldset>
            <fieldset>
              <legend>Medidas de seguridad (bajan el riesgo)</legend>
              <label class="casilla"><input type="checkbox" formControlName="med_cifrado" /> Cifrado</label>
              <label class="casilla"><input type="checkbox" formControlName="med_control_acceso" /> Control de acceso</label>
              <label class="casilla"><input type="checkbox" formControlName="med_contrato_encargado" />
                Contrato con el encargado del tratamiento</label>
            </fieldset>
          </div>

          @if (simulacion(); as s) {
            <div class="vista-previa">
              <strong>Vista previa: {{ s.puntaje }} puntos</strong> <app-nivel [nivel]="s.nivel" />
              <span class="pequeno">
                @for (x of s.detalle; track x.concepto) { {{ x.concepto }} ({{ x.valor > 0 ? '+' : '' }}{{ x.valor }}) · }
                reglas v{{ s.version }} · temporada: {{ nombreTemporada(s.temporada_id) }}
              </span>
            </div>
          }

          @if (error()) { <p class="error">{{ error() }}</p> }

          <div class="acciones">
            <button type="submit">Enviar a revisión</button>
            <button type="button" class="secundario" (click)="cancelar()">Cancelar</button>
          </div>
        </form>
      </section>
    }
  `,
})
export class MisDeclaraciones implements OnInit {
  private api = inject(ApiService);
  private fb = inject(FormBuilder);

  readonly hoy = hoy();
  declaraciones = signal<Declaracion[]>([]);
  tramites = signal<TramiteOpcion[]>([]);
  temporadas = signal<TemporadaOpcion[]>([]);
  simulacion = signal<Simulacion | null>(null);
  mostrarForm = signal(false);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  errorLista = signal('');
  mensaje = signal('');
  filtroEstado = '';

  form = this.fb.group({
    activity_id: this.fb.control<number | null>(null),
    fecha: this.fb.nonNullable.control(hoy()),
    volumen_titulares: this.fb.control<number | null>(null),
    datos_sensibles: this.fb.nonNullable.control(false),
    transferencia_internacional: this.fb.nonNullable.control(false),
    med_cifrado: this.fb.nonNullable.control(false),
    med_control_acceso: this.fb.nonNullable.control(false),
    med_contrato_encargado: this.fb.nonNullable.control(false),
  });

  constructor() {
    // Cada cambio pide al servidor la vista previa del puntaje (no guarda nada).
    this.form.valueChanges.pipe(debounceTime(300), takeUntilDestroyed()).subscribe(() => this.simular());
  }

  ngOnInit(): void {
    this.api.tramitesCatalogo().subscribe((t) => this.tramites.set(t));
    this.api.temporadasCatalogo().subscribe((t) => this.temporadas.set(t));
    this.cargar();
  }

  cargar(): void {
    this.api.declaraciones({ estado: this.filtroEstado }).subscribe((d) => this.declaraciones.set(d));
  }

  private simular(): void {
    const datos = this.form.getRawValue();
    if (!this.mostrarForm() || !datos.activity_id) {
      this.simulacion.set(null);
      return;
    }
    this.api.simularDeclaracion(datos).subscribe({
      next: (s) => this.simulacion.set(s),
      error: () => this.simulacion.set(null),
    });
  }

  nombreTemporada(id: number | null): string {
    return this.temporadas().find((t) => t.id === id)?.nombre ?? 'ninguna (fuera de temporada)';
  }

  private limpiarMensajes(): void {
    this.error.set('');
    this.errorLista.set('');
    this.errores.set({});
    this.mensaje.set('');
  }

  nuevo(): void {
    this.limpiarMensajes();
    this.simulacion.set(null);
    this.editandoId.set(null);
    this.mostrarForm.set(true);
    this.form.reset({
      activity_id: null, fecha: hoy(), volumen_titulares: null, datos_sensibles: false,
      transferencia_internacional: false, med_cifrado: false, med_control_acceso: false, med_contrato_encargado: false,
    });
  }

  editar(d: Declaracion): void {
    this.limpiarMensajes();
    this.editandoId.set(d.id);
    this.mostrarForm.set(true);
    this.form.reset({
      activity_id: d.activity_id,
      fecha: d.fecha,
      volumen_titulares: d.volumen_titulares,
      datos_sensibles: d.datos_sensibles,
      transferencia_internacional: d.transferencia_internacional,
      med_cifrado: d.med_cifrado,
      med_control_acceso: d.med_control_acceso,
      med_contrato_encargado: d.med_contrato_encargado,
    });
  }

  cancelar(): void {
    this.mostrarForm.set(false);
    this.simulacion.set(null);
    this.limpiarMensajes();
  }

  guardar(): void {
    this.error.set('');
    this.errores.set({});
    const id = this.editandoId();
    const datos = this.form.getRawValue();
    (id ? this.api.actualizarDeclaracion(id, datos) : this.api.crearDeclaracion(datos)).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.mostrarForm.set(false);
        this.simulacion.set(null);
        this.cargar();
      },
      error: (e) => {
        const r = leerError(e);
        this.error.set(r.mensaje);
        this.errores.set(r.campos);
      },
    });
  }

  retirar(d: Declaracion): void {
    this.limpiarMensajes();
    this.api.retirarDeclaracion(d.id).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.cargar();
      },
      error: (e) => this.errorLista.set(leerError(e).mensaje),
    });
  }
}