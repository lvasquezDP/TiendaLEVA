@component('mail::message')
# Reporte programado: {{ $scheduleName }}

@if ($isTest)
Este es un **envío de prueba** de tu reporte programado de **{{ $tenant->name }}**.
@else
Adjuntamos el reporte programado de **{{ $tenant->name }}**.
@endif

@component('mail::panel')
Tienda: [{{ $tenant->name }}]({{ $url }})
Reporte: {{ $scheduleName }}
Periodo: {{ $periodLabel }} ({{ $periodFrom }} a {{ $periodTo }})
Adjuntos: {{ $attachmentsCount }}
@endcomponent

@component('mail::button', ['url' => $url])
Abrir mi tienda
@endcomponent

Puedes ajustar la frecuencia, destinatarios y contenido en **Reportes → Reportes programados**.

Gracias,<br>
{{ config('app.name') }}
@endcomponent
