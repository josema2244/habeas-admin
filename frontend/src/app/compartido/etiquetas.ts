import { Component, computed, input } from '@angular/core';

// Etiqueta de color para el nivel de riesgo (Bajo, Medio, Alto).
@Component({
  selector: 'app-nivel',
  template: `@if (nivel()) { <span class="nivel" [class]="'nivel ' + clase()">{{ nivel() }}</span> } @else { - }`,
})
export class NivelEtiqueta {
  nivel = input<string | null>(null);
  clase = computed(() => (this.nivel() ?? '').toLowerCase());
}

// Etiqueta de color para estados (Pendiente, Validada, Rechazada, Abierto, En proceso, Cerrado).
@Component({
  selector: 'app-estado',
  template: `<span [class]="'estado ' + clase()">{{ estado() }}</span>`,
})
export class EstadoEtiqueta {
  estado = input('');
  clase = computed(() =>
    this.estado()
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\s+/g, '-'),
  );
}