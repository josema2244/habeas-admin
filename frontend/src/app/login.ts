import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from './core/auth.service';
import { leerError } from './core/errores';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule],
  template: `
    <main class="login">
      <form class="card" [formGroup]="form" (ngSubmit)="entrar()">
        <h1>Habeas</h1>
        <p class="sub">Cumplimiento de la Ley de Protección de Datos Personales</p>

        <label>
          Correo
          <input type="email" formControlName="correo" autocomplete="username" />
        </label>

        <label>
          Contraseña
          <input type="password" formControlName="password" autocomplete="current-password" />
        </label>

        @if (error()) {
          <p class="error">{{ error() }}</p>
        }

        <button type="submit" [disabled]="form.invalid || cargando()">
          {{ cargando() ? 'Entrando...' : 'Entrar' }}
        </button>
      </form>
    </main>
  `,
})
export class Login {
  private fb = inject(FormBuilder);
  private auth = inject(AuthService);
  private router = inject(Router);

  form = this.fb.nonNullable.group({
    correo: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });
  error = signal('');
  cargando = signal(false);

  entrar(): void {
    if (this.form.invalid) {
      return;
    }
    this.error.set('');
    this.cargando.set(true);
    const { correo, password } = this.form.getRawValue();

    // Cada rol entra a su propio panel.
    this.auth.login(correo, password).subscribe({
      next: () => {
        this.cargando.set(false);
        this.router.navigateByUrl(this.auth.inicio());
      },
      error: (e) => {
        this.cargando.set(false);
        this.error.set(leerError(e).mensaje);
      },
    });
  }
}