@component('mail::message')
# Suscripción activada

Hola {{ $user->name }},

La suscripción de **{{ $tenant->name }}** quedó activa.

@component('mail::panel')
Plan: {{ $subscription->plan?->name ?? 'Plan' }}
Periodo hasta: {{ $subscription->current_period_end?->format('d/m/Y') ?? '—' }}
@endcomponent

@component('mail::button', ['url' => $url])
Abrir mi tienda
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
