<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="media-player" data-testid="player" :aria-label="t('pult', 'Recordings')">
		<p v-if="tracks.length === 0" class="media-player__empty">
			{{ t('pult', 'No recordings for this piece.') }}
		</p>
		<div v-else class="media-player__row">
			<!-- After a choice the selects give up the focus, so that the keys of a page turner
				turn the pages instead of changing the choice. -->
			<label class="media-player__field media-player__field--track">
				<span class="hidden-visually">{{ t('pult', 'Track') }}</span>
				<!-- The choice is set on the options, which Vue writes only when it changes. v-model
					and a value on the select are written on every redraw of the player and so move
					the highlight of an open select back. -->
				<select data-testid="track"
					class="media-player__track"
					@change="selectedId = tracks[$event.target.selectedIndex].fileId; $event.target.blur()">
					<option v-for="file in tracks"
						:key="file.fileId"
						:value="file.fileId"
						:selected="file.fileId === selectedId">
						{{ labelOf(file) }}
					</option>
				</select>
			</label>
			<!-- The audio element points at the WebDAV URL so the browser streams with Range
				requests; preload="metadata" fetches only the length until play is pressed. It has
				no controls of its own: every browser draws those differently. -->
			<audio ref="audio"
				:src="davUrl(selected.path)"
				:aria-label="labelOf(selected)"
				preload="metadata"
				@loadedmetadata="resume"
				@play="onPlay"
				@pause="readBar"
				@timeupdate="readBar"
				@seeking="onSeeking"
				@ended="onEnded" />
			<AudioControls class="media-player__controls"
				:audio="audio"
				:timing="timing"
				:range="range"
				:repeating="repeating"
				@repeat="toggleRepeat" />
			<SpeedField v-model="speed"
				class="media-player__field"
				:audio="audio"
				:timing="timing" />
		</div>
	</section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { davUrl, labelOf, withoutVariant } from '../files.js'
import { fetchTiming, indexAt, reached } from '../timing.js'
import AudioControls from './AudioControls.vue'
import SpeedField from './SpeedField.vue'

const props = defineProps({
	tracks: { type: Array, required: true },
	// The label of the part on the music stand; the track that brings it out plays first.
	part: { type: String, default: '' },
	// The bars that can be repeated, as the indexes of the first and the last one, or null.
	range: { type: Object, default: null },
})

// "bar" brings the index of the bar the recording is at, null before the first one, in a
// recording without bars and as long as it waits at its start. "bar-count" brings how many bars
// the recording has, "move" tells that somebody has started it or jumped in it.
const emit = defineEmits(['bar', 'bar-count', 'move'])

const audio = ref(null)
const speed = ref(1)
const selectedId = ref(preferredTrack()?.fileId ?? null)
const selected = computed(() => props.tracks.find((file) => file.fileId === selectedId.value) ?? props.tracks[0])

// The bars, tempo and rehearsal marks of the track, null for a recording without them. The times of
// the last track stay until those of the next one are read, so that the controls do not
// change back and forth between two tracks of a piece.
const timing = ref(null)

watch(() => selected.value?.path, async (path) => {
	const found = path === undefined ? null : await fetchTiming(davUrl(path))
	if (path === selected.value?.path) {
		timing.value = found
	}
}, { immediate: true })

const repeating = ref(false)
// The times between which the recording is repeated, null while it is not: those of the chosen
// bars, without any the whole recording.
const loop = computed(() => {
	if (!repeating.value) {
		return null
	}
	if (props.range === null) {
		return { start: 0, end: Infinity }
	}
	const bars = timing.value?.bars
	return bars?.[props.range.to] === undefined
		? null
		: { start: bars[props.range.from].start, end: bars[props.range.to].end }
})

// Where to go on when the next track has loaded: switching from the band to the own part
// keeps the place in the piece and keeps playing.
let pending = null
// What the player does by itself, going on with a track or back to the start of the repeated
// bars, is no jump and no start of somebody: the time it goes to, null for none, and whether it
// starts the recording.
let ownSeek = null
let ownPlay = false

/**
 * The practice track of the part: the one named like the part, else the one named like the
 * part without a variant in brackets, so "Trumpet 1 (Bb)" plays "Trumpet 1"; else the first.
 */
function preferredTrack() {
	const part = props.part
	const plain = withoutVariant(part)
	return props.tracks.find((file) => labelOf(file) === part)
		?? props.tracks.find((file) => labelOf(file) === plain)
		?? props.tracks[0]
}

watch(selectedId, () => {
	const element = audio.value
	if (element !== null) {
		pending = { time: element.currentTime, playing: !element.paused, jump: false }
	}
})

function resume() {
	const element = audio.value
	// A new source resets the rate to the default rate, so both are set.
	element.defaultPlaybackRate = speed.value
	element.playbackRate = speed.value
	// The events of the last track do not come any more.
	ownSeek = null
	ownPlay = false
	if (pending === null) {
		return
	}
	const { time, playing, jump } = pending
	pending = null
	element.currentTime = Math.min(time, element.duration || time)
	if (!jump) {
		ownSeek = element.currentTime
	}
	if (playing) {
		play(!jump)
	}
}

function play(own) {
	// One that plays already sends no event, nor does a browser that refuses to play.
	ownPlay = own && audio.value.paused
	audio.value.play().catch(() => { ownPlay = false })
}

watch(timing, (found) => {
	emit('bar-count', found?.bars.length ?? 0)
	readBar()
})

let frame = 0
let bar = null

