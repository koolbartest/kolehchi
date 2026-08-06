<div class="bg-white border rounded-lg p-6 max-w-xl">
    <h1 class="text-lg font-bold mb-4">{{ __('admin.commercial_advertisements_create_title') }}</h1>

    @error('form') <p role="alert" class="text-brand-red text-sm mb-4">{{ $message }}</p> @enderror

    <form wire:submit="save" class="space-y-4">
        <div>
            <label for="ca-create-type" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_type') }}</label>
            <select id="ca-create-type" wire:model="type" class="w-full border rounded p-2">
                <option value="">{{ __('admin.commercial_advertisements_type_select_placeholder') }}</option>
                <option value="text">{{ __('admin.commercial_advertisements_type_text') }}</option>
                <option value="banner">{{ __('admin.commercial_advertisements_type_banner') }}</option>
            </select>
            @error('type') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ca-create-placement" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_placement') }}</label>
            <select id="ca-create-placement" wire:model="placement" class="w-full border rounded p-2">
                <option value="">{{ __('admin.commercial_advertisements_placement_select_placeholder') }}</option>
                <option value="home_banner">{{ __('admin.commercial_advertisements_placement_home_banner') }}</option>
                <option value="search_banner">{{ __('admin.commercial_advertisements_placement_search_banner') }}</option>
                <option value="cargo_listing">{{ __('admin.commercial_advertisements_placement_cargo_listing') }}</option>
                <option value="traveler_listing">{{ __('admin.commercial_advertisements_placement_traveler_listing') }}</option>
                <option value="companion_listing">{{ __('admin.commercial_advertisements_placement_companion_listing') }}</option>
            </select>
            @error('placement') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ca-create-title" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_title') }}</label>
            <input id="ca-create-title" type="text" wire:model="title" class="w-full border rounded p-2">
            @error('title') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ca-create-body" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_body') }}</label>
            <textarea id="ca-create-body" wire:model="body" class="w-full border rounded p-2" rows="4"></textarea>
            @error('body') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ca-create-image-path" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_image_path') }}</label>
            <input id="ca-create-image-path" type="text" wire:model="image_path" class="w-full border rounded p-2">
            @error('image_path') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ca-create-link-url" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_link_url') }}</label>
            <input id="ca-create-link-url" type="text" wire:model="link_url" class="w-full border rounded p-2">
            @error('link_url') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="ca-create-starts-at" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_starts_at') }}</label>
                <input id="ca-create-starts-at" type="datetime-local" wire:model="starts_at" class="w-full border rounded p-2">
                @error('starts_at') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ca-create-ends-at" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_ends_at') }}</label>
                <input id="ca-create-ends-at" type="datetime-local" wire:model="ends_at" class="w-full border rounded p-2">
                @error('ends_at') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="ca-create-rotation-weight" class="block text-sm mb-1">{{ __('admin.commercial_advertisements_field_rotation_weight') }}</label>
            <input id="ca-create-rotation-weight" type="number" min="1" step="1" wire:model="rotation_weight" class="w-full border rounded p-2">
            @error('rotation_weight') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center gap-4">
            <button
                type="submit"
                class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                <span wire:loading.remove wire:target="save">{{ __('admin.commercial_advertisements_submit') }}</span>
                <span wire:loading wire:target="save">...</span>
            </button>
            <a href="{{ route('admin.commercial-advertisements') }}" class="inline-flex items-center min-h-11 text-sm text-gray-600">
                {{ __('admin.commercial_advertisements_cancel') }}
            </a>
        </div>
    </form>
</div>
