@component('mail::message')
# Tu prueba termina en {{ $daysLeft }} días

Hola {{ $user->name }},

La prueba de **{{ $tenant->name }}** termina el **{{ $tenant->trial_ends_at?->format('d/m/Y') ?? '—' }}**.

@component('mail::panel')
Plan: {{ $tenant->subscription?->plan?->name ?? 'Por asignar' }}
Tienda: [{{ $url }}]({{ $url }})
@endcomponent

Para seguir usando TiendaLEVA, activa tu suscripción o contacta a soporte.

@component('mail::button', ['url' => $url])
Revisar mi tienda
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
