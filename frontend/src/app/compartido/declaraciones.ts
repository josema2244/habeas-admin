import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { ROLES } from '../core/config';
import { Declaracion, Opcion, TemporadaOpcion } from '../core/modelos';
import { leerError } from '../core/errores';
import { EstadoEtiqueta, NivelEtiqueta } from './etiquetas';

// Declaraciones de todas las áreas.
// El Oficial de cumplimiento las valida o rechaza; el Administrador solo las consulta.
@Component({
  selector: 'app-declaraciones',
  imports: [FormsModule, DatePipe, DecimalPipe, NivelEtiqueta, EstadoEtiqueta],
  template: `
    <section class="card">
      <div class="encabezado">
        <h2>{{ puedeRevisar() ? 'Revisar declaraciones de riesgo' : 'Declaraciones de riesgo' }}</h2>
        <span class="etiqueta">{{ declaraciones().length }} resultado(s)</span>
      </div>

      <div class="filtros">
        <label>
          Estado
          <select [(ngModel)]="filtros.estado" (ngModelChange)="cargar()">
            <option value="">Todos</option>
            <option value="Pendiente">Pendientes</option>
            <option value="Validada">Validadas</option>
            <option value="Rechazada">Rechazadas</option>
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
          Área
          <select [(ngModel)]="filtros.area_id" (ngModelChange)="cargar()">
            <option [ngValue]="null">Todas</option>
            @for (a of areas(); track a.id) { <option [ngValue]="a.id">{{ a.nombre }}</option> }
          </select>
        </label>
      </div>

      @if (mensaje()) { <p class="ok">{{ mensaje() }}</p> }
      @if (errorLista()) { <p class="error">{{ errorLista() }}</p> }

      <table>
        <thead>
          <tr>
            <th>Fecha</th><th>Trámite</th><th>Área</th><th>Declarante</th><th>Temporada</th>
            <th class="num">Titulares</th><th class="num">Puntaje</th><th>Nivel</th><th>Estado</th><th></th>
          </tr>
        </thead>
        <tbody>
          @for (d of declaraciones(); track d.id) {
            <tr [class.seleccionada]="d.id === detalle()?.id">
              <td>{{ d.fecha | date: 'dd/MM/yyyy' }}</td>
              <td>{{ d.tramite }}</td>
              <td>{{ d.area }}</td>
              <td>{{ d.declarante }}</td>
              <td class="pequeno">{{ d.temporada ?? 'Sin temporada' }}</td>
              <td class="num">{{ d.volumen_titulares | number }}</td>
              <td class="num">{{ d.puntaje }}</td>
              <td><app-nivel [nivel]="d.nivel" /></td>
              <td><app-estado [estado]="d.estado" /></td>
              <td>
                <div class="acciones">
                  <button type="button" class="secundario" (click)="abrir(d)">
                    {{ puedeRevisar() && d.estado === 'Pendiente' ? 'Revisar' : 'Ver' }}
                  </button>
                </div>
              </td>
            </tr>
          } @empty {
            <tr><td colspan="10" class="vacio">No hay declaraciones con esos filtros</td></tr>
          }
        </tbody>
      </table>
    </section>

    @if (detalle(); as d) {
      <section class="card">
        <div class="encabezado">
          <h3>Declaración #{{ d.id }} · {{ d.tramite }}</h3>
          <button type="button" class="secundario" (click)="detalle.set(null)">Cerrar</button>
        </div>

        <div class="detalle">
          <div><span>Declarante</span>{{ d.declarante }} ({{ d.area }})</div>
          <div><span>Fecha</span>{{ d.fecha | date: 'dd/MM/yyyy' }}</div>
          <div><span>Temporada</span>{{ d.temporada ?? 'Sin temporada' }}</div>
          <div><span>Categoría de datos</span>{{ d.categoria_datos }}</div>
          <div><span>Titulares</span>{{ d.volumen_titulares | number }}</div>
          <div><span>Versión de reglas</span>v{{ d.version_reglas }}</div>
        </div>

        <ul class="marcas">
          <li [class.si]="d.datos_sensibles">Datos sensibles</li>
          <li [class.si]="d.transferencia_internacional">Transferencia internacional</li>
          <li [class.si]="d.med_cifrado">Cifrado</li>
          <li [class.si]="d.med_control_acceso">Control de acceso</li>
          <li [class.si]="d.med_contrato_encargado">Contrato con encargado</li>
        </ul>

        <p>Puntaje <strong>{{ d.puntaje }}</strong> · <app-nivel [nivel]="d.nivel" /> · <app-estado [estado]="d.estado" /></p>

        @if (d.estado !== 'Pendiente') {
          <p class="ayuda">
            Revisada por {{ d.revisor }} el {{ d.revisado_en | date: 'dd/MM/yyyy HH:mm' }}.
            @if (d.comentario_revision) { Comentario: “{{ d.comentario_revision }}” }
          </p>
        } @else if (puedeRevisar()) {
          <label>
            Comentario (obligatorio si rechazas)
            <textarea rows="2" [(ngModel)]="comentario" maxlength="250"></textarea>
            @if (errores()['comentario']) { <span class="campo-error">{{ errores()['comentario'] }}</span> }
          </label>
          @if (error()) { <p class="error">{{ error() }}</p> }
          <div class="acciones">
            <button type="button" (click)="revisar('Validada')">Validar</button>
            <button type="button" class="peligro" (click)="revisar('Rechazada')">Rechazar</button>
          </div>
        }
      </section>
    }
  `,
})
export class Declaraciones implements OnInit {
  private api = inject(ApiService);
  private auth = inject(AuthService);

  puedeRevisar = computed(() => this.auth.rol() === ROLES.oficial);
  declaraciones = signal<Declaracion[]>([]);
  temporadas = signal<TemporadaOpcion[]>([]);
  areas = signal<Opcion[]>([]);
  detalle = signal<Declaracion | null>(null);
  errores = signal<Record<string, string>>({});
  error = signal('');
  errorLista = signal('');
  mensaje = signal('');
  comentario = '';
  filtros: { estado: string; season_id: number | null; area_id: number | null } = {
    estado: '',
    season_id: null,
    area_id: null,
  };

  ngOnInit(): void {
    // El oficial entra directo a las pendientes.
    if (this.puedeRevisar()) {
      this.filtros.estado = 'Pendiente';
    }
    this.api.temporadasCatalogo().subscribe((t) => this.temporadas.set(t));
    this.api.areas().subscribe((a) => this.areas.set(a));
    this.cargar();
  }

  cargar(): void {
    this.api.declaraciones(this.filtros).subscribe({
      next: (d) => this.declaraciones.set(d),
      error: (e) => this.errorLista.set(leerError(e).mensaje),
    });
  }

  abrir(d: Declaracion): void {
    this.comentario = '';
    this.errores.set({});
    this.error.set('');
    this.api.declaracion(d.id).subscribe((x) => this.detalle.set(x));
  }

  revisar(decision: 'Validada' | 'Rechazada'): void {
    const d = this.detalle();
    if (!d) {
      return;
    }
    this.errores.set({});
    this.error.set('');
    this.api.revisarDeclaracion(d.id, decision, this.comentario).subscribe({
      next: (r) => {
        this.mensaje.set(r.mensaje);
        this.detalle.set(null);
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