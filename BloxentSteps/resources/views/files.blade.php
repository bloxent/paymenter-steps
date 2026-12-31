{{-- Files that wait to be sent, and the key that adds some. --}}
<div class="bx-stack is-close">
    @if (count($files) < 5)
        <label class="bx-pick" for="{{ $id }}"><input id="{{ $id }}" type="file" multiple wire:model="files" accept=".{{ str_replace(',', ',.', \Paymenter\Extensions\Others\BloxentSteps\Works::KINDS) }}"><span>{{ __('bxsteps::t.files') }}</span></label>
        <p class="bx-quiet">{{ __('bxsteps::t.files_about') }}</p>
    @endif
    @foreach ($files as $n => $file) <p class="bx-row" wire:key="f{{ $n }}"><span style="overflow-wrap: anywhere">{{ $file->getClientOriginalName() }}</span><button type="button" class="bx-link" wire:click="dropFile({{ $n }})">{{ __('bxsteps::t.take_out') }}</button></p> @endforeach
    @error('files') <p class="bxt-bad">{{ $message }}</p> @enderror
    @error('files.*') <p class="bxt-bad">{{ $message }}</p> @enderror
</div>
