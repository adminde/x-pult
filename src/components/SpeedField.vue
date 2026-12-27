<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="field" class="speed-field" :class="{ 'speed-field--bars': timing }">
		<PlaySpeed :size="20" />
		<div class="speed-field__choice">
			<button v-if="inBeats && speed !== 1"
				type="button"
				class="speed-field__percent"
				data-testid="percent"
				:title="t('pult', 'Back to the tempo of the score')"
				@click="speed = 1">
				{{ percent(speed) }} %
			</button>
			<div class="speed-field__number">
				<NumberField :value="shown(speed)"
					:digits="3"
					:label="inBeats ? t('pult', 'Set the beats per minute') : t('pult', 'Set the speed in percent')"
					inputmode="decimal"
					role="combobox"
					aria-autocomplete="none"
					:aria-expanded="open ? 'true' : 'false'"
					:aria-controls="listId"
					:aria-activedescendant="open && active >= 0 ? `${listId}-${active}` : undefined"
					@focus="show"
					@blur="hide"
					@input="active = -1"
					@keydown="onKeydown"
					@submit="set" />
				<span class="speed-field__unit" aria-hidden="true">{{ unit }}</span>
				<!-- Opens the list without the field taking the focus, which on a phone would bring
					up the keyboard. With a keyboard the field itself opens it. -->
				<button type="button"
					class="button-vue speed-field__open"
					tabindex="-1"
					:aria-label="t('pult', 'Choose a speed')"
					:aria-expanded="open ? 'true' : 'false'"
					@pointerdown.prevent
					@click="toggle">
					<MenuDown :size="20" />
				</button>
			</div>
			<ul v-show="open"
				:id="listId"
				class="speed-field__list"
				role="listbox"
				:aria-label="t('pult', 'Speed')"
				@pointerdown.prevent>
				<li v-for="(rate, index) in SPEEDS"
					:id="`${listId}-${index}`"
					:key="rate"
					role="option"
					class="speed-field__option"
					:class="{ 'speed-field__option--active': index === active }"
					:aria-selected="percent(rate) === percent(speed) ? 'true' : 'false'"
					@click="choose(rate)">
					{{ shown(rate) }} {{ unit }}
				</li>
			</ul>
		</div>
	</div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import MenuDown from 'vue-material-design-icons/MenuDown.vue'
import PlaySpeed from 'vue-material-design-icons/PlaySpeed.vue'
import NumberField from './NumberField.vue'
import { indexAt } from '../timing.js'

const props = defineProps({
	// The audio element whose place in the piece decides which tempo mark counts; null until it
	// is mounted.
	audio: { type: Object, default: null },
	// The bars and tempo marks of the recording; null if it has none.
	timing: { type: Object, default: null },
})

// The share of the tempo of the recording. It is what a member sets, also by the beats per
// minute: a piece practised at 90 % stays at 90 % when the next song has another tempo.
const speed = defineModel({ type: Number, required: true })

// The shares to choose from; any other one between them can be typed. Slower or faster than the
// first and the last, browsers no longer play a recording that is of use.
const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5]

const tempi = computed(() => props.timing?.tempi ?? [])
// Before a first mark that comes later nobody knows the tempo, but the speed has to be set
// there as well, so such a recording keeps the percentages.
const inBeats = computed(() => tempi.value[0]?.start === 0)
const unit = computed(() => inBeats.value ? t('pult', 'BPM') : '%')

// The tempo of the score at the place being played.
const tempo = ref(0)

function follow() {
	tempo.value = tempi.value[indexAt(tempi.value, props.audio?.currentTime ?? 0)]?.perMinute ?? 0
}

watch(tempi, follow, { immediate: true })
watch(() => props.audio, (element, previous) => {
	previous?.removeEventListener('timeupdate', follow)
	element?.addEventListener('timeupdate', follow)
	follow()
}, { immediate: true })
onBeforeUnmount(() => props.audio?.removeEventListener('timeupdate', follow))

function percent(rate) {
	return String(Math.round(rate * 100))
}

/**
 * A speed as the field and its list show it: in beats per minute where the tempo is known.
 *
 * @param {number} rate the share of the tempo of the recording
 * @return {string}
 */
function shown(rate) {
	return inBeats.value ? String(Math.round(tempo.value * rate)) : percent(rate)
}

function set(text) {
	// Right after a jump the browser has not yet reported the new place.
	follow()
	const wanted = Number(text.replace(',', '.'))
	if (!(wanted > 0)) {
		return
	}
	const rate = Math.min(SPEEDS.at(-1), Math.max(SPEEDS[0], wanted / (inBeats.value ? tempo.value : 100)))
	// The field shows whole numbers, so the number of a mark such as 72.5 means that mark, and
	// so does whatever differs from it by less than the percentage shows.
	speed.value = shown(1) === String(wanted) || percent(rate) === percent(1) ? 1 : rate
}

