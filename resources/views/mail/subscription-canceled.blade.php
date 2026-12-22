@component('mail::message')
# Suscripción cancelada

Hola {{ $user->name }},

La suscripción de **{{ $tenant->name }}** fue cancelada y la tienda quedó suspendida.

@component('mail::panel')
Tienda: [{{ $tenant->name }}]({{ $url }})
@endcomponent

Si quieres reactivarla, puedes contratar un paquete nuevamente desde tu cuenta.

@component('mail::button', ['url' => $dashboardUrl])
Ir a mi cuenta
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
