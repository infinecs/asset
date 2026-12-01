@extends('layouts.app')

@section('title', 'Duplicate ' . $asset->asset_tag . ' - IT Asset Management')
@section('page-title', 'Duplicate Asset')

@php
    $oldItems = collect(old('items', []))->map(fn ($item) => [
        'tag' => $item['asset_tag_suffix'] ?? '',
        'serial' => $item['serial_number'] ?? '',
        'service' => $item['service_tag'] ?? '',
    ])->values();
    $rowErrors = collect($errors->getMessages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'items.'))
        ->map(fn ($messages) => $messages[0]);
    $specs = array_filter([
        'Brand' => $asset->brand_label !== '-' ? $asset->brand_label : null,
        'Model' => $asset->model,
        'Category' => $asset->category?->name,
        'Location' => $asset->location?->name,
        'CPU' => $asset->cpu,
        'RAM' => $asset->ram,
        'Storage' => $asset->storage,
        'Display' => $asset->display,
        'Purchased' => $asset->purchase_date?->format('d M Y'),
        'Cost' => $asset->purchase_cost !== null ? number_format((float) $asset->purchase_cost, 2) : null,
        'Warranty until' => $asset->warranty_expiry?->format('d M Y'),
    ]);
@endphp

@section('content')
<div class="flex justify-center">
    <div class="w-full max-w-4xl">
        <div class="card mb-4">
            <div class="card-header">
                <div>
                    <h5 class="text-base font-semibold text-slate-900 dark:text-white">Duplicate {{ $asset->name }}</h5>
                    <p class="text-sm text-slate-500 dark:text-slate-400">From <code>{{ $asset->asset_tag }}</code>. Each copy keeps these details and starts as Available, unassigned.</p>
                </div>
            </div>
            <div class="card-body">
                @if($specs)
                <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3 lg:grid-cols-4">
                    @foreach($specs as $label => $value)
                    <div>
                        <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                        <dd class="font-medium text-slate-800 dark:text-slate-100">{{ $value }}</dd>
                    </div>
                    @endforeach
                </dl>
                @else
                <p class="text-sm text-slate-500 dark:text-slate-400">No spec details on the original yet.</p>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('assets.duplicate.store', $asset) }}" class="card"
              x-data="assetDuplicator({
                  prefix: @js($prefix),
                  startAfter: @js($startAfter),
                  used: @js($usedNumbers),
                  pad: @js($padWidth),
                  nameLabel: @js($nameLabel),
                  old: @js($oldItems),
                  errors: @js($rowErrors),
              })">
            @csrf
            <div class="card-header">
                <h6 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Copies</h6>
                <div class="flex items-center gap-2">
                    <label for="duplicate_quantity" class="text-sm text-slate-500 dark:text-slate-400">Quantity</label>
                    <input id="duplicate_quantity" type="number" min="1" max="50" class="field-input w-24"
                           x-model.number="quantity" @input="resize()">
                </div>
            </div>
            <div class="card-body">
                @error('items')<p class="field-error mb-3">{{ $message }}</p>@enderror
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-500 dark:text-slate-400">
                                <th class="w-10 pb-2 font-medium">#</th>
                                <th class="pb-2 font-medium">Asset Tag <span class="text-red-500">*</span></th>
                                <th class="pb-2 font-medium">Name</th>
                                <th class="pb-2 font-medium">Serial Number</th>
                                <th class="pb-2 font-medium">Service Tag</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, i) in rows" :key="row.key">
                                <tr class="align-top">
                                    <td class="py-1.5 pr-2 text-slate-400" x-text="i + 1"></td>
                                    <td class="py-1.5 pr-2">
                                        <div class="flex">
                                            <span class="inline-flex items-center rounded-l-lg border border-r-0 border-slate-300 bg-slate-100 px-3 text-sm font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300" x-text="prefix"></span>
                                            <input type="text" class="field-input rounded-l-none" required maxlength="50"
                                                   :name="`items[${i}][asset_tag_suffix]`" x-model="row.tag"
                                                   :class="error(i, 'asset_tag') && 'is-invalid'">
                                        </div>
                                        <p class="field-error" x-show="error(i, 'asset_tag')" x-text="error(i, 'asset_tag')"></p>
                                    </td>
                                    <td class="whitespace-nowrap py-1.5 pr-2 pt-3.5 font-medium text-slate-700 dark:text-slate-200" x-text="nameFor(row.tag)"></td>
                                    <td class="py-1.5 pr-2">
                                        <input type="text" class="field-input" maxlength="255" placeholder="Serial number"
                                               :name="`items[${i}][serial_number]`" x-model="row.serial"
                                               :class="error(i, 'serial_number') && 'is-invalid'"
                                               @keydown.enter.prevent="focusNext($event, i)">
                                        <p class="field-error" x-show="error(i, 'serial_number')" x-text="error(i, 'serial_number')"></p>
                                    </td>
                                    <td class="py-1.5">
                                        <input type="text" class="field-input" maxlength="255" placeholder="Optional"
                                               :name="`items[${i}][service_tag]`" x-model="row.service">
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="field-hint mt-2">Tags count up from {{ $asset->asset_tag }}, skipping ones already in use. Press Enter in a serial number box to jump to the next row, which suits a barcode scanner.</p>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                <a href="{{ route('assets.show', $asset) }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-copy"></i><span x-text="`Create ${rows.length} ${rows.length === 1 ? 'copy' : 'copies'}`"></span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function assetDuplicator({ prefix, startAfter, used, pad, nameLabel, old, errors }) {
        let key = 0;

        return {
            prefix,
            errors,
            quantity: old.length || 1,
            rows: old.map(item => ({ key: key++, ...item })),

            init() {
                this.resize();
            },

            // Next tag after the last row, skipping numbers already in the database or in the list.
            nextTag() {
                const taken = new Set([...used, ...this.rows.map(r => /^\d+$/.test(r.tag) ? Number(r.tag) : null)]);
                const last = this.rows.length ? Number(this.rows[this.rows.length - 1].tag) : NaN;
                let n = (Number.isFinite(last) ? last : startAfter) + 1;
                while (taken.has(n)) {
                    n++;
                }
                return String(n).padStart(pad, '0');
            },

            resize() {
                const target = Math.min(50, Math.max(1, Number(this.quantity) || 1));
                while (this.rows.length < target) {
                    this.rows.push({ key: key++, tag: this.nextTag(), serial: '', service: '' });
                }
                this.rows.splice(target);
            },

            // Mirrors Asset::nameFromTag(): 024 -> INFINECS24.
            nameFor(tag) {
                tag = (tag || '').trim();
                if (!tag) {
                    return '';
                }
                return ('INFINECS' + nameLabel + (/^\d+$/.test(tag) ? String(parseInt(tag, 10)) : tag)).toUpperCase();
            },

            error(i, field) {
                return this.errors[`items.${i}.${field}`] || this.errors[`items.${i}.${field}_suffix`] || '';
            },

            focusNext(event, i) {
                const inputs = this.$root.querySelectorAll('input[name$="[serial_number]"]');
                inputs[i + 1]?.focus();
            },
        };
    }
</script>
@endpush
