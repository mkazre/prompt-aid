{{-- Prompt Aid icon picker: live disc preview, colour tones, custom colour, searchable icon grid. --}}
<div
  class="pa-ip"
  x-data="{
    icon: $wire.$entangle(@js($statePath)),
    tone: $wire.$entangle(@js($tonePath)),
    color: $wire.$entangle(@js($colorPath)),
    @if ($labelPath) label: $wire.$entangle(@js($labelPath)), @else label: null, @endif
    fallback: @js($labelFallback),
    q: '',
    group: 'All',
    tones: @js(array_map(fn ($t) => $t['grad'], $tones)),
    isHex(v) { return typeof v === 'string' && /^#[0-9a-fA-F]{6}$/.test(v) },
    light(h) {
      const n = h.slice(1).match(/../g).map(c => parseInt(c, 16));
      return '#' + n.map(v => Math.round(v + (255 - v) * 0.32).toString(16).padStart(2, '0')).join('');
    },
    grad() { return this.isHex(this.color) ? 'linear-gradient(135deg,' + this.color + ',' + this.light(this.color) + ')' : (this.tones[this.tone] || this.tones.blue) },
    svgOf(n) { const b = this.$refs.grid && this.$refs.grid.querySelector('[data-n=&quot;' + n + '&quot;]'); return b ? b.innerHTML : '' },
    show(el) {
      const g = el.dataset.g, k = el.dataset.k;
      return (this.group === 'All' || g === this.group) && (! this.q || k.indexOf(this.q.trim().toLowerCase()) !== -1);
    },
    count() { return this.$refs.grid ? [...this.$refs.grid.children].filter(el => this.show(el)).length : 0 },
  }"
>
  <div class="pa-ip-top">
    <div class="pa-ip-preview" aria-hidden="true">
      <span class="pa-ip-disc"><span class="pa-ip-glyph" :style="{ background: grad() }" x-html="svgOf(icon)"></span></span>
      <span class="pa-ip-plabel" x-text="label || fallback || 'Preview'"></span>
    </div>

    <div class="pa-ip-colours">
      <div class="pa-ip-h">Background colour</div>
      <div class="pa-ip-swatches" role="radiogroup" aria-label="Background colour">
        @foreach ($tones as $key => $t)
          <button type="button" role="radio" class="pa-ip-sw" style="background:{{ $t['grad'] }}" title="{{ $t['label'] }}" aria-label="{{ $t['label'] }}"
            :aria-checked="(! isHex(color) && tone === @js($key)) ? 'true' : 'false'"
            :class="{ 'is-on': ! isHex(color) && tone === @js($key) }"
            @if ($disabled) disabled @endif
            x-on:click="tone = @js($key); color = null"></button>
        @endforeach
      </div>
      <label class="pa-ip-custom">
        <input type="color" :value="isHex(color) ? color : '#2563EB'" x-on:input="color = $event.target.value.toUpperCase()" @if ($disabled) disabled @endif />
        <span x-text="isHex(color) ? 'Custom colour ' + color : 'Or choose your own colour'"></span>
        <button type="button" class="pa-ip-clear" x-show="isHex(color)" x-on:click.prevent="color = null">Use a preset</button>
      </label>
    </div>
  </div>

  <div class="pa-ip-bar">
    <input type="search" class="pa-ip-search" placeholder="Search icons, e.g. dentist, lab, pharmacy" x-model.debounce.150ms="q" aria-label="Search icons" />
    <div class="pa-ip-groups">
      @foreach (array_merge(['All'], $groups) as $g)
        <button type="button" :class="{ 'is-on': group === @js($g) }" x-on:click="group = @js($g)">{{ $g }}</button>
      @endforeach
    </div>
  </div>

  <div class="pa-ip-grid" x-ref="grid" role="listbox" aria-label="Icons">
    @foreach ($icons as $i)
      <button type="button" role="option" class="pa-ip-icon" data-n="{{ $i['name'] }}" data-g="{{ $i['group'] }}"
        data-k="{{ strtolower($i['label'].' '.$i['keywords'].' '.str_replace('-', ' ', substr($i['name'], 3))) }}"
        title="{{ $i['label'] }}" aria-label="{{ $i['label'] }}"
        x-show="show($el)" :aria-selected="icon === @js($i['name']) ? 'true' : 'false'" :class="{ 'is-on': icon === @js($i['name']) }"
        @if ($disabled) disabled @endif
        x-on:click="icon = @js($i['name'])">{!! $i['svg'] !!}</button>
    @endforeach
  </div>
  <p class="pa-ip-empty" x-show="count() === 0" x-cloak>No icons match “<span x-text="q"></span>”.</p>
</div>
