import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { ROLES } from '../core/config';
import { AbogadoFila, Opcion } from '../core/modelos';
import { leerError } from '../core/errores';
import { SeleccionMultiple } from './seleccion-multiple';
import { EstadoEtiqueta } from './etiquetas';

// El Administrador registra y edita abogados. El Oficial de cumplimiento solo los consulta.
@Component({
  selector: 'app-abogados',
  imports: [ReactiveFormsModule, FormsModule, SeleccionMultiple, EstadoEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>Abogados</h2>
        @if (puedeEditar()) { <button type="button" (click)="nuevo()">Nuevo abogado</button> }
      </div>

      <div class="filtros">
        <label>
          Especialidad
          <select [(ngModel)]="filtroEspecialidad" (ngModelChange)="cargar()">
            <option [ngValue]="null">Todas</option>
            @for (s of especialidades(); track s.id) { <option [ngValue]="s.id">{{ s.nombre }}</option> }
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (errorLista()) { <p class="error">{{ errorLista() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Nombre</th><th>Matrícula</th><th>Correo</th><th>Teléfono</th><th>Especialidades</th>
            <th class="num">Casos</th><th class="num">Abiertos</th><th>Estado</th>
            @if (puedeEditar()) { <th></th> }
          </tr>
        </thead>
        <tbody>
          @for (a of abogados(); track a.id) {
            <tr>
              <td>{{ a.nombre }}</td>
              <td>{{ a.matricula }}</td>
              <td>{{ a.correo }}</td>
              <td>{{ a.telefono ?? '-' }}</td>
              <td class="pequeno">{{ a.especialidades ?? '-' }}</td>
              <td class="num">{{ a.casos }}</td>
              <td class="num">{{ a.casos_abiertos }}</td>
              <td><app-estado [estado]="a.activo ? 'Activo' : 'Inactivo'" /></td>
              @if (puedeEditar()) {
                <td>
                  <div class="acciones">
                    <button type="button" class="secundario" (click)="editar(a)">Editar</button>
                    <button type="button" class="secundario" (click)="alternar(a)">
                      {{ a.activo ? 'Desactivar' : 'Activar' }}
                    </button>
                  </div>
                </td>
              }
            </tr>
          } @empty {
            <tr><td colspan="9" class="vacio">No hay abogados con esa especialidad</td></tr>
          }
        </tbody>
      </table>
    </section>

    @if (mostrarForm()) {
      <section class="card">
        <h3>{{ editandoId() ? 'Editar abogado' : 'Nuevo abogado' }}</h3>
        <form [formGroup]="form" (ngSubmit)="guardar()">
          <div class="grid">
            <label>
              Nombre
              <input formControlName="nombre" />
              @if (errores()['nombre']) { <span class="campo-error">{{ errores()['nombre'] }}</span> }
            </label>
            <label>
              Matrícula del Foro de Abogados
              <input formControlName="matricula" placeholder="17-2015-120" />
              @if (errores()['matricula']) { <span class="campo-error">{{ errores()['matricula'] }}</span> }
            </label>
            <label>
              Correo
              <input type="email" formControlName="correo" />
              @if (errores()['correo']) { <span class="campo-error">{{ errores()['correo'] }}</span> }
            </label>
            <label>
              Teléfono (opcional)
              <input formControlName="telefono" inputmode="numeric" placeholder="0991234567" />
              @if (errores()['telefono']) { <span class="campo-error">{{ errores()['telefono'] }}</span> }
            </label>
          </div>
          <div class="campo">
            <span class="titulo-campo">Especialidades</span>
            <app-seleccion-multiple formControlName="especialidades" [opciones]="especialidades()" />
            @if (errores()['especialidades']) { <span class="campo-error">{{ errores()['especialidades'] }}</span> }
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
export class Abogados implements OnInit {
  private api = inject(ApiService);
  private auth = inject(AuthService);
  private fb = inject(FormBuilder);

  puedeEditar = computed(() => this.auth.rol() === ROLES.admin);
  abogados = signal<AbogadoFila[]>([]);
  especialidades = signal<Opcion[]>([]);
  mostrarForm = signal(false);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  errorLista = signal('');
  mensaje = signal('');
  filtroEspecialidad: number | null = null;

  form = this.fb.nonNullable.group({
    nombre: '',
    matricula: '',
    correo: '',
    telefono: '',
    especialidades: this.fb.nonNullable.control<number[]>([]),
  });

  ngOnInit(): void {
    this.api.especialidadesCatalogo().subscribe((e) => this.especialidades.set(e));
    this.cargar();
  }

  cargar(): void {
    this.api.abogados({ specialty_id: this.filtroEspecialidad }).subscribe((a) => this.abogados.set(a));
  }

  private limpiarMensajes(): void {
    this.error.set('');
    this.errorLista.set('');
    this.errores.set({});
    this.mensaje.set('');
  }

  nuevo(): void {
    this.limpiarMensajes();
    this.form.reset();
    this.editandoId.set(null);
    this.mostrarForm.set(true);
  }

  editar(a: AbogadoFila): void {
    this.limpiarMensajes();
    this.api.abogado(a.id).subscribe((d) => {
      this.form.reset({
        nombre: d.nombre,
        matricula: d.matricula,
        correo: d.correo,
        telefono: d.telefono ?? '',
        especialidades: d.especialidades_ids ?? [],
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
    (id ? this.api.actualizarAbogado(id, datos) : this.api.crearAbogado(datos)).subscribe({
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

  alternar(a: AbogadoFila): void {
    this.limpiarMensajes();
    this.api.estadoAbogado(a.id).subscribe({
      next: () => this.cargar(),
      error: (e) => this.errorLista.set(leerError(e).mensaje),
    });
  }
}