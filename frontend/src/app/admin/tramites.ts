import { Component, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { Categoria, Opcion, TramiteFila } from '../core/modelos';
import { leerError } from '../core/errores';
import { SeleccionMultiple } from '../compartido/seleccion-multiple';
import { EstadoEtiqueta } from '../compartido/etiquetas';

@Component({
  selector: 'app-tramites',
  imports: [ReactiveFormsModule, FormsModule, SeleccionMultiple, EstadoEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>Trámites de tratamiento de datos</h2>
        <button type="button" (click)="nuevo()">Nuevo trámite</button>
      </div>

      <div class="filtros">
        <label>
          Área
          <select [(ngModel)]="filtroArea" (ngModelChange)="cargar()">
            <option [ngValue]="null">Todas</option>
            @for (a of areas(); track a.id) { <option [ngValue]="a.id">{{ a.nombre }}</option> }
          </select>
        </label>
        <label>
          Estado
          <select [(ngModel)]="filtroActiva" (ngModelChange)="cargar()">
            <option value="">Todos</option>
            <option value="1">Activos</option>
            <option value="0">Inactivos</option>
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (errorLista()) { <p class="error">{{ errorLista() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Nombre</th><th>Categoría</th><th>Área</th><th>Responsable</th><th>Especialidades</th>
            <th class="num">Temp.</th><th class="num">Decl.</th><th class="num">Incid.</th><th>Estado</th><th></th>
          </tr>
        </thead>
        <tbody>
          @for (t of tramites(); track t.id) {
            <tr>
              <td>{{ t.nombre }}</td>
              <td>{{ t.categoria_datos }}</td>
              <td>{{ t.area }}</td>
              <td>{{ t.responsable }}</td>
              <td class="pequeno">{{ t.especialidades ?? '-' }}</td>
              <td class="num">{{ t.temporadas }}</td>
              <td class="num">{{ t.declaraciones }}</td>
              <td class="num">{{ t.incidentes }}</td>
              <td><app-estado [estado]="t.activa ? 'Activo' : 'Inactivo'" /></td>
              <td>
                <div class="acciones">
                  <button type="button" class="secundario" (click)="editar(t)">Editar</button>
                  <button type="button" class="secundario" (click)="alternar(t)">
                    {{ t.activa ? 'Desactivar' : 'Activar' }}
                  </button>
                </div>
              </td>
            </tr>
          } @empty {
            <tr><td colspan="10" class="vacio">No hay trámites con esos filtros</td></tr>
          }
        </tbody>
      </table>
    </section>

    @if (mostrarForm()) {
      <section class="card">
        <h3>{{ editandoId() ? 'Editar trámite' : 'Nuevo trámite' }}</h3>
        <form [formGroup]="form" (ngSubmit)="guardar()">
          <div class="grid">
            <label>
              Nombre
              <input formControlName="nombre" />
              @if (errores()['nombre']) { <span class="campo-error">{{ errores()['nombre'] }}</span> }
            </label>

            <label>
              Categoría de datos
              <select formControlName="categoria_datos">
                <option [ngValue]="null">Selecciona una categoría</option>
                @for (c of categorias(); track c.clave) {
                  <option [ngValue]="c.clave">{{ c.clave }} (base {{ c.base }})</option>
                }
              </select>
              @if (errores()['categoria_datos']) {
                <span class="campo-error">{{ errores()['categoria_datos'] }}</span>
              }
            </label>

            <label>
              Área
              <select formControlName="area_id">
                <option [ngValue]="null">Selecciona un área</option>
                @for (a of areas(); track a.id) {
                  <option [ngValue]="a.id">{{ a.nombre }}</option>
                }
              </select>
              @if (errores()['area_id']) { <span class="campo-error">{{ errores()['area_id'] }}</span> }
            </label>

            <label>
              Responsable (depende del área)
              <select formControlName="responsable_id">
                <option [ngValue]="null">
                  {{ form.controls.area_id.value ? 'Selecciona un responsable' : 'Primero elige un área' }}
                </option>
                @for (r of responsables(); track r.id) {
                  <option [ngValue]="r.id">{{ r.nombre }}</option>
                }
              </select>
              @if (errores()['responsable_id']) {
                <span class="campo-error">{{ errores()['responsable_id'] }}</span>
              }
            </label>
          </div>

          <label>
            Descripción
            <textarea rows="2" formControlName="descripcion"></textarea>
            @if (errores()['descripcion']) { <span class="campo-error">{{ errores()['descripcion'] }}</span> }
          </label>

          <div class="grid">
            <div class="campo">
              <span class="titulo-campo">Especialidades legales que exige</span>
              <app-seleccion-multiple formControlName="especialidades" [opciones]="especialidades()" />
              @if (errores()['especialidades']) {
                <span class="campo-error">{{ errores()['especialidades'] }}</span>
              }
            </div>
            <div class="campo">
              <span class="titulo-campo">Temporadas en las que se activa</span>
              <app-seleccion-multiple formControlName="temporadas" [opciones]="temporadas()"
                                      vacio="No hay temporadas registradas" />
              @if (errores()['temporadas']) { <span class="campo-error">{{ errores()['temporadas'] }}</span> }
            </div>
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
export class Tramites implements OnInit {
  private api = inject(ApiService);
  private fb = inject(FormBuilder);

  tramites = signal<TramiteFila[]>([]);
  categorias = signal<Categoria[]>([]);
  areas = signal<Opcion[]>([]);
  responsables = signal<Opcion[]>([]);
  especialidades = signal<Opcion[]>([]);
  temporadas = signal<Opcion[]>([]);
  mostrarForm = signal(false);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  errorLista = signal('');
  mensaje = signal('');
  filtroArea: number | null = null;
  filtroActiva = '';

  form = this.fb.group({
    nombre: this.fb.nonNullable.control(''),
    descripcion: this.fb.nonNullable.control(''),
    categoria_datos: this.fb.control<string | null>(null),
    area_id: this.fb.control<number | null>(null),
    responsable_id: this.fb.control<number | null>(null),
    especialidades: this.fb.nonNullable.control<number[]>([]),
    temporadas: this.fb.nonNullable.control<number[]>([]),
  });

  constructor() {
    // Cascada: al cambiar el área se vacía el responsable y se carga la lista de esa área.
    this.form.controls.area_id.valueChanges.pipe(takeUntilDestroyed()).subscribe((areaId) => {
      this.form.controls.responsable_id.setValue(null);
      this.cargarResponsables(areaId);
    });
  }

  ngOnInit(): void {
    this.api.categorias().subscribe((c) => this.categorias.set(c));
    this.api.areas().subscribe((a) => this.areas.set(a));
    this.api.especialidadesCatalogo().subscribe((e) => this.especialidades.set(e));
    this.api.temporadasCatalogo().subscribe((t) => this.temporadas.set(t));
    this.cargar();
  }

  cargar(): void {
    this.api.tramites({ area_id: this.filtroArea, activa: this.filtroActiva })
      .subscribe((t) => this.tramites.set(t));
  }

  private cargarResponsables(areaId: number | null): void {
    if (!areaId) {
      this.responsables.set([]);
      return;
    }
    this.api.responsables(areaId).subscribe((r) => this.responsables.set(r));
  }

  private limpiarMensajes(): void {
    this.error.set('');
    this.errorLista.set('');
    this.errores.set({});
    this.mensaje.set('');
  }

  nuevo(): void {
    this.limpiarMensajes();
    this.form.reset(
      { nombre: '', descripcion: '', categoria_datos: null, area_id: null, responsable_id: null, especialidades: [], temporadas: [] },
      { emitEvent: false },
    );
    this.responsables.set([]);
    this.editandoId.set(null);
    this.mostrarForm.set(true);
  }

  editar(t: TramiteFila): void {
    this.limpiarMensajes();
    this.api.tramite(t.id).subscribe((d) => {
      // emitEvent:false evita que la cascada borre el responsable al cargar el formulario.
      this.form.reset(
        {
          nombre: d.nombre,
          descripcion: d.descripcion ?? '',
          categoria_datos: d.categoria_datos,
          area_id: d.area_id,
          responsable_id: d.responsable_id,
          especialidades: d.especialidades_ids ?? [],
          temporadas: d.temporadas_ids ?? [],
        },
        { emitEvent: false },
      );
      this.cargarResponsables(d.area_id);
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
    const datos = this.form.getRawValue();
    const id = this.editandoId();
    const peticion = id ? this.api.actualizarTramite(id, datos) : this.api.crearTramite(datos);

    peticion.subscribe({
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

  alternar(t: TramiteFila): void {
    this.limpiarMensajes();
    this.api.estadoTramite(t.id).subscribe({
      next: () => this.cargar(),
      error: (e) => this.errorLista.set(leerError(e).mensaje),
    });
  }
}