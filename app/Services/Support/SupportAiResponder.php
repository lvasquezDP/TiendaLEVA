<?php

namespace App\Services\Support;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class SupportAiResponder
{
    public function isAvailable(): bool
    {
        return (bool) config('support.ai.enabled', false)
            && trim((string) config('support.ai.api_key', '')) !== '';
    }

    /**
     * @return array{reply: string|null, needs_human: bool, reason: string|null}
     */
    public function reply(SupportConversation $conversation): array
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException('El asistente IA no está configurado.');
        }

        $conversation->loadMissing(['tenant.subscription.plan']);
        $tenant = $conversation->tenant;

        if ($tenant === null) {
            throw new RuntimeException('No se encontró la tienda de la conversación.');
        }

        $apiKey = trim((string) config('support.ai.api_key'));
        $baseUrl = rtrim((string) config('support.ai.base_url', 'https://api.openai.com/v1'), '/');
        $model = (string) config('support.ai.model', 'gpt-4o-mini');
        $timeout = max(10, (int) config('support.ai.timeout', 45));
        $maxHistory = max(2, (int) config('support.ai.max_history', 20));

        $messages = SupportMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $conversation->tenant_id)
            ->where('support_conversation_id', $conversation->id)
            ->with(['attachments' => fn ($query) => $query->withoutGlobalScope('tenant')])
            ->orderByDesc('id')
            ->limit($maxHistory)
            ->get()
            ->reverse()
            ->values();

        $chatMessages = [[
            'role' => 'system',
            'content' => $this->systemPrompt($conversation, $tenant),
        ]];

        foreach ($messages as $message) {
            $content = $this->messageContent($message);

            if ($content === '') {
                continue;
            }

            $chatMessages[] = [
                'role' => $message->sender_type === SupportMessage::SENDER_TENANT ? 'user' : 'assistant',
                'content' => $content,
            ];
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($apiKey)
                ->post($baseUrl.'/chat/completions', [
                    'model' => $model,
                    'temperature' => (float) config('support.ai.temperature', 0.2),
                    'max_tokens' => max(150, (int) config('support.ai.max_tokens', 700)),
                    'messages' => $chatMessages,
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con el asistente IA.');
        } catch (Throwable $exception) {
            throw new RuntimeException('Error al llamar al asistente IA: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException('El asistente IA respondió con error (HTTP '.$response->status().').');
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        $text = is_string($content)
            ? $content
            : (string) data_get($content, '0.text', '');

        $result = $this->parseResponse($text);

        $latestTenantMessage = $messages
            ->where('sender_type', SupportMessage::SENDER_TENANT)
            ->last();

        if ($latestTenantMessage !== null && $this->requiresHumanByKeyword((string) $latestTenantMessage->body)) {
            $result['needs_human'] = true;
            $result['reason'] = $result['reason'] ?: 'El usuario solicitó atención humana.';
        }

        return $result;
    }

    /**
     * @return array{reply: string|null, needs_human: bool, reason: string|null}
     */
    private function parseResponse(string $text): array
    {
        $clean = trim($text);

        if ($clean === '') {
            throw new RuntimeException('El asistente IA no devolvió una respuesta.');
        }

        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;

        $start = strpos($clean, '{');
        $end = strrpos($clean, '}');

        if ($start === false || $end === false || $end < $start) {
            throw new RuntimeException('El asistente IA devolvió una respuesta con formato inválido.');
        }

        $decoded = json_decode(substr($clean, $start, $end - $start + 1), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('El asistente IA devolvió una respuesta con formato inválido.');
        }

        $reply = isset($decoded['reply']) && is_string($decoded['reply'])
            ? trim($decoded['reply'])
            : null;
        $needsHuman = filter_var($decoded['needs_human'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $reason = isset($decoded['reason']) && is_string($decoded['reason'])
            ? trim($decoded['reason'])
            : null;

        if ($reply === '' || $reply === null) {
            $reply = null;
            $needsHuman = true;
        }

        return [
            'reply' => $reply,
            'needs_human' => $needsHuman,
            'reason' => $reason !== '' ? $reason : null,
        ];
    }

    private function systemPrompt(SupportConversation $conversation, Tenant $tenant): string
    {
        $guidePath = (string) config('support.ai.guide_path', resource_path('support/ai-guide.md'));
        $guide = is_file($guidePath) ? trim((string) file_get_contents($guidePath)) : '';
        $timezone = $tenant->timezone ?: (string) config('app.timezone', 'UTC');
        $now = now($timezone)->format('Y-m-d H:i');
        $plan = $tenant->subscription?->plan?->name ?? 'Sin plan asignado';
        $subscriptionStatus = $tenant->subscription?->status?->label() ?? 'Sin suscripción';

        return <<<PROMPT
Eres el Asistente de soporte de TiendaLEVA. Atiendes consultas de usuarios de tiendas en español, de forma clara, amable y breve.

Reglas obligatorias:
- Usa únicamente la guía de uso y el historial de la conversación para responder.
- No inventes funciones, botones, rutas ni datos de la cuenta.
- No pidas contraseñas, PIN, códigos de acceso, tokens ni datos de tarjetas.
- No puedes consultar ventas, stock, caja, suscripciones ni usuarios reales; si la consulta requiere datos específicos de la cuenta, marca needs_human=true.
- Si el usuario pide hablar con una persona, si hay queja, facturación, suscripción, reembolso, cancelación, error grave, pérdida de datos o seguridad, marca needs_human=true.
- Si no estás seguro o la consulta está fuera de TiendaLEVA, marca needs_human=true.
- Cuando needs_human=true, puedes dejar reply con un mensaje breve indicando que canalizarás la consulta con una persona del equipo.
- Responde SIEMPRE con un único objeto JSON válido, sin Markdown, con esta forma exacta:
  {"reply": "texto para el usuario o null", "needs_human": false, "reason": "motivo breve o null"}

Contexto actual:
- Tienda: {$tenant->name}
- Zona horaria: {$timezone}
- Fecha y hora local: {$now}
- Plan: {$plan}
- Estado de suscripción: {$subscriptionStatus}
- Conversación: {$conversation->subject} (categoría: {$conversation->category})

Guía de uso de TiendaLEVA:
{$guide}
PROMPT;
    }

    private function messageContent(SupportMessage $message): string
    {
        $body = trim((string) ($message->body ?? ''));
        $attachments = $message->attachments
            ->map(fn ($attachment): string => '[Adjunto: '.$attachment->original_name.']')
            ->implode(' ');

        $content = trim($body.' '.$attachments);

        if ($content === '') {
            return '';
        }

        if ($message->sender_type === SupportMessage::SENDER_PLATFORM) {
            $content = '[Soporte humano] '.$content;
        }

        return $content;
    }

    private function requiresHumanByKeyword(string $text): bool
    {
        if (trim($text) === '') {
            return false;
        }

        return preg_match(
            '/\b(hablar con (una )?(persona|humano|agente)|soporte humano|agente humano|quiero (hablar|pasar) con (alguien|una persona|humano)|queja formal|reembolso de (mi|la) suscripci[oó]n|cancelar (mi |la )?suscripci[oó]n)\b/iu',
            $text,
        ) === 1;
    }
}
