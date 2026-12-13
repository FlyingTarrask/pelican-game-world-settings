<x-filament-panels::page>
    @if ($this->showOfflineWarning())
        <div role="alert" style="margin-bottom: 1rem; border-radius: 0.75rem; border: 1px solid #b45309; background: #fffbeb; color: #78350f; padding: 0.875rem 1rem;">
            {{ $this->ui('offline_warning') }}
        </div>
    @endif

    @if ($missing = $this->missingVariablesMessage($this->missingVariableNames()))
        <div role="alert" style="margin-bottom: 1rem; border-radius: 0.75rem; border: 1px solid #b45309; background: #fffbeb; color: #78350f; padding: 0.875rem 1rem;">
            {{ $missing }}
        </div>
    @endif

    @if ($options = $this->bepInExFileOptions())
        <div style="margin-bottom: 1rem; display: flex; gap: 0.75rem; align-items: end; flex-wrap: wrap;">
            <label style="display: flex; flex-direction: column; gap: 0.25rem; min-width: 16rem;">
                <span>{{ $this->ui('bepinex_file') }}</span>
                <select wire:model.live="selectedBepInExFile">
                    @foreach ($options as $path => $label)
                        <option value="{{ $path }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label style="display: flex; flex-direction: column; gap: 0.25rem;">
                <span>{{ $this->ui('bepinex_filter') }}</span>
                <input type="search" wire:model.live.debounce.300ms="bepinexFileFilter" />
            </label>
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
