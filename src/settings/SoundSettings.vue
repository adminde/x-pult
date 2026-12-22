<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="sound-settings">
		<div class="sound-settings__fields">
			<label>
				{{ t('pult', 'Softer (dB)') }}
				<input v-model.number="sound.softer" type="number" step="1" :placeholder="t('pult', '15, the default')">
			</label>
			<label>
				{{ t('pult', 'Reverb') }}
				<input v-model.number="sound.reverb"
					:placeholder="t('pult', '0.3, the default of MuseScore')"
					type="number"
					step="0.05"
					min="0"
					max="1">
			</label>
			<label>
				{{ t('pult', 'Count-in key') }}
				<input v-model.number="countIn.key"
					type="number"
					min="0"
					max="127"
					:placeholder="t('pult', '31, sticks')">
			</label>
			<label>
				{{ t('pult', 'Count-in dynamic') }}
				<select v-model="countIn.dynamic">
					<option value="">{{ t('pult', 'f, the default') }}</option>
					<option v-for="dynamic in DYNAMICS" :key="dynamic" :value="dynamic">{{ dynamic }}</option>
				</select>
			</label>
		</div>
		<p class="sound-settings__hint">
			{{ t('pult', 'Softer: how many decibels the other parts play softer in a practice file. Reverb: the share of every part sent to the reverb of MuseScore, 0 to 1. The count-in plays 1 – 2 – 1 2 3 4 before the first bar with this General MIDI drum key. Empty fields keep the defaults.') }}
		</p>

		<h4>{{ t('pult', 'Transpositions') }}</h4>
		<p class="sound-settings__hint">
			{{ t('pult', 'Semitones added to the sounding pitch, by instrument sound of the MusicXML, such as brass.trumpet.') }}
		</p>
		<RowTable :rows="sound.transpose"
			:columns="transposeColumns"
			:name="t('pult', 'Transpositions')"
			:add-label="t('pult', 'Add transposition')" />

		<h4>{{ t('pult', 'Sounds') }}</h4>
		<p class="sound-settings__hint">
			{{ t('pult', 'The SoundFont, bank and program each instrument sound plays with. Swell: samples start at this share of their level. Fade-in: the longest fade-in in seconds.') }}
		</p>
		<RowTable :rows="sound.sounds"
			:columns="[{ key: 'sound', label: t('pult', 'Instrument sound'), placeholder: 'brass.trumpet' }, ...soundColumns]"
			:name="t('pult', 'Sounds')"
			:add-label="t('pult', 'Add sound')" />

		<h4>{{ t('pult', 'Sounds of parts') }}</h4>
		<p class="sound-settings__hint">
			{{ t('pult', 'A sound of its own for one part, such as a second trumpet sound for the third trumpet.') }}
		</p>
		<RowTable :rows="sound.partSounds"
			:columns="[{ key: 'part', label: t('pult', 'Part'), placeholder: 'Trumpet 3' }, ...soundColumns]"
			:name="t('pult', 'Sounds of parts')"
			:add-label="t('pult', 'Add sound of a part')" />
	</div>
</template>

<script setup>
import { computed } from 'vue'
import { t } from '@nextcloud/l10n'
import RowTable from './RowTable.vue'

// MuseScore's own SoundFont, which needs no upload.
const MS_BASIC = 'MS Basic'
const DYNAMICS = ['ppp', 'pp', 'p', 'mp', 'mf', 'f', 'ff', 'fff']

// The sound object of the page; countIn is always an object here and becomes null when both
// of its fields are empty, as the server stores it.
const props = defineProps({
	sound: { type: Object, required: true },
	countIn: { type: Object, required: true },
	soundfonts: { type: Array, required: true },
})

const transposeColumns = [
	{ key: 'sound', label: t('pult', 'Instrument sound'), placeholder: 'brass.trumpet' },
	{ key: 'semitones', label: t('pult', 'Semitones'), type: 'number', min: -48, max: 48 },
]
const soundColumns = computed(() => [
	{ key: 'soundfont', label: t('pult', 'SoundFont'), width: '18em', options: [MS_BASIC, ...props.soundfonts.map((font) => font.name)] },
	{ key: 'bank', label: t('pult', 'Bank'), type: 'number', min: 0, max: 128 },
	{ key: 'program', label: t('pult', 'Program'), type: 'number', min: 0, max: 127 },
	{ key: 'swell', label: t('pult', 'Swell'), type: 'number', step: 0.05, min: 0, max: 1 },
	{ key: 'fadeIn', label: t('pult', 'Fade-in (s)'), type: 'number', step: 0.01, min: 0, max: 10 },
])
</script>

<style scoped>
.sound-settings__fields {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 24px;
}

.sound-settings__fields label {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.sound-settings__fields input,
.sound-settings__fields select {
	width: 14em;
}

.sound-settings__hint {
	color: var(--color-text-maxcontrast);
}
</style>
