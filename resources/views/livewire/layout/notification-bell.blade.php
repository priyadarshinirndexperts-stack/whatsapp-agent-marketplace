<div class="relative" wire:poll.5s="pollNotifications" x-data="{ open: false }">
    <button type="button" @click="open = !open"
        class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
        aria-label="Notifications" title="Notifications">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round"
                d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
        </svg>

        @if ($unreadCount > 0)
            <span
                class="absolute -right-1 -top-1 inline-flex min-w-[18px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-4 text-white">
                {{ $unreadCount > 9 ? '9+' : $unreadCount }}
            </span>
        @endif
    </button>

    <div x-show="open" x-transition.opacity @click.outside="open = false" style="display: none;"
        class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl sm:w-96">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Notifications</h3>
            </div>

            @if ($unreadCount > 0)
                <button type="button" wire:click="markAllAsRead"
                    class="text-xs font-medium text-emerald-700 hover:underline">
                    Mark all read
                </button>
            @endif
        </div>

        <div class="max-h-80 divide-y divide-slate-100 overflow-y-auto">
            @forelse ($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $severity = (string) ($data['severity'] ?? 'info');
                    $dotColor = match ($severity) {
                        'urgent' => 'bg-rose-500',
                        'warning' => 'bg-amber-500',
                        default => 'bg-emerald-500',
                    };
                @endphp
                <button type="button" wire:key="notif-{{ $notification->id }}"
                    wire:click="openNotification('{{ $notification->id }}')" @click="open = false"
                    class="flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-slate-50 {{ $notification->read_at === null ? 'bg-emerald-50/40' : '' }}">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $dotColor }}"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-xs font-semibold text-slate-900">
                                {{ $data['title'] ?? 'Workspace Alert' }}
                            </p>
                            <span class="shrink-0 text-[10px] text-slate-400">
                                {{ $notification->created_at?->diffForHumans(short: true) }}
                            </span>
                        </div>
                        @if (!empty($data['body']))
                            <p class="mt-0.5 line-clamp-2 text-xs text-slate-600">
                                {{ $data['body'] }}
                            </p>
                        @endif
                    </div>
                </button>
            @empty
                <div class="px-4 py-8 text-center">
                    <p class="text-xs font-medium text-slate-700">No notifications yet</p>
                </div>
            @endforelse
        </div>
    </div>
</div>