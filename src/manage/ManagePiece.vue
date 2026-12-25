<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- A sheet opened from a tile shows as the members see it, with the player. The tiles
		choose between the sheets, so above the open one stand only its variants. -->
	<PieceView v-if="openFile"
		:piece="{ name: piece.name, files: openFiles }"
		:section-name="workspace.name"
		:back-href="pieceHref"
		:crumbs="[{ name: workspace.name, href: `#/manage/${workspace.fileId}/settings` }, { name: piece.name, href: pieceHref }]"
		:initial-pdf-id="openFile.fileId" />
	<div v-else class="manage-piece" data-testid="manage-piece">
		<PageHeader :crumbs="[{ name: workspace.name, href: `#/manage/${workspace.fileId}/settings` }, { name: piece.name }]" />
		<h2 class="hidden-visually">
			{{ piece.name }}
		</h2>

		<NcNoteCard v-if="!running" type="warning" data-testid="backend-down">
			{{ t('pult', 'The container that builds and distributes the pieces does not run. Ask the admin of Nextcloud to start it; until then no job can start.') }}
		</NcNoteCard>

		<!-- Build first, then look at the sheets, then distribute: Distribute has a lighter
			shade, the rare actions stand in grey at the end. -->
		<div class="manage-piece__actions">
			<NcButton v-if="piece.musicxml" variant="primary" :disabled="locked" @click="start(workspace.fileId, 'build', piece.id)">
				<template #icon>
					<Hammer :size="20" />
				</template>
				{{ t('pult', 'Build') }}
			</NcButton>
			<NcButton v-else variant="primary" :disabled="uploading" @click="chooseFile">
				<template #icon>
					<Upload :size="20" />
				</template>
				{{ t('pult', 'Upload MusicXML') }}
			</NcButton>
			<NcButton variant="secondary"
				:disabled="locked || !built"
				@click="start(workspace.fileId, 'distribute', piece.id)">
				<template #icon>
					<FileSendOutline :size="20" />
				</template>
				{{ t('pult', 'Distribute') }}
			</NcButton>
			<span class="manage-piece__spacer" />
			<NcButton v-if="piece.musicxml" class="manage-piece__grey" :disabled="uploading" @click="chooseFile">
				<template #icon>
					<Upload :size="20" />
				</template>
				{{ t('pult', 'New version') }}
			</NcButton>
			<NcButton class="manage-piece__grey" :disabled="locked" @click="start(workspace.fileId, 'archive', piece.id)">
				<template #icon>
					<ArchiveArrowDownOutline :size="20" />
				</template>
				{{ t('pult', 'Archive piece') }}
			</NcButton>
		</div>
		<input ref="fileInput"
			class="hidden-visually"
			type="file"
			accept=".musicxml,.xml,.mxl"
			:aria-label="t('pult', 'MusicXML file')"
			data-testid="version-input"
			@change="fileChosen">

		<p v-if="!piece.musicxml" class="manage-piece__hint">
			{{ t('pult', 'The folder of the piece holds no MusicXML named {name}.', { name: piece.name }) }}
		</p>
		<p v-else-if="piece.state === 'outdated' && !active" class="manage-piece__hint">
			{{ t('pult', 'The MusicXML is newer than the files. Build the piece again.') }}
		</p>

		<p v-if="active" class="manage-piece__job" data-testid="job-line">
			<NcLoadingIcon :size="20" />
			<span>{{ actionLabel(active) }}: {{ jobStateLabel(active.state) }}<template v-if="active.progress"> – {{ active.progress }}</template></span>
			<NcButton v-if="active.state === 'queued'" variant="tertiary" @click="cancel(workspace.fileId, active)">
				{{ t('pult', 'Cancel') }}
			</NcButton>
		</p>

		<NcNoteCard v-else-if="last?.state === 'failed'" type="error" data-testid="job-failed">
			<p>{{ t('pult', '{action} failed.', { action: actionLabel(last) }) }}</p>
			<pre v-if="last.log" class="manage-piece__log">{{ tail(last.log) }}</pre>
		</NcNoteCard>

		<template v-if="(active ?? last)?.log">
			<NcButton variant="tertiary"
				:aria-expanded="showLog ? 'true' : 'false'"
				aria-controls="manage-piece-log"
				@click="showLog = !showLog">
				<template #icon>
					<TextBoxOutline :size="20" />
				</template>
				{{ t('pult', 'Log') }}
			</NcButton>
			<pre v-if="showLog" id="manage-piece-log" class="manage-piece__log" data-testid="job-log">{{ (active ?? last).log }}</pre>
		</template>

		<SheetTiles v-if="tiles.length > 0" :tiles="tiles" data-testid="tiles" />
		<p v-else-if="files !== null && built" class="manage-piece__hint">
			{{ t('pult', 'No sheets for this piece.') }}
		</p>
	</div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ArchiveArrowDownOutline from 'vue-material-design-icons/ArchiveArrowDownOutline.vue'
