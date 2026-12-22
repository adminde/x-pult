<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="media-player" data-testid="player" :aria-label="t('pult', 'Recordings')">
		<p v-if="tracks.length === 0" class="media-player__empty">
			{{ t('pult', 'No recordings for this piece.') }}
		</p>
		<template v-else>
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
				@loadedmetadata="resume" />
			<AudioControls class="media-player__controls" :audio="audio" />
			<label class="media-player__field">
				<PlaySpeed :size="20" />
				<span class="hidden-visually">{{ t('pult', 'Speed') }}</span>
				<select data-testid="speed"
					class="media-player__speed"
					@change="speed = SPEEDS[$event.target.selectedIndex]; $event.target.blur()">
					<option v-for="rate in SPEEDS" :key="rate" :value="rate" :selected="rate === speed">
						{{ Math.round(rate * 100) }} %
					</option>
				</select>
			</label>
		</template>
	</section>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import PlaySpeed from 'vue-material-design-icons/PlaySpeed.vue'
import { davUrl, labelOf } from '../files.js'
import AudioControls from './AudioControls.vue'

const props = defineProps({
	tracks: { type: Array, required: true },
	// The label of the part on the music stand; the track that brings it out plays first.
	part: { type: String, default: '' },
})

const SPEEDS = [0.5, 0.75, 0.9, 1, 1.1, 1.25]

const audio = ref(null)
const speed = ref(1)
const selectedId = ref(preferredTrack()?.fileId ?? null)
const selected = computed(() => props.tracks.find((file) => file.fileId === selectedId.value) ?? props.tracks[0])

// Where to go on when the next track has loaded: switching from the band to the own part
// keeps the place in the piece and keeps playing.
let pending = null

/**
 * The practice track of the part: the one named like the part, else the one named like the
 * part without a variant in brackets, so "Trumpet 1 (Bb)" plays "Trumpet 1"; else the first.
 */
function preferredTrack() {
	const part = props.part
	const plain = part.replace(/\s*\([^)]*\)$/, '')
	return props.tracks.find((file) => labelOf(file) === part)
		?? props.tracks.find((file) => labelOf(file) === plain)
		?? props.tracks[0]
}

watch(selectedId, () => {
	const element = audio.value
	if (element !== null) {
		pending = { time: element.currentTime, playing: !element.paused }
	}
})

function resume() {
	const element = audio.value
	// A new source resets the rate to the default rate, so both are set.
	element.defaultPlaybackRate = speed.value
	element.playbackRate = speed.value
	if (pending === null) {
		return
	}
	const { time, playing } = pending
	pending = null
	element.currentTime = Math.min(time, element.duration || time)
	if (playing) {
		element.play().catch(() => {})
	}
}

watch(speed, (rate) => {
	if (audio.value !== null) {
		// Browsers keep the pitch when the rate changes, so a slower piece stays in tune.
		audio.value.defaultPlaybackRate = rate
		audio.value.playbackRate = rate
	}
})
</script>

<style scoped>
.media-player {
	display: flex;
	flex-wrap: wrap;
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
.media-player__field select {
	min-height: var(--default-clickable-area, 44px);
	margin: 0;
	border: none;
	border-radius: calc(var(--default-clickable-area, 44px) / 2);
	background-color: transparent;
	color: var(--color-main-text);
	cursor: pointer;
}

.media-player__field select:hover {
	background-color: var(--color-background-hover);
}

.media-player__field select:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.media-player__track {
	max-width: 40vw;
}


/* On a phone track, the buttons of the player and speed share the first line and the
   timeline takes the second (see AudioControls), so the bar covers as little of the sheets
   as it can. The track is as wide as its name allows and gives way first on the narrowest
   phones; the buttons stand in the middle of the room between track and speed. */
@media (max-width: 600px) {
	.media-player {
		display: grid;
		grid-template-columns: minmax(0, max-content) 1fr auto;
		gap: 8px 4px;
	}

	.media-player__field > .material-design-icon {
		display: none;
	}

	.media-player__field--track {
		min-width: 0;
	}

	.media-player__field--track select {
		min-width: 0;
		max-width: 100%;
		text-overflow: ellipsis;
	}
}

.media-player__empty {
	color: var(--color-text-maxcontrast);
}
</style>
