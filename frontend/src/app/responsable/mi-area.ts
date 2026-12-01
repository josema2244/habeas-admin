import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { MiResumen } from '../core/modelos';
import { leerError } from '../core/errores';
import { NivelEtiqueta } from '../compartido/etiquetas';

// Inicio del Responsable de área: sus números y el estado de los trámites de su área.
@Component({
  selector: 'app-mi-area',
  imports: [RouterLink, NivelEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <div>
          <h2>Hola, {{ auth.usuario()?.nombre }}</h2>
          <p class="sub">Área: {{ r()?.area ?? '-' }}</p>
        </div>
        <a class="boton" routerLink="/responsable/declaraciones">Nueva declaración</a>
      </div>

      @if (error()) { <p class="error">{{ error() }}</p> }

      @if (r(); as r) {
        <div class="kpis">
          <div class="kpi"><span>Mis declaraciones</span><strong>{{ r.total }}</strong></div>
          <div class="kpi"><span>Pendientes de revisión</span><strong>{{ r.pendientes }}</strong></div>
          <div class="kpi"><span>Validadas</span><strong>{{ r.validadas }}</strong></div>
          <div class="kpi"><span>Rechazadas</span><strong>{{ r.rechazadas }}</strong></div>
          <div class="kpi alto"><span>Validadas de riesgo alto</span><strong>{{ r.altos }}</strong></div>
          <div class="kpi"><span>Puntaje promedio</span><strong>{{ r.promedio ?? '-' }}</strong></div>
        </div>
      }
    </section>

    @if (r(); as r) {
      <section class="card">
        <h3>Trámites de mi área</h3>
        <table>
          <thead>
            <tr><th>Trámite</th><th>Categoría</th><th>Último nivel validado</th><th class="num">Puntaje</th><th class="num">Incidentes abiertos</th></tr>
          </thead>
          <tbody>
            @for (t of r.tramites; track t.id) {
              <tr>
                <td>{{ t.nombre }}</td>
                <td>{{ t.categoria_datos }}</td>
                <td><app-nivel [nivel]="t.ultimo_nivel" /></td>
                <td class="num">{{ t.ultimo_puntaje ?? '-' }}</td>
                <td class="num" [class.alerta]="t.incidentes_abiertos > 0">{{ t.incidentes_abiertos }}</td>
              </tr>
            } @empty {
              <tr><td colspan="5" class="vacio">Tu área todavía no tiene trámites activos</td></tr>
            }
          </tbody>
        </table>
      </section>
    }
  `,
})
export class MiArea implements OnInit {
  private api = inject(ApiService);
  auth = inject(AuthService);

  r = signal<MiResumen | null>(null);
  error = signal('');

  ngOnInit(): void {
    this.api.miResumen().subscribe({
      next: (r) => this.r.set(r),
      error: (e) => this.error.set(leerError(e).mensaje),
    });
  }
}