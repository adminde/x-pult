<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="picture-field" :data-testid="`picture-${kind}`">
		<img v-if="present"
			:src="`${pictureUrl(workspace, kind)}?v=${version}`"
			:alt="label"
			class="picture-field__preview">
		<p v-else class="picture-field__none">
			{{ emptyText }}
		</p>
		<div class="picture-field__actions">
			<NcButton variant="secondary" :disabled="busy" @click="input.click()">
				{{ present ? t('pult', 'Replace {label}', { label }) : t('pult', 'Upload {label}', { label }) }}
			</NcButton>
			<NcButton v-if="present"
				variant="tertiary"
				:disabled="busy"
				@click="remove">
				{{ t('pult', 'Remove {label}', { label }) }}
			</NcButton>
		</div>
		<input ref="input"
			class="hidden-visually"
			type="file"
			accept=".png,.jpg,.jpeg,.svg"
			:aria-label="t('pult', 'Upload {label}', { label })"
			@change="upload">
	</div>
</template>

<script setup>
import { ref } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import { pictureUrl, removePicture, uploadPicture } from '../api.js'

// A picture is stored as soon as it is chosen, apart from the Save button of the page,
// because it is a file and not a setting.
const props = defineProps({
	workspace: { type: Number, required: true },
	kind: { type: String, required: true },
	label: { type: String, required: true },
	emptyText: { type: String, required: true },
	present: { type: Boolean, required: true },
})
const emit = defineEmits(['update:present'])

const input = ref(null)
const busy = ref(false)
// Makes the browser fetch the new picture after a replacement.
const version = ref(Date.now())

async function upload(event) {
	const file = event.target.files[0]
	event.target.value = ''
	if (!file) {
		return
	}
	busy.value = true
	try {
		await uploadPicture(props.workspace, props.kind, file)
		version.value = Date.now()
		emit('update:present', true)
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The picture could not be uploaded'))
	} finally {
		busy.value = false
	}
}

async function remove() {
	busy.value = true
	try {
		await removePicture(props.workspace, props.kind)
		emit('update:present', false)
	} catch {
		showError(t('pult', 'The picture could not be removed'))
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.picture-field__preview {
	max-width: 240px;
	max-height: 120px;
	object-fit: contain;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius, 4px);
	padding: 4px;
}

.picture-field__none {
	color: var(--color-text-maxcontrast);
}

.picture-field__actions {
	display: flex;
	gap: 8px;
	margin-top: 8px;
}
</style>
