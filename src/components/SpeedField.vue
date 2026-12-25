<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="speed-field" :class="{ 'speed-field--tempo': inBeats }">
		<PlaySpeed :size="20" />
		<div v-if="inBeats" class="speed-field__tempo">
			<button v-if="speed !== 1"
				type="button"
				class="speed-field__percent"
				data-testid="percent"
				:title="t('pult', 'Back to the tempo of the score')"
				@click="speed = 1">
				{{ percent(speed) }}
			</button>
			<label class="speed-field__beats">
				<NumberField :value="beats"
					:digits="3"
					:label="t('pult', 'Set the beats per minute')"
					inputmode="decimal"
					@submit="setBeats" />
				<span class="speed-field__unit" aria-hidden="true">{{ t('pult', 'BPM') }}</span>
			</label>
		</div>
		<label v-else>
			<span class="hidden-visually">{{ t('pult', 'Speed') }}</span>
			<select data-testid="speed" @change="speed = rates[$event.target.selectedIndex]; $event.target.blur()">
				<option v-for="rate in rates" :key="rate" :value="rate" :selected="rate === speed">
					{{ percent(rate) }}
				</option>
			</select>
		</label>
	</div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import PlaySpeed from 'vue-material-design-icons/PlaySpeed.vue'
import NumberField from './NumberField.vue'
import { indexAt } from '../timing.js'

const props = defineProps({
	// The audio element whose place in the piece decides which tempo mark counts; null until it
	// is mounted.
	audio: { type: Object, default: null },
	// The tempo marks of the recording, empty for one without them.
	tempi: { type: Array, required: true },
})

// The share of the tempo of the recording. It is what a member sets, also by the beats per
// minute: a piece practised at 90 % stays at 90 % when the next song has another tempo.
const speed = defineModel({ type: Number, required: true })

const SPEEDS = [0.5, 0.75, 0.9, 1, 1.1, 1.25]
// Slower or faster than this, browsers no longer play a recording that is of use.
const SLOWEST = 0.5
const FASTEST = 1.5

// A speed set by the beats per minute stays when the next track has no tempo marks.
const rates = computed(() => [...SPEEDS.filter((rate) => percent(rate) !== percent(speed.value)), speed.value]
	.sort((one, other) => one - other))

// Before a first mark that comes later nobody knows the tempo, but the speed has to be set
// there as well, so such a recording keeps the percentages.
const inBeats = computed(() => props.tempi[0]?.start === 0)

// The tempo of the score at the place being played.
const tempo = ref(0)
const beats = computed(() => String(Math.round(tempo.value * speed.value)))

function follow() {
	tempo.value = props.tempi[indexAt(props.tempi, props.audio?.currentTime ?? 0)]?.perMinute ?? 0
}

watch(() => props.tempi, follow, { immediate: true })
watch(() => props.audio, (element, previous) => {
	previous?.removeEventListener('timeupdate', follow)
	element?.addEventListener('timeupdate', follow)
	follow()
}, { immediate: true })
onBeforeUnmount(() => props.audio?.removeEventListener('timeupdate', follow))

function setBeats(text) {
	// Right after a jump the browser has not yet reported the new place.
	follow()
	const wanted = Number(text.replace(',', '.'))
	if (!(wanted > 0)) {
		return
	}
	const rate = Math.min(FASTEST, Math.max(SLOWEST, wanted / tempo.value))
	// The field shows whole numbers, so the number of a mark such as 72.5 means that mark, and
	// so does whatever differs from it by less than the percentage shows.
	speed.value = wanted === Math.round(tempo.value) || percent(rate) === percent(1) ? 1 : rate
}

function percent(rate) {
	return `${Math.round(rate * 100)} %`
}
</script>

<style scoped>
.speed-field,
.speed-field__beats {
	display: flex;
	align-items: center;
	gap: 4px;
	min-width: 0;
}

/* With room for all in one line the tempo stands level with the bar and the timeline beside
   it, which lie below the middle of the player under the names of the marks. Else it shares
   its line with the buttons and stands level with them. */
@container player (min-width: 800.02px) {
	.speed-field--tempo {
		position: relative;
		top: 5px;
	}
}

.speed-field__tempo {
	position: relative;
}

.speed-field__beats {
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

/* On the narrowest phones the unit gives its room to the buttons. */
@container player (max-width: 340px) {
	.speed-field__unit {
		display: none;
	}
}
</style>
