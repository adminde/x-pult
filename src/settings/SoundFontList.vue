<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="soundfont-list" data-testid="soundfonts">
		<h4>{{ t('pult', 'SoundFonts') }}</h4>
		<p class="soundfont-list__hint">
			{{ t('pult', 'The SoundFonts the sounds below may play, as SF2 or SF3 files. MS Basic comes with MuseScore. Swell and fade-in need an SF2 file.') }}
		</p>
		<ul v-if="soundfonts.length > 0">
			<li v-for="font in soundfonts" :key="font.name" :data-testid="`soundfont-${font.name}`">
				<span class="soundfont-list__name">{{ font.name }}</span>
				<span class="soundfont-list__file">{{ font.file }} · {{ megabytes.format(font.size / 1e6) }}</span>
				<NcButton variant="tertiary"
					:aria-label="t('pult', 'Delete the SoundFont {name}', { name: font.name })"
					:disabled="busy"
					@click="remove(font.name)">
					<template #icon>
						<Delete :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
		<NcButton variant="secondary" :disabled="busy" @click="input.click()">
			<template #icon>
				<NcLoadingIcon v-if="busy" :size="20" />
				<Upload v-else :size="20" />
			</template>
			{{ t('pult', 'Upload SoundFont') }}
		</NcButton>
		<input ref="input"
			class="hidden-visually"
			type="file"
			accept=".sf2,.sf3"
			:aria-label="t('pult', 'Upload SoundFont')"
			@change="upload">
	</div>
</template>

<script setup>
import { ref } from 'vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import Delete from 'vue-material-design-icons/Delete.vue'
import Upload from 'vue-material-design-icons/Upload.vue'

// A SoundFont is stored as soon as it is chosen, apart from the Save button of the page,
// because the sounds may only name SoundFonts that are uploaded.
const soundfonts = defineModel({ type: Array, required: true })

const input = ref(null)
const busy = ref(false)
const megabytes = new Intl.NumberFormat(undefined, { style: 'unit', unit: 'megabyte', maximumFractionDigits: 1 })

async function upload(event) {
	const file = event.target.files[0]
	event.target.value = ''
	if (!file) {
		return
	}
	busy.value = true
	const form = new FormData()
	form.append('file', file)
	try {
		const { data } = await axios.post(generateUrl('/apps/pult/api/soundfonts'), form)
		soundfonts.value = data.soundfonts
		showSuccess(t('pult', 'SoundFont {name} uploaded', { name: file.name }))
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The SoundFont could not be uploaded'))
	} finally {
		busy.value = false
	}
}

async function remove(name) {
	busy.value = true
	try {
		const { data } = await axios.delete(generateUrl('/apps/pult/api/soundfonts/{name}', { name }))
		soundfonts.value = data.soundfonts
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The SoundFont could not be deleted'))
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.soundfont-list {
	margin-bottom: 24px;
}

.soundfont-list ul {
	margin-bottom: 8px;
}

.soundfont-list li {
	display: flex;
	align-items: center;
	gap: 12px;
}

.soundfont-list__name {
	font-weight: bold;
}

.soundfont-list__file,
.soundfont-list__hint {
	color: var(--color-text-maxcontrast);
}
</style>
