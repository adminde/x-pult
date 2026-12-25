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
				:aria-label="timing ? t('pult', 'Back 5 bars') : t('pult', 'Back 10 seconds')"
				@click="skip(-1)">
				<template #icon>
					<SkipIcon :amount="timing ? SKIP_BARS : SKIP_SECONDS" />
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
				:aria-label="timing ? t('pult', 'Forward 5 bars') : t('pult', 'Forward 10 seconds')"
				@click="skip(1)">
				<template #icon>
					<SkipIcon :amount="timing ? SKIP_BARS : SKIP_SECONDS" forward />
				</template>
			</NcButton>
		</div>
		<div class="audio-controls__timeline">
			<div class="audio-controls__slider" :class="{ 'audio-controls__slider--bars': timing }">
				<template v-for="(mark, index) in marks" :key="index">
					<!-- The start of the recording needs no tick. -->
					<span v-if="mark.start > 0"
						class="audio-controls__tick"
						data-testid="tick"
						:style="{ '--pult-at': mark.at }" />
					<span class="audio-controls__mark"
						:class="{ 'audio-controls__mark--current': mark === currentMark }"
						:style="{ '--pult-at': mark.at, '--pult-room': mark.room }">
						<button type="button"
							class="audio-controls__name"
							data-testid="mark"
							:title="mark.title"
							:aria-current="mark === currentMark ? 'true' : undefined"
							@click="goTo(mark.start); $event.currentTarget.blur()">
							{{ mark.title }}
						</button>
					</span>
				</template>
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
					@input="goTo(Number($event.target.value))"
					@change="$event.target.blur()">
			</div>
			<div class="audio-controls__place" :class="{ 'audio-controls__place--bars': timing }">
				<span class="audio-controls__time" data-testid="time">{{ clock(position) }} / {{ clock(duration) }}</span>
				<!-- One field shows the bar and takes the bar to go to, so that nothing moves when it
					is tapped. It empties then, with the bar being played as its placeholder. Leaving
					it jumps, because the number keyboard of a phone has no Enter. -->
				<label v-if="timing" class="audio-controls__bar">
					<span aria-hidden="true">{{ t('pult', 'Bar:') }}</span>
					<input type="text"
						inputmode="numeric"
						autocomplete="off"
						class="audio-controls__number"
						:style="{ '--pult-digits': digits }"
						:value="typed ?? barNumber"
						:placeholder="barNumber"
						:aria-label="t('pult', 'Go to bar')"
						:title="t('pult', 'Go to bar')"
						@focus="typed = ''"
						@input="typed = $event.target.value"
						@keydown.enter="$event.target.blur()"
						@keydown.esc.stop="typed = null; $event.target.blur()"
						@blur="goToTyped">
					<span aria-hidden="true" data-testid="last-bar">/{{ lastNumber }}</span>
				</label>
			</div>
		</div>
	</div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import SkipIcon from './SkipIcon.vue'
import { indexAt } from '../timing.js'

