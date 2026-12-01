import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { ROLES } from '../core/config';
import { Perfil as DatosPerfil } from '../core/modelos';
import { leerError } from '../core/errores';

// Perfil del usuario con sesión (los tres roles). Cada uno solo ve y cambia lo suyo.
@Component({
  selector: 'app-perfil',
  imports: [ReactiveFormsModule],
  template: `
    <section class="card">
      <div class="encabezado">
        <div>
          <h2>Mi perfil</h2>
          <p class="sub">Tus datos de acceso y tu actividad en el sistema.</p>
        </div>
        @if (p(); as p) { <span class="etiqueta">{{ p.rol }}</span> }
      </div>

      @if (errorCarga()) { <p class="error">{{ errorCarga() }}</p> }

      @if (p(); as p) {
        <div class="detalle">
          <div><span>Nombre</span>{{ p.nombre }}</div>
          <div><span>Correo</span>{{ p.correo }}</div>
          <div><span>Cédula</span>{{ p.cedula ?? '-' }}</div>
          <div><span>Rol</span>{{ p.rol }}</div>
          <div><span>Área</span>{{ p.area ?? 'Sin área' }}</div>
        </div>
        <p class="ayuda">
          El correo, el rol y el área los define el Administrador. Si alguno está mal, pídele que lo corrija.
        </p>

        <div class="kpis">
          @if (esResponsable()) {
            <div class="kpi"><span>Declaraciones enviadas</span><strong>{{ p.declaraciones }}</strong></div>
            <div class="kpi"><span>Trámites a mi cargo</span><strong>{{ p.tramites }}</strong></div>
          }
          @if (esOficial()) {
            <div class="kpi"><span>Declaraciones revisadas</span><strong>{{ p.revisadas }}</strong></div>
            <div class="kpi"><span>Incidentes registrados</span><strong>{{ p.incidentes_registrados }}</strong></div>
          }
          @if (esAdmin()) {
            <div class="kpi"><span>Declaraciones enviadas</span><strong>{{ p.declaraciones }}</strong></div>
            <div class="kpi"><span>Trámites a mi cargo</span><strong>{{ p.tramites }}</strong></div>
          }
        </div>
      }
    </section>

    <div class="dos-columnas">
      <section class="card">
        <h3>Cambiar nombre</h3>
        <form [formGroup]="formNombre" (ngSubmit)="guardarNombre()">
          <label>
            Nombre
            <input formControlName="nombre" autocomplete="name" />
            @if (erroresNombre()['nombre']) { <span class="campo-error">{{ erroresNombre()['nombre'] }}</span> }
          </label>
          @if (mensajeNombre()) { <p class="ok">{{ mensajeNombre() }}</p> }
          @if (errorNombre()) { <p class="error">{{ errorNombre() }}</p> }
          <button type="submit">Guardar nombre</button>
        </form>
      </section>

      <section class="card">
        <h3>Cambiar contraseña</h3>
        <form [formGroup]="formClave" (ngSubmit)="guardarClave()">
          <label>
            Contraseña actual
            <input type="password" formControlName="actual" autocomplete="current-password" />
            @if (erroresClave()['actual']) { <span class="campo-error">{{ erroresClave()['actual'] }}</span> }
          </label>
          <label>
            Nueva contraseña
            <input type="password" formControlName="nueva" autocomplete="new-password" />
            @if (erroresClave()['nueva']) { <span class="campo-error">{{ erroresClave()['nueva'] }}</span> }
          </label>
          <label>
            Repite la nueva contraseña
            <input type="password" formControlName="confirmar" autocomplete="new-password" />
            @if (erroresClave()['confirmar']) { <span class="campo-error">{{ erroresClave()['confirmar'] }}</span> }
          </label>
          <p class="ayuda">De 8 a 72 caracteres, con al menos una letra y un número.</p>
          @if (mensajeClave()) { <p class="ok">{{ mensajeClave() }}</p> }
          @if (errorClave()) { <p class="error">{{ errorClave() }}</p> }
          <button type="submit">Cambiar contraseña</button>
        </form>
      </section>
    </div>
  `,
})
export class PerfilUsuario implements OnInit {
  private api = inject(ApiService);
  private auth = inject(AuthService);
  private fb = inject(FormBuilder);

  p = signal<DatosPerfil | null>(null);
  errorCarga = signal('');
  esAdmin = computed(() => this.auth.rol() === ROLES.admin);
  esOficial = computed(() => this.auth.rol() === ROLES.oficial);
  esResponsable = computed(() => this.auth.rol() === ROLES.responsable);

  formNombre = this.fb.nonNullable.group({ nombre: '' });
  erroresNombre = signal<Record<string, string>>({});
  errorNombre = signal('');
  mensajeNombre = signal('');

  formClave = this.fb.nonNullable.group({ actual: '', nueva: '', confirmar: '' });
  erroresClave = signal<Record<string, string>>({});
  errorClave = signal('');
  mensajeClave = signal('');

  ngOnInit(): void {
    this.api.perfil().subscribe({
      next: (p) => {
        this.p.set(p);
        this.formNombre.setValue({ nombre: p.nombre });
      },
      error: (e) => this.errorCarga.set(leerError(e).mensaje),
    });
  }

  guardarNombre(): void {
    this.erroresNombre.set({});
    this.errorNombre.set('');
    this.mensajeNombre.set('');
    this.api.actualizarPerfil(this.formNombre.getRawValue()).subscribe({
      next: (r) => {
        this.mensajeNombre.set(r.mensaje);
        this.auth.actualizarNombre(r.nombre);
        const actual = this.p();
        if (actual) {
          this.p.set({ ...actual, nombre: r.nombre });
        }
        this.formNombre.setValue({ nombre: r.nombre });
      },
      error: (e) => {
        const r = leerError(e);
        this.errorNombre.set(r.mensaje);
        this.erroresNombre.set(r.campos);
      },
    });
  }

  guardarClave(): void {
    this.erroresClave.set({});
    this.errorClave.set('');
    this.mensajeClave.set('');
    this.api.cambiarPassword(this.formClave.getRawValue()).subscribe({
      next: (r) => {
        this.mensajeClave.set(r.mensaje);
        this.formClave.reset({ actual: '', nueva: '', confirmar: '' });
      },
      error: (e) => {
        const r = leerError(e);
        this.errorClave.set(r.mensaje);
        this.erroresClave.set(r.campos);
      },
    });
  }
}