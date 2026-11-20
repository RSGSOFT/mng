{{--
    PATTERN: inline action panel. This is how the panel asks for input before a state change on a
    detail page (orders/show, offers/show, agreements/show, tenders/show, leads/show header forms,
    portal/offer-show). It is not an <x-component>: paste it into the show view below the header card.

    Livewire class:
        public string $panel = '';
        public function openPanel(string $panel): void { $this->resetValidation(); $this->panel = $panel; }
        public function closePanel(): void { $this->reset(['panel', 'reason']); }
        public function cancel(): void
        {
            $this->authorize('cancel', $this->widget);
            $this->validate(['reason' => ['required', 'string', 'max:2000']]);
            app(CancelWidget::class)->handle($this->widget, $this->reason, auth()->user());
            session()->flash('status', __('widgets.flash.cancelled'));
            $this->closePanel();
        }

    Rules:
    - One panel at a time; the opener button sits in the header action row under the same @can.
    - Red 2px border marks "you are about to change this record"; title is the h3 (panel-title).
    - Submit button style follows the action: btn-primary for forward steps, btn-danger-outline for
      cancel / close / reject. Cancel button always closes without side effects.
    - Simple yes/no actions do not need a panel: wire:confirm="{{ __('widgets.confirm_x') }}" on the button.
    - Semantics: the real pages put role="dialog" on this <section> without aria-modal. It is not modal
      (the page stays interactive), so new pages use a labelled region (aria-labelledby, no role="dialog").
--}}
@if ($panel !== '')
    <section class="card border-2 border-brand-600 p-5" aria-labelledby="panel-title" data-panel="{{ $panel }}">
        <h3 id="panel-title" class="font-semibold text-ink">{{ __('widgets.panels.'.$panel) }}</h3>

        @if ($panel === 'assign')
            <div class="mt-4 max-w-sm">
                <label for="p-owner" class="form-label">{{ __('widgets.fields.owner') }}</label>
                <select wire:model="newOwnerId" id="p-owner" class="form-input">
                    @foreach ($this->assignableOwners as $candidate)
                        <option value="{{ $candidate->id }}" wire:key="p-owner-{{ $candidate->id }}">{{ $candidate->name }}</option>
                    @endforeach
                </select>
                @error('newOwnerId') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        @endif

        @if (in_array($panel, ['cancel', 'reject'], true))
            <div class="mt-4">
                <label for="p-reason" class="form-label">{{ __('widgets.fields.'.$panel.'_reason') }}</label>
                <textarea wire:model="reason" id="p-reason" rows="2" class="form-input" maxlength="2000"></textarea>
                @error('reason') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        @endif

        <div class="mt-4 flex justify-end gap-3">
            <button type="button" wire:click="closePanel" class="btn btn-secondary">{{ __('common.cancel') }}</button>
            @php($submitAction = ['assign' => 'assign', 'cancel' => 'cancel', 'reject' => 'reject'][$panel])
            <button type="button" wire:click="{{ $submitAction }}" wire:loading.attr="disabled" wire:target="{{ $submitAction }}"
                    @class(['btn', 'btn-primary' => $panel === 'assign', 'btn-danger-outline' => $panel !== 'assign'])
                    data-confirm-panel>{{ __('widgets.panels.confirm_'.$panel) }}</button>
        </div>
    </section>
@endif