const props = defineProps({
	// The audio element the controls play; null until it is mounted.
	audio: { type: Object, default: null },
	// The bars and rehearsal marks of the recording; null if it has none.
	timing: { type: Object, default: null },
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

function goTo(seconds) {
	// The end is unknown until the browser has loaded the length of the recording.
	if (!Number.isFinite(seconds)) {
		return
	}
	const end = Number.isFinite(props.audio.duration) ? props.audio.duration : Infinity
	props.audio.currentTime = Math.min(end, Math.max(0, seconds))
	position.value = props.audio.currentTime
}

// How far the buttons beside play jump back or forward, to repeat a passage or skip a rest:
// in bars where the recording has them, else in seconds.
const SKIP_BARS = 5
const SKIP_SECONDS = 10

function skip(direction) {
	const now = props.audio.currentTime
	if (props.timing === null) {
		goTo(now + direction * SKIP_SECONDS)
		return
	}
	const { bars } = props.timing
	const target = indexAt(bars, now) + direction * SKIP_BARS
	// Before the first bar lies the count-in, behind the last one the end of the recording.
	goTo(target < 0 ? 0 : bars[target]?.start ?? props.audio.duration)
}

const barNumber = computed(() => props.timing?.bars[indexAt(props.timing.bars, position.value)]?.number ?? '–')
// The highest number and not the one of the last bar, because a score may start its numbers again.
const lastNumber = computed(() => (props.timing?.bars ?? []).map(({ number }) => number)
	.reduce((highest, number) => (parseInt(number) > (parseInt(highest) || 0) ? number : highest), '–'))
// The longest number sets the width of the field, so that it keeps its size while playing.
const digits = computed(() => Math.max(2, ...(props.timing?.bars ?? []).map(({ number }) => number.length)))

// What is typed into the field of the bar, null while it shows the bar being played.
const typed = ref(null)

function goToTyped() {
	const number = typed.value?.trim()
	typed.value = null
	// Nothing typed, or the whole window has lost the focus, as when a phone is locked: that
	// is not the wish to jump.
	if (!number || !document.hasFocus()) {
		return
	}
	// A score may give several bars the same number, when its numbering starts again. The
	// nearest one lies in the passage being practised.
	const distance = ({ start }) => Math.abs(start - props.audio.currentTime)
	const found = (props.timing?.bars ?? [])
		.filter((bar) => bar.number === number)
		.sort((one, other) => distance(one) - distance(other))
	if (found.length > 0) {
		goTo(found[0].start)
	}
}

// The rehearsal marks with their place on the timeline and the room up to the next one, as
// shares of its length.
const marks = computed(() => {
	const all = duration.value > 0 && Number.isFinite(duration.value) ? props.timing?.marks ?? [] : []
	return all.map((mark, index) => {
		const at = Math.min(1, mark.start / duration.value)
		return { ...mark, at, room: Math.min(1, (all[index + 1]?.start ?? duration.value) / duration.value) - at }
	})
})
const currentMark = computed(() => marks.value[indexAt(marks.value, position.value)])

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

/* Where the player is narrow the buttons join track and speed in the first line, and the
   timeline takes the second line on its own: the wrapper gives way, so that its two parts
   are laid out by the bar of the player. */
@container player (max-width: 800px) {
	.audio-controls {
		display: contents;
	}

	.audio-controls__buttons {
		gap: 4px;
	}

	.audio-controls__timeline {
		grid-column: 1 / -1;
		grid-row: 2;
		margin-inline-start: 0;
	}
}

/* The narrowest phones need every pixel for the speed at the side. */
@container player (max-width: 340px) {
	.audio-controls__buttons {
		gap: 0;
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

/* The marks lie on the timeline, so that their places follow its length by themselves. */
.audio-controls__slider {
	position: relative;
	display: flex;
	flex: 1 1 auto;
	min-width: 0;
	container: slider / inline-size;
}

/* The names take a line above the track. It stays without names, too, because the time beside
   it stands on the same line. */
.audio-controls__slider--bars {
	align-items: flex-end;
	height: 40px;
}

.audio-controls__slider--bars .audio-controls__position {
	min-height: 0;
	height: 28px;
}

/* The middle of the thumb, which is 28px wide, stays half its width away from both ends. */
.audio-controls__tick,
.audio-controls__mark {
	position: absolute;
	inset-inline-start: calc(14px + (100% - 28px) * var(--pult-at));
}

.audio-controls__tick {
	top: 19px;
	width: 2px;
	height: 14px;
	margin-inline-start: -1px;
	border-radius: 1px;
	background: var(--color-text-maxcontrast);
	/* Clicks and drags belong to the timeline below. */
	pointer-events: none;
}

.audio-controls__mark {
	z-index: 1;
	top: 0;
	width: calc((100% - 28px) * var(--pult-room) - 6px);
	height: 16px;
	container: mark / inline-size;
}

/* A bar number of three digits needs this much; with less room the name is left out. */
@container mark (max-width: 20px) {
	.audio-controls__name {
		display: none;
	}
}

.audio-controls .audio-controls__name {
	overflow: hidden;
	max-width: 100%;
	min-height: 0;
	/* Taller than its line, up into the edge of the bar, so that a finger hits it. */
	height: 24px;
	margin: -8px 0 0;
	padding: 8px 0 0;
	border: none;
	border-radius: 0;
	background: none;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	font-weight: normal;
	line-height: 16px;
	text-overflow: ellipsis;
	white-space: nowrap;
	vertical-align: top;
	cursor: pointer;
}

.audio-controls .audio-controls__name:hover,
.audio-controls .audio-controls__mark--current .audio-controls__name {
	color: var(--color-main-text);
}

.audio-controls .audio-controls__mark--current .audio-controls__name {
	font-weight: 600;
}

/* On a short timeline, as on a phone, the names have no room side by side: the current one
   takes the whole line. */
@container slider (max-width: 300px) {
	.audio-controls__mark {
		display: none;
	}

	.audio-controls__mark--current {
		display: block;
		inset-inline-start: 0;
		width: 100%;
	}
}

.audio-controls__place {
	flex: none;
}

/* The time stands small above the bar, level with the names of the marks, and the bar level
   with the track, so that the timeline keeps the most room. */
.audio-controls__place--bars {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	height: 40px;
}

.audio-controls__place--bars .audio-controls__time {
	font-size: 12px;
	line-height: 12px;
}

.audio-controls__bar {
	display: flex;
	/* As high as the range input beside it, and a pixel higher up, because digits stand below
	   the middle of their line: so the digits are level with the track. */
	height: 28px;
	margin-top: -1px;
	align-items: center;
	gap: 2px;
	color: var(--color-text-maxcontrast);
	font-variant-numeric: tabular-nums;
}

/* A number to read that is also a field: the dashed line shows that it can be changed, the
   frame appears on hover and focus without changing the size. */
.audio-controls .audio-controls__number {
	/* The digits, the padding and the frame. */
	width: calc(var(--pult-digits) * 1ch + 12px);
	min-height: 0;
	/* The core gives every field the height of a button, with a more specific rule. */
	height: 24px !important;
	margin: 0;
	/* The padding below puts the larger digits on the same line as the text around them. */
	padding: 0 4px 1px;
	border: 2px solid transparent;
	border-radius: var(--border-radius-element, 8px);
	/* The dashed line, drawn as a picture because a text decoration does not reach the text
	   of a field in every browser. */
	background: repeating-linear-gradient(to right,
		var(--color-text-maxcontrast) 0 3px, transparent 3px 6px) center bottom / calc(var(--pult-digits) * 1ch) 1px no-repeat;
	box-shadow: none;
	color: var(--color-main-text);
	/* Safari on the iPhone zooms the page into a field with smaller letters. */
	font-size: 16px;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
	text-align: end;
	cursor: pointer;
}

.audio-controls .audio-controls__number:hover {
	border-color: var(--color-border-maxcontrast);
}

.audio-controls .audio-controls__number:focus {
	border-color: var(--color-primary-element);
	outline: none;
	background: none;
	cursor: text;
}

.audio-controls .audio-controls__number::placeholder {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	opacity: 1;
}

.audio-controls__time {
	color: var(--color-text-maxcontrast);
	font-variant-numeric: tabular-nums;
}
</style>
