import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AreaFila } from '../core/modelos';
import { leerError } from '../core/errores';

@Component({
  selector: 'app-areas',
  imports: [ReactiveFormsModule],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>Áreas</h2>
      </div>

      <form class="en-linea" [formGroup]="form" (ngSubmit)="guardar()">
        <label>
          {{ editandoId() ? 'Editar nombre del área' : 'Nueva área' }}
          <input formControlName="nombre" placeholder="Ej.: Operaciones" />
          @if (errores()['nombre']) { <span class="campo-error">{{ errores()['nombre'] }}</span> }
        </label>
        <div class="acciones">
          <button type="submit">{{ editandoId() ? 'Guardar cambios' : 'Agregar' }}</button>
          @if (editandoId()) {
            <button type="button" class="secundario" (click)="cancelar()">Cancelar</button>
          }
        </div>
      </form>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (error()) { <p class="error">{{ error() }}</p> }

      <table>
        <thead><tr><th>Área</th><th class="num">Usuarios</th><th class="num">Trámites</th><th></th></tr></thead>
        <tbody>
          @for (a of areas(); track a.id) {
            <tr>
              <td>{{ a.nombre }}</td>
              <td class="num">{{ a.usuarios }}</td>
              <td class="num">{{ a.tramites }}</td>
              <td>
                <div class="acciones">
                  <button type="button" class="secundario" (click)="editar(a)">Editar</button>
                  <button type="button" class="secundario" [disabled]="a.usuarios + a.tramites > 0"
                          [title]="a.usuarios + a.tramites > 0 ? 'Tiene usuarios o trámites' : ''"
                          (click)="eliminar(a)">Eliminar</button>
                </div>
              </td>
            </tr>
          }
        </tbody>
      </table>
    </section>
  `,
})
export class Areas implements OnInit {
  private api = inject(ApiService);
  private fb = inject(FormBuilder);

  areas = signal<AreaFila[]>([]);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  mensaje = signal('');
  form = this.fb.nonNullable.group({ nombre: '' });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.areasDetalle().subscribe((a) => this.areas.set(a));
  }

  private limpiar(): void {
    this.errores.set({});
    this.error.set('');
    this.mensaje.set('');
  }

  editar(a: AreaFila): void {
    this.limpiar();
    this.editandoId.set(a.id);
    this.form.setValue({ nombre: a.nombre });
  }

  cancelar(): void {
    this.limpiar();
    this.editandoId.set(null);
    this.form.reset();
  }

  guardar(): void {
    this.limpiar();
    const id = this.editandoId();
    const datos = this.form.getRawValue();
    (id ? this.api.actualizarArea(id, datos) : this.api.crearArea(datos)).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.editandoId.set(null);
        this.form.reset();
        this.cargar();
      },
      error: (e) => {
        const r = leerError(e);
        this.error.set(r.mensaje);
        this.errores.set(r.campos);
      },
    });
  }

  eliminar(a: AreaFila): void {
    this.limpiar();
    this.api.eliminarArea(a.id).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.cargar();
      },
      error: (e) => this.error.set(leerError(e).mensaje),
    });
  }
}