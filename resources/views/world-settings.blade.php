<x-filament-panels::page>
    @if ($this->showOfflineWarning())
        <div role="alert" style="margin-bottom: 1rem; border-radius: 0.75rem; border: 1px solid #b45309; background: #fffbeb; color: #78350f; padding: 0.875rem 1rem;">
            {{ $this->ui('offline_warning') }}
        </div>
    @endif

    <form wire:submit="save">
        {{ $this->getSchema('form') }}

        <div style="margin-top: 1rem;">
            @if ($this->canWrite())
                <x-filament::button type="submit">
                    {{ $this->ui('save') }}
                </x-filament::button>
            @else
                <x-filament::button type="button" color="gray" disabled>
                    {{ $this->ui('save') }}
                </x-filament::button>
            @endif
        </div>
    </form>
</x-filament-panels::page>
