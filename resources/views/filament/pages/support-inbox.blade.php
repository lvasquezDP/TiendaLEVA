<x-filament-panels::page>
    <style>
        .si-shell {
            display: grid;
            grid-template-columns: minmax(280px, 340px) minmax(0, 1fr);
            gap: 1rem;
            min-height: 70vh;
        }
        @media (max-width: 960px) {
            .si-shell { grid-template-columns: 1fr; }
        }
        .si-panel {
            border: 1px solid rgba(127, 127, 127, .25);
            border-radius: .75rem;
            background: rgba(127, 127, 127, .04);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }
        .si-filters {
            display: grid;
            gap: .5rem;
            padding: .75rem;
            border-bottom: 1px solid rgba(127, 127, 127, .2);
        }
        .si-input, .si-select, .si-textarea {
            width: 100%;
            border: 1px solid rgba(127, 127, 127, .3);
            border-radius: .5rem;
            background: transparent;
            color: inherit;
            padding: .5rem .65rem;
            font-size: .875rem;
            line-height: 1.35;
        }
        .si-textarea { resize: vertical; min-height: 90px; }
        .si-select option { color: #111; }
        .si-conversations {
            overflow-y: auto;
            max-height: calc(70vh - 125px);
            display: grid;
        }
        .si-conv {
            display: block;
            width: 100%;
            text-align: left;
            padding: .8rem .85rem;
            border: 0;
            border-bottom: 1px solid rgba(127, 127, 127, .16);
            background: transparent;
            color: inherit;
            cursor: pointer;
            font: inherit;
        }
        .si-conv:hover { background: rgba(127, 127, 127, .08); }
        .si-conv.is-active { background: rgba(16, 185, 129, .12); box-shadow: inset 3px 0 0 #10b981; }
        .si-conv-top { display: flex; gap: .5rem; align-items: center; justify-content: space-between; }
        .si-conv-subject { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .si-meta { opacity: .68; font-size: .75rem; margin-top: .2rem; }
        .si-preview { opacity: .78; font-size: .8rem; margin-top: .35rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .si-pill {
            display: inline-flex;
            align-items: center;
            gap: .25rem;
            border-radius: 999px;
            padding: .15rem .5rem;
            font-size: .7rem;
            font-weight: 600;
            background: rgba(127, 127, 127, .16);
            white-space: nowrap;
        }
        .si-pill.is-open { background: rgba(245, 158, 11, .18); color: #b45309; }
        .si-pill.is-pending { background: rgba(59, 130, 246, .18); color: #1d4ed8; }
        .si-pill.is-ai { background: rgba(16, 185, 129, .18); color: #047857; }
        .si-pill.is-closed { background: rgba(107, 114, 128, .18); color: #4b5563; }
        .si-pill.is-unread { background: #ef4444; color: #fff; }
        .si-thread { display: flex; flex-direction: column; min-height: 0; }
        .si-thread-head {
            padding: .9rem 1rem;
            border-bottom: 1px solid rgba(127, 127, 127, .22);
            display: grid;
            gap: .7rem;
        }
        .si-thread-controls { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .si-thread-controls .si-select { width: auto; min-width: 140px; }
        .si-thread-body {
            padding: 1rem;
            overflow-y: auto;
            max-height: calc(70vh - 250px);
            display: grid;
            gap: .75rem;
            align-content: start;
        }
        .si-message { max-width: 88%; display: grid; gap: .25rem; }
        .si-message.is-tenant { justify-self: end; }
        .si-message.is-support { justify-self: start; }
        .si-bubble {
            border-radius: .8rem;
            padding: .65rem .8rem;
            border: 1px solid rgba(127, 127, 127, .22);
            background: rgba(127, 127, 127, .07);
            font-size: .9rem;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .si-message.is-tenant .si-bubble {
            background: rgba(16, 185, 129, .14);
            border-color: rgba(16, 185, 129, .28);
        }
        .si-message.is-ai .si-bubble { background: rgba(59, 130, 246, .08); }
        .si-message-head { font-size: .72rem; opacity: .7; display: flex; gap: .35rem; flex-wrap: wrap; }
        .si-message.is-tenant .si-message-head { justify-content: flex-end; }
        .si-attachments { display: grid; gap: .35rem; margin-top: .45rem; }
        .si-attachment {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            font-size: .78rem;
            text-decoration: underline;
            color: inherit;
            opacity: .9;
        }
        .si-attachment img { max-height: 150px; max-width: 100%; border-radius: .5rem; margin-top: .25rem; }
        .si-reply {
            border-top: 1px solid rgba(127, 127, 127, .22);
            padding: .9rem 1rem;
            display: grid;
            gap: .55rem;
        }
        .si-reply-row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
        .si-error { color: #ef4444; font-size: .78rem; }
        .si-empty { padding: 2rem 1rem; text-align: center; opacity: .65; font-size: .875rem; }
        .si-online { font-size: .75rem; opacity: .75; }
        .si-escalation {
            font-size: .78rem;
            border: 1px solid rgba(245, 158, 11, .35);
            background: rgba(245, 158, 11, .1);
            border-radius: .5rem;
            padding: .45rem .65rem;
        }
        .si-file-list { display: flex; flex-wrap: wrap; gap: .35rem; font-size: .75rem; opacity: .8; }
    </style>

    <div class="si-shell">
        <aside class="si-panel">
            <div class="si-filters">
                <input
                    type="search"
                    class="si-input"
                    placeholder="Buscar por asunto o tienda..."
                    wire:model.live.debounce.300ms="search"
                >
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: .5rem;">
                    <select class="si-select" wire:model.live="statusFilter" aria-label="Filtrar por estado">
                        <option value="all">Todos los estados</option>
                        @foreach ($filterStatusOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <select class="si-select" wire:model.live="assignmentFilter" aria-label="Filtrar por asignación">
                        <option value="all">Todas</option>
                        <option value="mine">Asignadas a mí</option>
                        <option value="unassigned">Sin asignar</option>
                    </select>
                </div>
            </div>

            <div class="si-conversations">
                @forelse ($conversations as $conversation)
                    <button
                        type="button"
                        wire:key="support-conversation-{{ $conversation['id'] }}"
                        wire:click="selectConversation({{ $conversation['id'] }})"
                        class="si-conv {{ $selectedConversation !== null && $selectedConversation['id'] === $conversation['id'] ? 'is-active' : '' }}"
                    >
                        <div class="si-conv-top">
                            <span class="si-conv-subject">{{ $conversation['subject'] }}</span>
                            <span style="display: inline-flex; align-items: center; gap: .35rem;">
                                @if (($conversation['unread_count'] ?? 0) > 0)
                                    <span class="si-pill is-unread">{{ $conversation['unread_count'] }}</span>
                                @endif
                                <span class="si-pill is-{{ $conversation['status'] }}">{{ $conversation['status_label'] }}</span>
                            </span>
                        </div>
                        <div class="si-meta">
                            {{ $conversation['tenant_name'] ?? 'Tienda' }}
                            @if ($conversation['assigned_to_name'])
                                · Asignada a {{ $conversation['assigned_to_name'] }}
                            @else
                                · Sin asignar
                            @endif
                        </div>
                        <div class="si-preview">
                            {{ $conversation['last_message_preview'] !== '' ? $conversation['last_message_preview'] : 'Sin mensajes' }}
                        </div>
                        <div class="si-meta">
                            {{ $conversation['category_label'] }}
                            @if ($conversation['last_message_at'])
                                · {{ \Illuminate\Support\Carbon::parse($conversation['last_message_at'])->diffForHumans() }}
                            @endif
                        </div>
                    </button>
                @empty
                    <div class="si-empty">No hay conversaciones con estos filtros.</div>
                @endforelse
            </div>
        </aside>

        <section class="si-panel si-thread">
            @if ($selectedConversation === null)
                <div class="si-empty">
                    Selecciona una conversación de la lista para ver los mensajes y responder.
                </div>
            @else
                <div class="si-thread-head">
                    <div style="display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .5rem;">
                        <div>
                            <div style="font-size: 1.05rem; font-weight: 700;">{{ $selectedConversation['subject'] }}</div>
                            <div class="si-meta">
                                {{ $selectedConversation['tenant_name'] ?? 'Tienda' }}
                                · {{ $selectedConversation['category_label'] }}
                                · Creada por {{ $selectedConversation['created_by_name'] }}
                            </div>
                        </div>
                        <span class="si-pill is-{{ $selectedConversation['status'] }}">
                            {{ $selectedConversation['status_label'] }}
                        </span>
                    </div>

                    <div class="si-thread-controls">
                        <select
                            class="si-select"
                            wire:change="updateStatus($event.target.value)"
                            aria-label="Cambiar estado"
                        >
                            @if ($selectedConversation['status'] === 'ai')
                                <option value="" selected disabled>Asistente IA</option>
                            @endif
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($selectedConversation['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>

                        <select
                            class="si-select"
                            wire:change="assignTo($event.target.value)"
                            aria-label="Asignar agente"
                        >
                            <option value="">Sin asignar</option>
                            @foreach ($agents as $agent)
                                <option
                                    value="{{ $agent['id'] }}"
                                    @selected((string) ($selectedConversation['assigned_to_user_id'] ?? '') === (string) $agent['id'])
                                >
                                    {{ $agent['name'] }}
                                </option>
                            @endforeach
                        </select>

                        <button type="button" class="si-pill" style="cursor: pointer;" wire:click="assignToMe">
                            Asignarme
                        </button>

                        @if ($aiAvailable && ! $selectedConversation['ai_enabled'])
                            <button type="button" class="si-pill" style="cursor: pointer;" wire:click="reactivateAi">
                                Reactivar IA
                            </button>
                        @endif

                        <span class="si-online">
                            En línea:
                            @php
                                $onlineNames = collect($onlineMembers)
                                    ->map(fn ($member) => is_array($member) ? ($member['name'] ?? null) : null)
                                    ->filter()
                                    ->unique()
                                    ->values();
                            @endphp
                            {{ $onlineNames->isNotEmpty() ? $onlineNames->implode(', ') : 'sin otros usuarios' }}
                        </span>
                    </div>

                    @if ($selectedConversation['escalation_reason'])
                        <div class="si-escalation">
                            Motivo de escalamiento: {{ $selectedConversation['escalation_reason'] }}
                        </div>
                    @endif

                    @error('ai')
                        <div class="si-error">{{ $message }}</div>
                    @enderror
                    @error('assigned_to')
                        <div class="si-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="si-thread-body" wire:key="support-messages-{{ $selectedConversation['id'] }}">
                    @forelse ($selectedMessages as $message)
                        <div
                            wire:key="support-message-{{ $message['id'] }}"
                            class="si-message {{ $message['sender_type'] === 'tenant' ? 'is-tenant' : 'is-support' }} {{ $message['sender_type'] === 'ai' ? 'is-ai' : '' }}"
                        >
                            <div class="si-message-head">
                                <strong>{{ $message['sender_name'] }}</strong>
                                @if ($message['sender_role_label'])
                                    <span>· {{ $message['sender_role_label'] }}</span>
                                @endif
                                @if ($message['created_at'])
                                    <span>· {{ \Illuminate\Support\Carbon::parse($message['created_at'])->format('d/m/Y H:i') }}</span>
                                @endif
                            </div>
                            <div class="si-bubble">
                                {{ $message['body'] }}
                                @if (! empty($message['attachments']))
                                    <div class="si-attachments">
                                        @foreach ($message['attachments'] as $attachment)
                                            <a
                                                class="si-attachment"
                                                href="{{ $attachment['download_url'] }}"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                📎 {{ $attachment['original_name'] }}
                                            </a>
                                            @if ($attachment['is_image'] && $attachment['preview_url'])
                                                <a href="{{ $attachment['download_url'] }}" target="_blank" rel="noopener">
                                                    <img src="{{ $attachment['preview_url'] }}" alt="{{ $attachment['original_name'] }}">
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="si-empty">Esta conversación aún no tiene mensajes.</div>
                    @endforelse
                </div>

                <form class="si-reply" wire:submit="sendReply">
                    <textarea
                        class="si-textarea"
                        wire:model.blur="replyBody"
                        placeholder="Escribe una respuesta..."
                        maxlength="4000"
                        aria-label="Respuesta"
                    ></textarea>
                    @error('replyBody')
                        <div class="si-error">{{ $message }}</div>
                    @enderror

                    <div class="si-reply-row">
                        <div>
                            <input
                                type="file"
                                wire:model="replyAttachments"
                                multiple
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                aria-label="Adjuntar archivos"
                            >
                            <div class="si-meta">
                                Máximo {{ $maxAttachments }} archivos, {{ round($maxFileSizeKb / 1024) }} MB cada uno (JPG, PNG, WebP o PDF).
                            </div>
                            @if (! empty($replyAttachments))
                                <div class="si-file-list">
                                    @foreach ($replyAttachments as $file)
                                        <span wire:key="support-upload-{{ $loop->index }}">📎 {{ $file->getClientOriginalName() }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @error('replyAttachments')
                                <div class="si-error">{{ $message }}</div>
                            @enderror
                            @error('replyAttachments.*')
                                <div class="si-error">{{ $message }}</div>
                            @enderror
                        </div>

                        <x-filament::button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="sendReply,replyAttachments"
                        >
                            <span wire:loading.remove wire:target="sendReply">Enviar respuesta</span>
                            <span wire:loading wire:target="sendReply">Enviando...</span>
                        </x-filament::button>
                    </div>
                </form>
            @endif
        </section>
    </div>
</x-filament-panels::page>
