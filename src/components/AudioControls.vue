<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- The controls of the audio element, drawn by the app so they look the same in every
		browser. They are a component of their own because the time changes several times a
		second: only they draw again then, not the selects of the player, which would put an
		open select back to its old choice. -->
	<div class="audio-controls">
		<div class="audio-controls__buttons">
			<NcButton class="audio-controls__skip"
				variant="tertiary"
				:aria-label="t('pult', 'Back 10 seconds')"
				@click="skip(-SKIP)">
				<template #icon>
					<SkipIcon :seconds="SKIP" />
				</template>
			</NcButton>
			<NcButton class="audio-controls__play"
				variant="primary"
				:aria-label="playing ? t('pult', 'Pause') : t('pult', 'Play')"
				@click="toggle">
				<!-- Drawn here instead of taken from the icon set: its play triangle has sharp
					corners and is small within its box, the button wants a larger, rounded one. -->
				<template #icon>
					<svg class="audio-controls__glyph"
						viewBox="0 0 24 24"
						aria-hidden="true">
						<g v-if="playing">
							<rect x="6" y="5" width="4" height="14" rx="1.5" />
							<rect x="14" y="5" width="4" height="14" rx="1.5" />
						</g>
						<path v-else
							d="M8.5 5.5v13l10-6.5z"
							stroke="currentColor"
							stroke-width="3"
							stroke-linejoin="round" />
					</svg>
				</template>
			</NcButton>
			<NcButton class="audio-controls__skip"
				variant="tertiary"
				:aria-label="t('pult', 'Forward 10 seconds')"
				@click="skip(SKIP)">
				<template #icon>
					<SkipIcon :seconds="SKIP" forward />
				</template>
			</NcButton>
		</div>
		<div class="audio-controls__timeline">
			<!-- After a move the timeline gives up the focus, so that the keys of a page turner
				turn the pages instead of moving through the recording. -->
			<input type="range"
				class="audio-controls__position"
				min="0"
				:max="duration || 0"
				step="0.1"
				:value="position"
				:style="{ '--pult-progress': `${progress}%` }"
				:aria-label="t('pult', 'Position')"
				:aria-valuetext="clock(position)"
				@input="seek"
				@change="$event.target.blur()">
			<span class="audio-controls__time" data-testid="time">{{ clock(position) }} / {{ clock(duration) }}</span>
		</div>
	</div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import SkipIcon from './SkipIcon.vue'

const props = defineProps({
	// The audio element the controls play; null until it is mounted.
	audio: { type: Object, default: null },
})

const playing = ref(false)
const position = ref(0)
const duration = ref(0)
const progress = computed(() => duration.value > 0 ? Math.min(100, position.value / duration.value * 100) : 0)

const listeners = {
	timeupdate: (event) => { position.value = event.target.currentTime },
	durationchange: (event) => { duration.value = event.target.duration || 0 },
	play: () => { playing.value = true },
	pause: () => { playing.value = false },
}

function listen(element, on) {
	for (const [name, listener] of Object.entries(listeners)) {
		if (on) {
			element.addEventListener(name, listener)
		} else {
			element.removeEventListener(name, listener)
		}
	}
}

watch(() => props.audio, (element, previous) => {
	if (previous) {
		listen(previous, false)
	}
	if (element) {
		listen(element, true)
		playing.value = !element.paused
		position.value = element.currentTime
		duration.value = element.duration || 0
	}
}, { immediate: true })

onBeforeUnmount(() => {
	if (props.audio) {
		listen(props.audio, false)
	}
})

function toggle() {
	if (props.audio.paused) {
		props.audio.play().catch(() => {})
	} else {
		props.audio.pause()
	}
}

// Seconds the buttons beside play jump back or forward, to repeat a passage or skip a rest.
const SKIP = 10

function skip(seconds) {
	const end = Number.isFinite(props.audio.duration) ? props.audio.duration : Infinity
	props.audio.currentTime = Math.min(end, Math.max(0, props.audio.currentTime + seconds))
	position.value = props.audio.currentTime
}

function seek(event) {
	props.audio.currentTime = Number(event.target.value)
	position.value = props.audio.currentTime
}

