<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<input ref="fileInput"
			class="hidden-visually"
			type="file"
			accept=".musicxml,.xml,.mxl"
			:aria-label="t('pult', 'MusicXML file')"
			data-testid="musicxml-input"
			@change="fileChosen">
		<NcDialog v-if="draft"
			:name="t('pult', 'New piece')"
			:open="true"
			:buttons="[
				{ label: t('pult', 'Cancel'), callback: () => { draft = null } },
				{ label: t('pult', 'Upload'), variant: 'primary', disabled: draft.name.trim() === '' || uploading, callback: () => { upload(); return false } },
			]"
			@update:open="(open) => { if (!open) draft = null }">
			<p>{{ t('pult', 'Pult puts {file} into a new folder of the piece in {folder}, named as the piece.', { file: draft.file.name, folder: draft.workspace.name }) }}</p>
			<label class="new-piece__field">
				{{ t('pult', 'Name of the piece') }}
				<input v-model="draft.name" type="text">
			</label>
			<NcCheckboxRadioSwitch v-model="draft.build" :disabled="!running">
				{{ t('pult', 'Build it right away') }}
			</NcCheckboxRadioSwitch>
		</NcDialog>
	</div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { suggestedName } from './jobs.js'
import { addPiece, overviews } from './store.js'

const emit = defineEmits(['added'])

const fileInput = ref(null)
// { workspace, file, name, build } while the dialog is open.
const draft = ref(null)
const uploading = ref(false)
let target = null

const running = computed(() => overviews[draft.value?.workspace.fileId]?.backendRunning ?? false)

/**
 * Asks for the MusicXML of a new piece in the folder.
 *
 * @param {object} workspace { fileId, name, path }
 */
function choose(workspace) {
	target = workspace
	fileInput.value.value = ''
	fileInput.value.click()
}

async function fileChosen(event) {
	const file = event.target.files?.[0]
	if (!file || target === null) {
		return
	}
	const backendRunning = overviews[target.fileId]?.backendRunning ?? false
	draft.value = { workspace: target, file, name: await suggestedName(file), build: backendRunning }
}

async function upload() {
	const { workspace, file, build } = draft.value
	uploading.value = true
	try {
		const piece = await addPiece(workspace.fileId, draft.value.name.trim(), file, build)
		if (piece) {
			draft.value = null
			emit('added', workspace, piece)
		}
	} finally {
		uploading.value = false
	}
}

defineExpose({ choose })
</script>

<style scoped>
.new-piece__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 12px 0;
}
</style>
