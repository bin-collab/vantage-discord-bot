@php
    use App\Support\AdminLocale;

    $currentLocale = AdminLocale::normalize(app()->getLocale());
    $options = AdminLocale::options();
    $currentLabel = $options[$currentLocale] ?? $options[AdminLocale::DEFAULT];
    $otherOptions = array_filter(
        $options,
        static fn(string $code): bool => $code !== $currentLocale,
        ARRAY_FILTER_USE_KEY,
    );
    $isLoginContext = ($context ?? 'topbar') === 'login';
@endphp

@once
    <style>
        .vantage-locale-login-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-top: 0;
        }

        .vantage-locale-dropdown {
            position: relative;
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
        }

        .vantage-locale-dropdown--topbar {
            margin-inline-end: 0.5rem;
        }

        .vantage-locale-trigger {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.375rem 0.5rem;
            border: none;
            border-radius: 0.5rem;
            background: transparent;
            color: var(--gray-700, #374151);
            font-size: 0.875rem;
            font-weight: 500;
            line-height: 1.25rem;
            white-space: nowrap;
            cursor: pointer;
            transition: color 150ms ease, background-color 150ms ease;
        }

        .vantage-locale-trigger:hover,
        .vantage-locale-trigger--open {
            color: var(--primary-600, #d97706);
        }

        .dark .vantage-locale-trigger {
            color: var(--gray-200, #e5e7eb);
        }

        .dark .vantage-locale-trigger:hover,
        .dark .vantage-locale-trigger--open {
            color: var(--primary-400, #fbbf24);
        }

        .vantage-locale-globe {
            width: 1.05rem;
            height: 1.05rem;
            flex-shrink: 0;
        }

        .vantage-locale-chevron {
            width: 0.85rem;
            height: 0.85rem;
            flex-shrink: 0;
            transition: transform 150ms ease;
        }

        .vantage-locale-chevron--open {
            transform: rotate(180deg);
        }

        .vantage-locale-menu-wrap {
            position: absolute;
            top: calc(100% + 0.375rem);
            z-index: 50;
        }

        .vantage-locale-menu-wrap--right {
            right: 0;
        }

        .vantage-locale-menu-wrap--center {
            left: 50%;
            transform: translateX(-50%);
        }

        .vantage-locale-menu {
            min-width: 7.5rem;
            padding: 0.375rem;
            border-radius: 0.75rem;
            border: 1px solid var(--gray-200, #e5e7eb);
            background-color: #ffffff;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.08), 0 4px 10px -4px rgba(0, 0, 0, 0.04);
        }

        .dark .vantage-locale-menu {
            border-color: rgba(255, 255, 255, 0.12);
            background-color: var(--gray-900, #18181b);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.45);
        }

        .vantage-locale-form {
            display: block;
            margin: 0;
            padding: 0;
        }

        .vantage-locale-item {
            display: flex;
            align-items: center;
            width: 100%;
            padding: 0.5rem 0.75rem;
            border: none;
            border-radius: 0.5rem;
            background: transparent;
            color: var(--gray-700, #374151);
            font-size: 0.875rem;
            font-weight: 400;
            line-height: 1.25rem;
            text-align: left;
            white-space: nowrap;
            cursor: pointer;
            transition: background-color 150ms ease, color 150ms ease;
        }

        .vantage-locale-item:hover {
            background-color: var(--gray-100, #f3f4f6);
            color: var(--gray-950, #030712);
        }

        .dark .vantage-locale-item {
            color: var(--gray-200, #e5e7eb);
        }

        .dark .vantage-locale-item:hover {
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
        }
    </style>
@endonce

<div @if ($isLoginContext) class="vantage-locale-login-wrap" @endif>
    <div x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false"
        class="vantage-locale-dropdown {{ $isLoginContext ? '' : 'vantage-locale-dropdown--topbar' }}">
        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="menu"
            aria-label="{{ __('admin.locale.switch_label') }}" class="vantage-locale-trigger"
            :class="{ 'vantage-locale-trigger--open': open }">
            <svg class="vantage-locale-globe" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5a17.92 17.92 0 0 1-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418" />
            </svg>
            <span>{{ $currentLabel }}</span>
            <svg class="vantage-locale-chevron" :class="{ 'vantage-locale-chevron--open': open }"
                xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2"
                stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
            </svg>
        </button>

        <div
            class="vantage-locale-menu-wrap {{ $isLoginContext ? 'vantage-locale-menu-wrap--center' : 'vantage-locale-menu-wrap--right' }}">
            <div x-cloak x-show="open" x-transition.opacity.duration.120ms role="menu" class="vantage-locale-menu">
                @foreach ($otherOptions as $code => $label)
                    <form method="POST" action="{{ route('admin.locale.switch') }}" class="vantage-locale-form">
                        @csrf
                        <input type="hidden" name="locale" value="{{ $code }}" />
                        <button type="submit" role="menuitem" class="vantage-locale-item">
                            {{ $label }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
</div>