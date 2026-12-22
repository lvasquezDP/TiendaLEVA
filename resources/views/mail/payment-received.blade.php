@component('mail::message')
# Pago recibido

Hola {{ $user->name }},

Recibimos correctamente el pago de la suscripción de **{{ $tenant->name }}**.

@component('mail::panel')
Tienda: [{{ $tenant->name }}]({{ $url }})
Paquete: {{ $plan ?? 'Paquete actual' }}
Vigencia hasta: {{ $periodEnd ?? 'próximo periodo' }}
@endcomponent

@component('mail::button', ['url' => $dashboardUrl])
Ver mi suscripción
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
