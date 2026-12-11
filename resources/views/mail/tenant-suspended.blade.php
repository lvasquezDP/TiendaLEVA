@component('mail::message')
# Tu tienda fue suspendida

Hola {{ $user->name }},

La tienda **{{ $tenant->name }}** quedó suspendida y sus usuarios no podrán acceder hasta que se reactive.

Si crees que es un error o necesitas ayuda, responde a este correo.

@component('mail::button', ['url' => $url])
Ir a mi tienda
@endcomponent

Gracias,<br>
{{ config('app.name') }}
@endcomponent
