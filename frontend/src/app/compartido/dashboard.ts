import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe, TitleCasePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { Dashboard as DatosDashboard } from '../core/modelos';
import { leerError } from '../core/errores';
import { NivelEtiqueta } from './etiquetas';

// Dashboard comparativo (Administrador y Oficial de cumplimiento).
// Cruza declaraciones, trámites, áreas, temporadas, incidentes, abogados y especialidades.
@Component({
  selector: 'app-dashboard',
  imports: [FormsModule, DatePipe, DecimalPipe, TitleCasePipe, NivelEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <div>
          <h2>Riesgo por temporada</h2>
          <p class="sub">Hola, {{ auth.usuario()?.nombre }}. Solo cuentan las declaraciones validadas.</p>
        </div>
        <label class="selector">
          Temporada
          <select [ngModel]="seleccion()" (ngModelChange)="cambiar($event)">
            @for (t of d()?.temporadas ?? []; track t.id) {
              <option [ngValue]="t.id">{{ t.nombre }} ({{ t.validadas }})</option>
            }
          </select>
        </label>
      </div>

      @if (error()) { <p class="error">{{ error() }}</p> }

      @if (d(); as d) {
        @if (d.temporada) {
          <p class="ayuda">
            {{ d.temporada.tipo }} · {{ d.temporada.fecha_inicio | date: 'dd/MM/yyyy' }} al
            {{ d.temporada.fecha_fin | date: 'dd/MM/yyyy' }} ·
            se compara con: <strong>{{ d.anterior?.nombre ?? 'no hay una temporada anterior del mismo tipo' }}</strong> ·
            puntajes calculados con las reglas vigentes (v{{ d.version_reglas }}).
          </p>

          <div class="kpis">
            <div class="kpi"><span>Declaraciones validadas</span><strong>{{ d.resumen.validadas }}</strong>
              <small>{{ d.resumen.pendientes }} pendientes · {{ d.resumen.rechazadas }} rechazadas</small></div>
            <div class="kpi"><span>Puntaje promedio</span><strong>{{ d.resumen.promedio ?? '-' }}</strong>
              <small>Bajo ≤ {{ d.umbrales.bajo_max }} · Medio ≤ {{ d.umbrales.medio_max }}</small></div>
            <div class="kpi alto"><span>Declaraciones de riesgo alto</span><strong>{{ d.resumen.altos }}</strong>
              <small>{{ d.resumen.cambian_nivel }} cambiaron de nivel con las reglas actuales</small></div>
            <div class="kpi"><span>Titulares expuestos</span><strong>{{ d.resumen.titulares | number }}</strong>
              <small>personas cuyos datos se tratan</small></div>
            <div class="kpi"><span>Incidentes en la temporada</span><strong>{{ d.resumen.incidentes }}</strong>
              <small>{{ d.incidentes_sin_abogado }} sin abogado asignado</small></div>
          </div>
        }
      }
    </section>

    @if (d(); as d) {
      @if (d.temporada) {
        <section class="card">
          <h3>Trámites con mayor exposición</h3>
          <p class="ayuda">
            Índice de exposición = puntaje promedio × log₁₀(titulares). Un trámite de puntaje 50 que toca
            500.000 personas expone más que uno de 50 que toca 500. La dispersión alta (≥ 15) avisa que los
            evaluadores no coinciden: es un problema de criterio, no de riesgo.
          </p>
          <table>
            <thead>
              <tr>
                <th>Trámite</th><th>Área</th><th class="num">Eval.</th><th class="num">Prom.</th><th class="num">Máx.</th>
                <th class="num">Disp.</th><th>Nivel</th><th class="num">Titulares</th><th>Índice</th>
                <th class="num">vs. anterior</th><th class="num">Incid.</th>
              </tr>
            </thead>
            <tbody>
              @for (r of d.ranking; track r.id) {
                <tr>
                  <td>{{ r.nombre }}</td>
                  <td>{{ r.area }}</td>
                  <td class="num">{{ r.evaluadores }}</td>
                  <td class="num">{{ r.promedio }}</td>
                  <td class="num">{{ r.maximo }}</td>
                  <td class="num" [class.alerta]="r.alerta_dispersion" [title]="r.alerta_dispersion ? 'Los evaluadores no coinciden' : ''">
                    {{ r.dispersion }}
                  </td>
                  <td><app-nivel [nivel]="r.nivel" /></td>
                  <td class="num">{{ r.titulares | number }}</td>
                  <td>
                    <div class="barra-celda">
                      <div class="barra-h" [class]="'barra-h ' + r.nivel.toLowerCase()" [style.width.%]="pct(r.indice_exposicion, maxIndice())"></div>
                      <span>{{ r.indice_exposicion }}</span>
                    </div>
                  </td>
                  <td class="num">
                    @if (r.variacion === null) { <span class="pequeno">-</span> }
                    @else { <span [class.sube]="r.variacion > 0" [class.baja]="r.variacion < 0">
                      {{ r.variacion > 0 ? '▲' : r.variacion < 0 ? '▼' : '=' }} {{ r.variacion }}</span> }
                  </td>
                  <td class="num">{{ r.incidentes }}</td>
                </tr>
              } @empty {
                <tr><td colspan="11" class="vacio">No hay declaraciones validadas en esta temporada</td></tr>
              }
            </tbody>
          </table>
        </section>

        <div class="dos-columnas">
          <section class="card">
            <h3>Comparación por área</h3>
            @for (a of d.areas; track a.id) {
              <div class="fila-barra">
                <span class="etq">{{ a.nombre }}</span>
                <div class="pista"><div class="relleno" [class]="'relleno ' + nivelDe(a.promedio)" [style.width.%]="a.promedio"></div></div>
                <span class="valor">{{ a.promedio }}</span>
                <div class="pequeno resumen">
                  {{ a.tramites }} trámite(s) · {{ a.altos }} alto(s) · {{ a.titulares | number }} titulares · {{ a.incidentes }} incidente(s)
                </div>
              </div>
            } @empty {
              <p class="vacio">Sin datos</p>
            }
          </section>

          <section class="card">
            <h3>Tendencia histórica</h3>
            <p class="ayuda">Puntaje promedio de cada temporada (barra) e incidentes registrados (número).</p>
            <div class="columnas">
              @for (t of d.tendencia; track t.id) {
                <div class="columna" [class.actual]="t.id === d.temporada.id" [title]="t.nombre + ': ' + t.promedio">
                  <span class="cifra">{{ t.promedio }}</span>
                  <div class="col" [class]="'col ' + nivelDe(t.promedio)" [style.height.%]="t.promedio"></div>
                  <span class="incid">{{ t.incidentes }} ⚠</span>
                  <span class="nombre">{{ t.tipo | titlecase }}<br />{{ t.fecha_inicio | date: 'yyyy' }}</span>
                </div>
              }
            </div>
          </section>
        </div>

        <section class="card">
          <h3>Proyección para la próxima temporada {{ d.temporada.tipo }}</h3>
          <p class="ayuda">
            Regresión lineal (mínimos cuadrados) del puntaje promedio de cada trámite en las temporadas del mismo
            tipo. Con menos de tres temporadas la proyección es solo referencial.
          </p>
          <table>
            <thead>
              <tr><th>Trámite</th><th class="num">Temporadas</th><th class="num">Actual</th><th class="num">Tendencia</th>
                <th class="num">Proyectado</th><th>Nivel proyectado</th><th>Confianza</th></tr>
            </thead>
            <tbody>
              @for (p of d.proyeccion; track p.id) {
                <tr>
                  <td>{{ p.nombre }}</td>
                  <td class="num">{{ p.puntos }}</td>
                  <td class="num">{{ p.actual }}</td>
                  <td class="num"><span [class.sube]="p.pendiente > 0" [class.baja]="p.pendiente < 0">
                    {{ p.pendiente > 0 ? '+' : '' }}{{ p.pendiente }} / temporada</span></td>
                  <td class="num"><strong>{{ p.proyectado }}</strong></td>
                  <td><app-nivel [nivel]="p.nivel_proyectado" /></td>
                  <td>{{ p.confiable ? 'Aceptable' : 'Referencial' }}</td>
                </tr>
              } @empty {
                <tr><td colspan="7" class="vacio">Hace falta al menos otra temporada del mismo tipo para proyectar</td></tr>
              }
            </tbody>
          </table>
        </section>

        <div class="dos-columnas">
          <section class="card">
            <h3>Cobertura legal de los trámites de riesgo alto</h3>
            <p class="ayuda">Especialidades que exigen los trámites con promedio alto, frente a los abogados activos que las cubren.</p>
            <table>
              <thead><tr><th>Especialidad</th><th class="num">Trámites alto riesgo</th><th class="num">Abogados</th></tr></thead>
              <tbody>
                @for (c of d.cobertura; track c.id) {
                  <tr [class.alerta-fila]="c.abogados_activos < 2">
                    <td>{{ c.nombre }}</td>
                    <td class="num">{{ c.tramites_alto_riesgo }}</td>
                    <td class="num">{{ c.abogados_activos }}</td>
                  </tr>
                } @empty {
                  <tr><td colspan="3" class="vacio">No hay trámites de riesgo alto en esta temporada</td></tr>
                }
              </tbody>
            </table>
          </section>

          <section class="card">
            <h3>Abogados con casos en la temporada</h3>
            <table>
              <thead><tr><th>Abogado</th><th class="num">Casos</th><th class="num">Abiertos</th><th>Tipos</th></tr></thead>
              <tbody>
                @for (a of d.abogados; track a.id) {
                  <tr>
                    <td>{{ a.nombre }}<div class="pequeno">{{ a.especialidades }}</div></td>
                    <td class="num">{{ a.casos }}</td>
                    <td class="num">{{ a.abiertos }}</td>
                    <td class="pequeno">{{ a.tipos }}</td>
                  </tr>
                } @empty {
                  <tr><td colspan="4" class="vacio">Sin casos en esta temporada</td></tr>
                }
              </tbody>
            </table>
          </section>
        </div>
      } @else {
        <section class="card"><p class="vacio">Todavía no hay temporadas registradas.</p></section>
      }
    } @else if (!error()) {
      <section class="card"><p class="vacio">Cargando…</p></section>
    }
  `,
})
export class Dashboard implements OnInit {
  private api = inject(ApiService);
  auth = inject(AuthService);

  d = signal<DatosDashboard | null>(null);
  seleccion = signal<number | null>(null);
  error = signal('');
  maxIndice = computed(() => Math.max(1, ...(this.d()?.ranking ?? []).map((r) => r.indice_exposicion)));

  ngOnInit(): void {
    this.cargar(null);
  }

  cambiar(id: number): void {
    this.cargar(id);
  }

  private cargar(id: number | null): void {
    this.error.set('');
    this.api.dashboard(id).subscribe({
      next: (d) => {
        this.d.set(d);
        this.seleccion.set(d.temporada?.id ?? null);
      },
      error: (e) => this.error.set(leerError(e).mensaje),
    });
  }

  pct(valor: number, maximo: number): number {
    return Math.round((valor / maximo) * 100);
  }

  nivelDe(puntaje: number | null): string {
    const u = this.d()?.umbrales;
    if (puntaje === null || !u) {
      return '';
    }
    return puntaje <= u.bajo_max ? 'bajo' : puntaje <= u.medio_max ? 'medio' : 'alto';
  }
}