import FileSendOutline from 'vue-material-design-icons/FileSendOutline.vue'
import Hammer from 'vue-material-design-icons/Hammer.vue'
import TextBoxOutline from 'vue-material-design-icons/TextBoxOutline.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import PageHeader from '../components/PageHeader.vue'
import PieceView from '../components/PieceView.vue'
import SheetTiles from '../components/SheetTiles.vue'
import { fetchPieceFiles } from '../api.js'
import { davUrl, labelOf, withoutVariant } from '../files.js'
import { actionLabel, jobStateLabel } from './jobs.js'
import { activeJobOf, cancel, lastJobOf, overviews, replaceMusicXml, start } from './store.js'

const props = defineProps({
	// { fileId, name, path } of the current folder.
	workspace: { type: Object, required: true },
	// The piece as the overview of the jobs lists it.
	piece: { type: Object, required: true },
	// The sheet opened from its tile, or null for the page of the piece.
	fileId: { type: Number, default: null },
})

// The error card shows the end of a log, where the reason of a failure stands.
const TAIL_LINES = 5

const fileInput = ref(null)
const uploading = ref(false)
const showLog = ref(false)
// The files a build left in the piece; null until they are loaded.
const files = ref(null)
// Counts the loads of the files, since a build writes the new sheets under the same names.
const loads = ref(0)

const pieceHref = computed(() => `#/manage/${props.workspace.fileId}/piece/${props.piece.id}`)
const openFile = computed(() => (files.value ?? []).find((file) => file.fileId === props.fileId && file.kind === 'pdf') ?? null)
const openFiles = computed(() => files.value.filter((file) => file.kind !== 'pdf'
	|| withoutVariant(file.label) === withoutVariant(openFile.value.label)))
const running = computed(() => overviews[props.workspace.fileId]?.backendRunning ?? false)
const active = computed(() => activeJobOf(props.workspace.fileId, props.piece.id))
const last = computed(() => lastJobOf(props.workspace.fileId, props.piece.id))
const locked = computed(() => !running.value || active.value !== null)
const built = computed(() => ['built', 'distributed', 'problems'].includes(props.piece.state))
const tiles = computed(() => (files.value ?? []).filter((file) => file.kind === 'pdf').map((file) => ({
	key: `${file.fileId}/${loads.value}`,
	name: labelOf(file),
	href: `${pieceHref.value}/view/${file.fileId}`,
	url: davUrl(file.path),
	testid: `tile-${labelOf(file)}`,
})))

function tail(log) {
	return log.trimEnd().split('\n').slice(-TAIL_LINES).join('\n')
}

async function loadFiles() {
	try {
		files.value = await fetchPieceFiles(props.workspace.fileId, props.piece.id)
		loads.value++
	} catch {
		files.value = []
		showError(t('pult', 'The files of the piece could not be loaded'))
	}
}

function chooseFile() {
	fileInput.value.value = ''
	fileInput.value.click()
}

async function fileChosen(event) {
	const file = event.target.files?.[0]
	if (!file) {
		return
	}
	uploading.value = true
	try {
		await replaceMusicXml(props.workspace.fileId, props.piece, file)
	} finally {
		uploading.value = false
	}
}

// A job of the piece that ends may have made or moved its files. The page is shown only once
// the overview is there, so the first value is the job that had ended before.
watch(() => last.value?.id, () => loadFiles())

onMounted(loadFiles)
</script>

<style scoped>
.manage-piece__actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin: 8px 0 16px;
}

.manage-piece__spacer {
	flex: 1;
}

/* Grey with a background of its own, so that the rare actions read as buttons, not links. */
.manage-piece__grey {
	--color-primary-element-light: var(--color-background-dark);
	--color-primary-element-light-hover: var(--color-background-darker);
	--color-primary-element-light-text: var(--color-main-text);
}

.manage-piece__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 12px;
}

.manage-piece__job {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 12px;
}

.manage-piece__log {
	max-height: 320px;
	overflow: auto;
	white-space: pre-wrap;
	font-size: 12px;
}
</style>
