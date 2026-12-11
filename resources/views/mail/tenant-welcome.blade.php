@component('mail::message')
# Bienvenido a TiendaLEVA

Hola {{ $user->name }},

Tu tienda **{{ $tenant->name }}** está lista. Tienes **{{ $trialDays }} días de prueba**.

@component('mail::panel')
Tienda: [{{ $url }}]({{ $url }})
Plan: {{ $tenant->subscription?->plan?->name ?? 'Por asignar' }}
Fin de la prueba: {{ $tenant->trial_ends_at?->format('d/m/Y') ?? '—' }}
@endcomponent

@component('mail::button', ['url' => $url])
Abrir mi tienda
@endcomponent

Antes de empezar, completa la configuración inicial de tu tienda.

Gracias,<br>
{{ config('app.name') }}
@endcomponent
