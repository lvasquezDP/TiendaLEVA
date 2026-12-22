@component('mail::message')
# No pudimos procesar tu pago

Hola {{ $user->name }},

El cobro de la suscripción de **{{ $tenant->name }}** no se completó. Tienes **{{ $graceDays }} días de gracia** para actualizar tu método de pago antes de que la tienda se suspenda.

@component('mail::panel')
Tienda: [{{ $tenant->name }}]({{ $url }})
Acción recomendada: actualizar el método de pago en tu cuenta.
@endcomponent

@component('mail::button', ['url' => $dashboardUrl])
Gestionar mi suscripción
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
