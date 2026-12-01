import { Component, forwardRef, input, signal } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { Opcion } from '../core/modelos';

// Lista de casillas para elegir varias opciones de una tabla (relaciones N:M).
// Se usa como un control más del formulario: su valor es un arreglo de ids.
@Component({
  selector: 'app-seleccion-multiple',
  providers: [{ provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => SeleccionMultiple), multi: true }],
  template: `
    <div class="casillas" [class.deshabilitado]="deshabilitado()">
      @for (o of opciones(); track o.id) {
        <label class="casilla">
          <input type="checkbox" [checked]="seleccion().includes(o.id)" [disabled]="deshabilitado()"
                 (change)="alternar(o.id)" />
          {{ o.nombre }}
        </label>
      } @empty {
        <span class="vacio">{{ vacio() }}</span>
      }
    </div>
  `,
})
export class SeleccionMultiple implements ControlValueAccessor {
  opciones = input<Opcion[]>([]);
  vacio = input('No hay opciones');

  seleccion = signal<number[]>([]);
  deshabilitado = signal(false);
  private alCambiar: (v: number[]) => void = () => {};
  private alTocar: () => void = () => {};

  alternar(id: number): void {
    const actual = this.seleccion();
    const nueva = actual.includes(id) ? actual.filter((x) => x !== id) : [...actual, id];
    this.seleccion.set(nueva);
    this.alCambiar(nueva);
    this.alTocar();
  }

  writeValue(v: number[] | null): void { this.seleccion.set(Array.isArray(v) ? [...v] : []); }
  registerOnChange(fn: (v: number[]) => void): void { this.alCambiar = fn; }
  registerOnTouched(fn: () => void): void { this.alTocar = fn; }
  setDisabledState(d: boolean): void { this.deshabilitado.set(d); }
}