import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { Opcion, TemporadaFila } from '../core/modelos';
import { leerError } from '../core/errores';
import { SeleccionMultiple } from '../compartido/seleccion-multiple';
import { EstadoEtiqueta } from '../compartido/etiquetas';

@Component({
  selector: 'app-temporadas',
  imports: [ReactiveFormsModule, FormsModule, DatePipe, SeleccionMultiple, EstadoEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>Temporadas</h2>
        <button type="button" (click)="nuevo()">Nueva temporada</button>
      </div>
      <p class="ayuda">
        Una temporada es una ventana de tiempo en la que ciertos trámites se disparan (elecciones, bono de
        vivienda, declaración de renta). Las declaraciones se agrupan por temporada y el dashboard compara
        cada temporada con la anterior del mismo tipo.
      </p>

      <div class="filtros">
        <label>
          Tipo
          <select [(ngModel)]="filtroTipo" (ngModelChange)="cargar()">
            <option value="">Todos</option>
            @for (t of tipos(); track t) { <option [value]="t">{{ t }}</option> }
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (errorLista()) { <p class="error">{{ errorLista() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Nombre</th><th>Tipo</th><th>Desde</th><th>Hasta</th><th>Situación</th>
            <th class="num">Trámites</th><th class="num">Declaraciones</th><th class="num">Incidentes</th><th></th>
          </tr>
        </thead>
        <tbody>
          @for (s of temporadas(); track s.id) {
            <tr>
              <td>{{ s.nombre }}</td>
              <td>{{ s.tipo }}</td>
              <td>{{ s.fecha_inicio | date: 'dd/MM/yyyy' }}</td>
              <td>{{ s.fecha_fin | date: 'dd/MM/yyyy' }}</td>
              <td><app-estado [estado]="s.situacion" /></td>
              <td class="num">{{ s.tramites }}</td>
              <td class="num">{{ s.declaraciones }}</td>
              <td class="num">{{ s.incidentes }}</td>
              <td>
                <div class="acciones">
                  <button type="button" class="secundario" (click)="editar(s)">Editar</button>
                  <button type="button" class="secundario" [disabled]="s.declaraciones > 0"
                          [title]="s.declaraciones > 0 ? 'Ya tiene declaraciones' : ''" (click)="eliminar(s)">
                    Eliminar
                  </button>
                </div>
              </td>
            </tr>
          } @empty {
            <tr><td colspan="9" class="vacio">No hay temporadas</td></tr>
          }
        </tbody>
      </table>
    </section>

    @if (mostrarForm()) {
      <section class="card">
        <h3>{{ editandoId() ? 'Editar temporada' : 'Nueva temporada' }}</h3>
        <form [formGroup]="form" (ngSubmit)="guardar()">
          <div class="grid">
            <label>
              Nombre
              <input formControlName="nombre" placeholder="Ej.: Elecciones seccionales 2027" />
              @if (errores()['nombre']) { <span class="campo-error">{{ errores()['nombre'] }}</span> }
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
              Fecha de inicio
              <input type="date" formControlName="fecha_inicio" />
              @if (errores()['fecha_inicio']) { <span class="campo-error">{{ errores()['fecha_inicio'] }}</span> }
            </label>
            <label>
              Fecha de fin
              <input type="date" formControlName="fecha_fin" />
              @if (errores()['fecha_fin']) { <span class="campo-error">{{ errores()['fecha_fin'] }}</span> }
            </label>
          </div>

          <div class="campo">
            <span class="titulo-campo">Trámites que se activan en esta temporada</span>
            <app-seleccion-multiple formControlName="tramites" [opciones]="tramites()" />
            @if (errores()['tramites']) { <span class="campo-error">{{ errores()['tramites'] }}</span> }
          </div>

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
export class Temporadas implements OnInit {
  private api = inject(ApiService);
  private fb = inject(FormBuilder);

  temporadas = signal<TemporadaFila[]>([]);
  tipos = signal<string[]>([]);
  tramites = signal<Opcion[]>([]);
  mostrarForm = signal(false);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  errorLista = signal('');
  mensaje = signal('');
  filtroTipo = '';

  form = this.fb.group({
    nombre: this.fb.nonNullable.control(''),
    tipo: this.fb.control<string | null>(null),
    fecha_inicio: this.fb.nonNullable.control(''),
    fecha_fin: this.fb.nonNullable.control(''),
    tramites: this.fb.nonNullable.control<number[]>([]),
  });

  ngOnInit(): void {
    this.api.tiposTemporada().subscribe((t) => this.tipos.set(t));
    this.api.tramitesCatalogo().subscribe((t) => this.tramites.set(t));
    this.cargar();
  }

  cargar(): void {
    this.api.temporadas({ tipo: this.filtroTipo }).subscribe((t) => this.temporadas.set(t));
  }

  private limpiarMensajes(): void {
    this.error.set('');
    this.errorLista.set('');
    this.errores.set({});
    this.mensaje.set('');
  }

  nuevo(): void {
    this.limpiarMensajes();
    this.form.reset({ nombre: '', tipo: null, fecha_inicio: '', fecha_fin: '', tramites: [] });
    this.editandoId.set(null);
    this.mostrarForm.set(true);
  }

  editar(s: TemporadaFila): void {
    this.limpiarMensajes();
    this.api.temporada(s.id).subscribe((d) => {
      this.form.reset({
        nombre: d.nombre,
        tipo: d.tipo,
        fecha_inicio: d.fecha_inicio,
        fecha_fin: d.fecha_fin,
        tramites: d.tramites_ids ?? [],
      });
      this.editandoId.set(d.id);
      this.mostrarForm.set(true);
    });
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
    (id ? this.api.actualizarTemporada(id, datos) : this.api.crearTemporada(datos)).subscribe({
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

  eliminar(s: TemporadaFila): void {
    this.limpiarMensajes();
    this.api.eliminarTemporada(s.id).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.cargar();
      },
      error: (e) => this.errorLista.set(leerError(e).mensaje),
    });
  }
}