const listId = useId()
const field = ref(null)
const open = ref(false)
// The entry the arrow keys have moved to, -1 for none.
const active = ref(-1)

function show() {
	follow()
	active.value = -1
	open.value = true
}

function hide() {
	open.value = false
}

function toggle() {
	if (open.value) {
		hide()
		// The field may keep the focus, where Enter must not choose from a list nobody sees.
		active.value = -1
	} else {
		show()
	}
}

function choose(rate) {
	// Without the focus the keys of a page turner turn the pages again. A number typed before
	// counts when the field loses it, so the choice has to come after that.
	if (field.value.contains(document.activeElement)) {
		document.activeElement.blur()
	}
	hide()
	active.value = -1
	speed.value = rate
}

function onKeydown(event) {
	if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
		event.preventDefault()
		if (!open.value) {
			show()
		}
		// The first press goes on from the speed that is set, which may lie between two entries.
		const from = SPEEDS[active.value] ?? speed.value
		const next = event.key === 'ArrowDown'
			? SPEEDS.findIndex((rate) => Number(percent(rate)) > Number(percent(from)))
			: SPEEDS.findLastIndex((rate) => Number(percent(rate)) < Number(percent(from)))
		active.value = next >= 0 ? next : SPEEDS.indexOf(from)
	} else if (event.key === 'Enter' && active.value >= 0) {
		choose(SPEEDS[active.value])
	}
}

function closeOutside(event) {
	if (!field.value.contains(event.target)) {
		hide()
	}
}

function closeOnEscape(event) {
	// The field gives up what is typed and the focus by itself, which closes the list as well.
	if (event.key === 'Escape' && !field.value.contains(document.activeElement)) {
		// The first press closes the list and not the full screen behind it.
		event.stopPropagation()
		hide()
	}
}

// The list may be open without the focus, so it cannot rely on losing it.
function listen(on) {
	const change = on ? 'addEventListener' : 'removeEventListener'
	document[change]('pointerdown', closeOutside, true)
	document[change]('keydown', closeOnEscape, true)
}

watch(open, listen)
onBeforeUnmount(() => listen(false))
</script>

<style scoped>
.speed-field,
.speed-field__number {
	display: flex;
	align-items: center;
	gap: 4px;
	min-width: 0;
}

/* With room for all in one line the tempo stands level with the bar and the timeline beside
   it, which lie below the middle of the player under the names of the marks. Else it shares
   its line with the buttons and stands level with them. */
@container player (min-width: 800.02px) {
	.speed-field--bars {
		position: relative;
		top: 5px;
	}
}

.speed-field__choice {
	position: relative;
}

.speed-field__number {
	height: 28px;
	gap: 2px;
	color: var(--color-text-maxcontrast);
}

/* Laid above the number, so that nothing moves when it comes and goes. */
.speed-field .speed-field__percent {
	position: absolute;
	inset-inline-start: 0;
	bottom: calc(100% - 1px);
	min-height: 0;
	/* Taller than its line, up into the edge of the bar, so that a finger hits it, and level
	   with the number below it. */
	height: 24px;
	margin: 0;
	padding: 12px 6px 0;
	border: none;
	border-radius: 0;
	background: none;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	font-weight: normal;
	font-variant-numeric: tabular-nums;
	line-height: 12px;
	white-space: nowrap;
	cursor: pointer;
}

.speed-field .speed-field__percent:hover {
	color: var(--color-main-text);
	text-decoration: underline;
}

.speed-field .speed-field__open {
	display: flex;
	align-items: center;
	justify-content: center;
	/* Narrower than its icon, which has empty room at its sides. */
	width: 16px;
	min-width: 0;
	min-height: 0;
	/* As high as the bar leaves room for, so that a finger hits it. */
	height: 44px;
	margin: 0;
	padding: 0;
	border: none;
	background: none;
	color: inherit;
	cursor: pointer;
}

.speed-field .speed-field__open:hover {
	color: var(--color-main-text);
}

.speed-field__open :deep(*) {
	cursor: inherit;
}

/* Opens upwards, because the player stands at the lower edge of the screen. */
.speed-field__list {
	position: absolute;
	inset-inline-end: 0;
	bottom: calc(100% + 6px);
	z-index: 1;
	margin: 0;
	padding: 4px;
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-main-background);
	box-shadow: 0 0 8px var(--color-box-shadow);
	list-style: none;
}

.speed-field__option {
	display: flex;
	align-items: center;
	justify-content: flex-end;
	min-height: var(--default-clickable-area, 34px);
	padding: 0 12px;
	border-radius: var(--border-radius-element, 8px);
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
	cursor: pointer;
}

.speed-field__option[aria-selected="true"] {
	font-weight: 600;
}

.speed-field__option:hover,
.speed-field__option--active {
	background-color: var(--color-background-hover);
}

/* On narrow phones the unit gives its room to the buttons. */
@container player (max-width: 350px) {
	.speed-field__unit {
		display: none;
	}
}
</style>
