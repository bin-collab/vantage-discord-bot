<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        @if ($this->canEdit())
            <div>
                <x-filament::button type="submit">
                    保存欢迎消息配置
                </x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>
