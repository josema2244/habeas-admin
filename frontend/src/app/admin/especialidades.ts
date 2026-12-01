import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { EspecialidadFila } from '../core/modelos';
import { leerError } from '../core/errores';

@Component({
  selector: 'app-especialidades',
  imports: [ReactiveFormsModule],
  template: `
    <section class="card">
      <h2>Especialidades legales</h2>
      <p class="ayuda">
        Cada trámite exige ciertas especialidades y cada abogado cubre algunas. Con ese cruce el sistema
        recomienda abogados cuando se registra un incidente. Una especialidad que exigen varios trámites
        y que no cubre ningún abogado activo es un riesgo.
      </p>

      <form class="en-linea" [formGroup]="form" (ngSubmit)="guardar()">
        <label>
          {{ editandoId() ? 'Editar especialidad' : 'Nueva especialidad' }}
          <input formControlName="nombre" placeholder="Ej.: Derecho tributario" />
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
        <thead>
          <tr><th>Especialidad</th><th class="num">Trámites que la exigen</th><th class="num">Abogados activos</th><th>Cobertura</th><th></th></tr>
        </thead>
        <tbody>
          @for (s of especialidades(); track s.id) {
            <tr>
              <td>{{ s.nombre }}</td>
              <td class="num">{{ s.tramites }}</td>
              <td class="num">{{ s.abogados }}</td>
              <td>
                @if (s.tramites > 0 && s.abogados === 0) { <span class="estado rechazada">Sin abogados</span> }
                @else if (s.tramites > 0 && s.abogados === 1) { <span class="estado pendiente">Un solo abogado</span> }
                @else { <span class="estado validada">Cubierta</span> }
              </td>
              <td>
                <div class="acciones">
                  <button type="button" class="secundario" (click)="editar(s)">Editar</button>
                  <button type="button" class="secundario" [disabled]="s.tramites + s.abogados > 0" (click)="eliminar(s)">
                    Eliminar
                  </button>
                </div>
              </td>
            </tr>
          }
        </tbody>
      </table>
    </section>
  `,
})
export class Especialidades implements OnInit {
  private api = inject(ApiService);
  private fb = inject(FormBuilder);

  especialidades = signal<EspecialidadFila[]>([]);
  editandoId = signal<number | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  mensaje = signal('');
  form = this.fb.nonNullable.group({ nombre: '' });

  ngOnInit(): void {
    this.cargar();
  }

  cargar(): void {
    this.api.especialidades().subscribe((s) => this.especialidades.set(s));
  }

  private limpiar(): void {
    this.errores.set({});
    this.error.set('');
    this.mensaje.set('');
  }

  editar(s: EspecialidadFila): void {
    this.limpiar();
    this.editandoId.set(s.id);
    this.form.setValue({ nombre: s.nombre });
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
    (id ? this.api.actualizarEspecialidad(id, datos) : this.api.crearEspecialidad(datos)).subscribe({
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

  eliminar(s: EspecialidadFila): void {
    this.limpiar();
    this.api.eliminarEspecialidad(s.id).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.cargar();
      },
      error: (e) => this.error.set(leerError(e).mensaje),
    });
  }
}