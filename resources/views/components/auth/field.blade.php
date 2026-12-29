@props(['name', 'label', 'type' => 'text', 'hint' => null])
@php($id = $attributes->get('id', $name))
<div class="flex flex-col gap-1.5">
    <div class="flex items-baseline justify-between">
        <label for="{{ $id }}" class="text-sm font-semibold">{{ $label }} @if ($attributes->has('required'))<x-required />@endif</label>
        {{ $aside ?? '' }}
    </div>
    @if ($type === 'password')
        {{-- Password with a show/hide toggle; without JavaScript it stays a normal hidden password field. --}}
        <div x-data="{ show: false }" class="relative">
            <input id="{{ $id }}" name="{{ $name }}" type="password" x-bind:type="show ? 'text' : 'password'"
                {{ $attributes->except('id')->class(['h-12 w-full rounded-[10px] bg-white ps-3.5 pe-12 text-base text-gray-900 placeholder:text-gray-500 focus:outline-2 focus:outline-offset-2 focus:outline-[#C8102E]', $errors->has($name) ? 'border-2 border-red-700' : 'border border-gray-300']) }}
                @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
            <button type="button" x-on:click="show = ! show"
                aria-label="Show password" x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                aria-pressed="false" x-bind:aria-pressed="show.toString()" aria-controls="{{ $id }}"
                class="absolute inset-y-0 end-0 flex w-11 items-center justify-center rounded-e-[10px] text-gray-500 hover:text-gray-800 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#C8102E]">
                <svg x-show="! show" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg x-show="show" x-cloak width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.5 0-10-7-10-7a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24M1 1l22 22"/></svg>
            </button>
        </div>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
            {{ $attributes->except('id')->class(['h-12 w-full rounded-[10px] bg-white px-3.5 text-base text-gray-900 placeholder:text-gray-500 focus:outline-2 focus:outline-offset-2 focus:outline-[#C8102E]', $errors->has($name) ? 'border-2 border-red-700' : 'border border-gray-300']) }}
            @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
    @endif
    @if ($hint)
        <span class="text-xs text-gray-600">{{ $hint }}</span>
    @endif
    @error($name)
        <span id="{{ $id }}-error" class="flex items-center gap-1.5 text-[13px] text-red-700">
            <svg class="flex-none" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5M12 16h.01"></path></svg>
            {{ $message }}
        </span>
    @enderror
</div>