function readBar() {
	const element = audio.value
	// A track that is still loading stands at 0 until it goes on where the last one was.
	if (element === null || pending !== null) {
		return
	}
	if (behindLoop() && !element.seeking && !element.paused) {
		repeat()
	}
	const waiting = element.paused && element.currentTime === 0
	const index = timing.value === null || waiting ? -1 : indexAt(timing.value.bars, element.currentTime)
	const found = index < 0 ? null : index
	if (found !== bar) {
		bar = found
		emit('bar', bar)
	}
}

function onPlay() {
	follow()
	if (!ownPlay) {
		emit('move')
	}
	ownPlay = false
}

// Whether the recording has left what is repeated at its end, which is that of the recording
// where it is cut short. It is judged as the bars are, or the sheets would already turn to the
// next one.
function behindLoop() {
	return loop.value !== null && reached(Math.min(loop.value.end, audio.value.duration), audio.value.currentTime)
}

function onSeeking() {
	readBar()
	const own = ownSeek !== null && Math.abs(audio.value.currentTime - ownSeek) < 0.02
	ownSeek = null
	if (own) {
		return
	}
	// Who jumps behind the repeated bars wants to go on from there. Before them it is the
	// lead-in. Nothing lies behind the whole recording.
	if (props.range !== null && behindLoop()) {
		repeating.value = false
	}
	emit('move')
}

// The repeated bars may end with the recording, which may stop before it can go back.
function onEnded() {
	if (loop.value !== null && audio.value.paused) {
		repeat()
		play(true)
	}
}

// The element reports its time only about four times a second, which is late for a fast bar,
// so while it plays the bar is read before every picture the browser draws.
function follow() {
	window.cancelAnimationFrame(frame)
	readBar()
	if (audio.value !== null && !audio.value.paused) {
		frame = window.requestAnimationFrame(follow)
	}
}

onBeforeUnmount(() => window.cancelAnimationFrame(frame))

/**
 * Play the recording from the start of a bar.
 *
 * @param {number} index the index of the bar
 */
function playBar(index) {
	const { start } = timing.value.bars[index]
	if (pending !== null) {
		// The track is still loading and starts there once it can.
		pending = { time: start, playing: true, jump: true }
		return
	}
	audio.value.currentTime = start
	play(false)
}

function repeat() {
	audio.value.currentTime = loop.value.start
	ownSeek = audio.value.currentTime
}

function toggleRepeat() {
	repeating.value = !repeating.value
	// Chosen bars play at once. The whole recording just goes on, to begin again after its end.
	if (repeating.value && props.range !== null) {
		playBar(props.range.from)
	}
}

watch(() => props.range, (range) => {
	if (range === null) {
		repeating.value = false
	} else if (loop.value !== null) {
		// Other bars chosen while some are repeated take their place at once.
		if (pending !== null) {
			pending = { ...pending, time: loop.value.start, jump: true }
		} else {
			audio.value.currentTime = loop.value.start
		}
	}
})

defineExpose({ playBar })

watch(speed, (rate) => {
	if (audio.value !== null) {
		// Browsers keep the pitch when the rate changes, so a slower piece stays in tune.
		audio.value.defaultPlaybackRate = rate
		audio.value.playbackRate = rate
	}
})
</script>

<style scoped>
/* The layout follows the room of the player and not the window, because the navigation beside
   it opens and closes. */
.media-player {
	container: player / inline-size;
}

.media-player__row {
	display: flex;
	align-items: center;
	gap: 8px 12px;
}

.media-player__field {
	display: flex;
	align-items: center;
	gap: 4px;
}

/* The selects look like the tertiary buttons of the bar: no fill and no border of their
   own, only the hover background of a button, so the bar does not draw the eye from the
   sheets. */
.media-player__field :deep(select) {
	min-height: var(--default-clickable-area, 44px);
	margin: 0;
	border: none;
	/* The room on the right holds the arrow. Nextcloud reserves more for it with a rule that
	   only another important one overrides. */
	padding-inline: 8px 22px !important;
	border-radius: calc(var(--default-clickable-area, 44px) / 2);
	background-color: transparent;
	background-position: right 4px center;
	color: var(--color-main-text);
	cursor: pointer;
}

[dir="rtl"] .media-player__field :deep(select) {
	background-position: left 4px center;
}

.media-player__field :deep(select):hover {
	background-color: var(--color-background-hover);
}

.media-player__field :deep(select):focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

/* As wide as its longest option, which the browser sees to by itself, so that nothing moves
   when another track is chosen. A very long name is cut off before it takes the room of the
   timeline. */
.media-player__track {
	max-width: 25cqi;
	text-overflow: ellipsis;
}

/* With little room, as on a phone, track, the buttons of the player and speed share the first
   line and the timeline takes the second (see AudioControls), so the bar covers as little of
   the sheets as it can. Track and speed get the same room, so that play stands in the middle
   whatever the track is called; a long name is cut off. */
@container player (max-width: 800px) {
	.media-player__row {
		display: grid;
		grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
		gap: 8px 4px;
	}

	.media-player__field {
		gap: 2px;
		justify-self: end;
		min-width: 0;
	}

	.media-player__field--track {
		justify-self: start;
		max-width: 100%;
	}

	/* Name and arrow line up with the ends of the timeline below, which leaves the most room
	   for the name. */
	.media-player__field :deep(select) {
		max-width: 100%;
		padding-inline: 0 16px !important;
		border-radius: 0;
		background-position: right -2px center;
	}

	[dir="rtl"] .media-player__field :deep(select) {
		background-position: left -2px center;
	}
}

.media-player__empty {
	color: var(--color-text-maxcontrast);
}
</style>
