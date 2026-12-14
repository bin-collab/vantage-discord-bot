<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        @if ($this->canEdit())
            <div>
                <x-filament::button type="submit">
                    {{ __('content.welcome.actions.save') }}
                </x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>
