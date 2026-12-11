@component('mail::message')
# Tu prueba fue extendida

Hola {{ $user->name }},

Agregamos **{{ $days }} días** a la prueba de **{{ $tenant->name }}**.

Nueva fecha de fin: **{{ $tenant->trial_ends_at?->format('d/m/Y') ?? '—' }}**.

@component('mail::button', ['url' => $url])
Ir a mi tienda
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