/**
 * A time as the player shows it, such as 3:07 or 1:02:05.
 *
 * @param {number} seconds the time in seconds
 * @return {string}
 */
function clock(seconds) {
	const whole = Math.floor(Number.isFinite(seconds) ? seconds : 0)
	const hours = Math.floor(whole / 3600)
	const minutes = Math.floor(whole / 60) % 60
	const rest = String(whole % 60).padStart(2, '0')
	return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}` : `${minutes}:${rest}`
}
</script>

<style scoped>
.audio-controls {
	display: flex;
	flex: 1 1 240px;
	align-items: center;
	gap: 8px;
	min-width: 0;
}

.audio-controls__buttons {
	display: flex;
	flex: none;
	align-items: center;
	gap: 12px;
}

/* Quieter than play, in the grey of the time. */
.audio-controls .audio-controls__skip {
	color: var(--color-text-maxcontrast);
}

.audio-controls__timeline {
	display: flex;
	flex: 1 1 auto;
	align-items: center;
	gap: 8px;
	min-width: 0;
	margin-inline-start: 8px;
}

/* Where the bar is narrow the buttons join track and speed in the first line, and the
   timeline takes the second line on its own: the wrapper gives way, so that its two parts
   are laid out by the bar of the player. */
@media (max-width: 600px) {
	.audio-controls {
		display: contents;
	}

	.audio-controls__buttons {
		justify-self: center;
	}

	.audio-controls__timeline {
		grid-column: 1 / -1;
		grid-row: 2;
		margin-inline-start: 0;
	}
}

/* Larger than the other buttons of the player, since it is the one reached for most, with
   room above and below it in the bar. Its fill is the primary colour toned down, so that it
   does not outshine the sheets; the full colour shows on hover. */
.audio-controls .audio-controls__play {
	--button-size: 48px;
	flex: none;
	margin-block: 6px;
	border-color: transparent;
	border-radius: 50%;
	background-color: color-mix(in srgb, var(--color-primary-element) 80%, var(--color-main-background));
}

.audio-controls .audio-controls__play:hover:not(:disabled) {
	background-color: var(--color-primary-element);
}

.audio-controls__glyph {
	width: 28px;
	height: 28px;
	fill: currentColor;
}

/* Every browser draws a range input in a look of its own, so track and thumb are drawn here.
   The played part is a gradient up to the position, which works in every browser. The
   rules for the two engines stay apart, since a selector one of them does not know drops
   the whole rule. */
.audio-controls__position {
	flex: 1 1 auto;
	min-width: 0;
	height: var(--default-clickable-area, 44px);
	margin: 0;
	padding: 0;
	border: none;
	background: transparent;
	cursor: pointer;
	appearance: none;
	-webkit-appearance: none;
}

.audio-controls__position::-webkit-slider-runnable-track {
	height: 6px;
	border-radius: 3px;
	background: linear-gradient(to right,
		var(--color-primary-element) var(--pult-progress, 0%),
		var(--color-background-darker) var(--pult-progress, 0%));
}

.audio-controls__position::-moz-range-track {
	height: 6px;
	border-radius: 3px;
	background: linear-gradient(to right,
		var(--color-primary-element) var(--pult-progress, 0%),
		var(--color-background-darker) var(--pult-progress, 0%));
}

.audio-controls__position::-webkit-slider-thumb {
	width: 28px;
	height: 18px;
	/* Centres the thumb on the track, which is 6px high. */
	margin-top: -6px;
	border: none;
	border-radius: 9px;
	background: var(--color-main-background);
	box-shadow: 0 0 0 1px var(--color-border-dark), 0 1px 4px var(--color-box-shadow);
	appearance: none;
	-webkit-appearance: none;
}

.audio-controls__position::-moz-range-thumb {
	width: 28px;
	height: 18px;
	border: none;
	border-radius: 9px;
	background: var(--color-main-background);
	box-shadow: 0 0 0 1px var(--color-border-dark), 0 1px 4px var(--color-box-shadow);
}

.audio-controls__position:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
	border-radius: var(--border-radius-element, 8px);
}

.audio-controls__time {
	flex: none;
	color: var(--color-text-maxcontrast);
	font-variant-numeric: tabular-nums;
}
</style>
