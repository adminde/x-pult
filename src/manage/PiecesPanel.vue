<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="pieces-panel" data-testid="pieces-panel">
		<h3>{{ t('pult', 'Pieces') }}</h3>
		<NcLoadingIcon v-if="overview === null" :size="32" />
		<template v-else>
			<NcNoteCard v-if="!overview.backendRunning" type="warning" data-testid="backend-down">
				{{ t('pult', 'The container that builds and distributes the pieces does not run. Ask the admin of Nextcloud to start it; until then no job can start.') }}
			</NcNoteCard>

			<table v-if="overview.pieces.length > 0" class="pieces-panel__table">
				<thead>
					<tr>
						<th>{{ t('pult', 'Piece') }}</th>
						<th>{{ t('pult', 'State') }}</th>
						<th><span class="hidden-visually">{{ t('pult', 'Actions') }}</span></th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="piece in overview.pieces" :key="piece.id" :data-testid="`piece-${piece.name}`">
						<td>{{ piece.name }}</td>
						<td :class="`pieces-panel__state--${piece.state}`">
							{{ piece.musicxml ? pieceStateLabel(piece.state) : t('pult', 'No MusicXML named {name}', { name: piece.name }) }}
						</td>
						<td class="pieces-panel__actions">
							<NcButton :disabled="locked(piece) || !piece.musicxml" @click="start('build', piece)">
								{{ t('pult', 'Build') }}
							</NcButton>
							<NcButton :disabled="locked(piece)" @click="start('distribute', piece)">
								{{ t('pult', 'Distribute …') }}
							</NcButton>
							<NcButton :disabled="locked(piece)" @click="start('archive', piece)">
								{{ t('pult', 'Archive …') }}
							</NcButton>
							<NcButton variant="tertiary" :disabled="uploading" @click="chooseVersion(piece)">
								{{ t('pult', 'New version') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
			<p v-else class="pieces-panel__hint">
				{{ t('pult', 'No pieces in this folder yet. A piece is a folder in it with a MusicXML named like the folder.') }}
			</p>

			<div class="pieces-panel__toolbar">
				<NcButton variant="secondary" :disabled="uploading" @click="chooseNewPiece">
					<template #icon>
						<Upload :size="20" />
					</template>
					{{ t('pult', 'New piece from MusicXML') }}
				</NcButton>
				<NcButton variant="secondary" :disabled="!overview.backendRunning || checking" @click="start('check', null)">
					{{ t('pult', 'Check all') }}
				</NcButton>
			</div>
			<input ref="fileInput"
				class="hidden-visually"
				type="file"
				accept=".musicxml,.xml,.mxl"
				:aria-label="t('pult', 'MusicXML file')"
				data-testid="musicxml-input"
				@change="fileChosen">

			<template v-if="overview.active.length > 0">
				<h4>{{ t('pult', 'Queue') }}</h4>
				<ul class="pieces-panel__queue" data-testid="queue">
					<li v-for="job in overview.active" :key="job.id">
						<span class="pieces-panel__what">{{ actionLabel(job) }}<template v-if="job.piece"> · {{ nameOf(job) }}</template></span>
						{{ jobStateLabel(job.state) }}<template v-if="job.progress"> – {{ job.progress }}</template>
						<NcButton v-if="job.state === 'queued'" variant="tertiary" @click="cancel(job)">
							{{ t('pult', 'Cancel') }}
						</NcButton>
					</li>
				</ul>
			</template>

			<template v-if="overview.recent.length > 0">
				<h4>{{ t('pult', 'Last jobs') }}</h4>
				<JobLog v-for="job in overview.recent.slice(0, 8)"
					:key="job.id"
					:job="job"
					:piece-name="job.piece ? nameOf(job) : ''"
					:confirmed="confirmed.has(job.id)"
					@show-preview="preview = job" />
			</template>
		</template>

		<PreviewDialog v-if="preview"
			:job="preview"
			:piece-name="nameOf(preview)"
			:can-confirm="overview?.backendRunning ?? false"
			@close="preview = null"
			@confirm="confirm(preview)" />

		<NcDialog v-if="newPiece"
			:name="t('pult', 'New piece')"
			:open="true"
			:buttons="[
				{ label: t('pult', 'Cancel'), callback: () => { newPiece = null } },
				{ label: t('pult', 'Upload'), variant: 'primary', disabled: newPiece.name.trim() === '' || uploading, callback: () => { uploadNewPiece(); return false } },
			]"
			@update:open="(open) => { if (!open) newPiece = null }">
			<p>{{ t('pult', 'Pult puts {file} into a new folder of the piece in {folder}, named as the piece.', { file: newPiece.file.name, folder: workspace.name }) }}</p>
			<label class="pieces-panel__field">
				{{ t('pult', 'Name of the piece') }}
				<input v-model="newPiece.name" type="text">
			</label>
			<NcCheckboxRadioSwitch v-model="newPiece.build" :disabled="!overview?.backendRunning">
				{{ t('pult', 'Build it right away') }}
			</NcCheckboxRadioSwitch>
		</NcDialog>
	</section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import Upload from 'vue-material-design-icons/Upload.vue'
import { cancelJob, confirmJob, fetchJobs, startJob, uploadPiece, uploadVersion } from '../api.js'
import { actionLabel, jobStateLabel, pieceStateLabel, suggestedName } from './jobs.js'
import JobLog from './JobLog.vue'
import PreviewDialog from './PreviewDialog.vue'

const props = defineProps({
	// { fileId, name, path } of the current folder.
	workspace: { type: Object, required: true },
})

// While a job waits or runs the page follows it closely, else it only notices a container
// that starts or stops.
const BUSY_MS = 3000
const IDLE_MS = 15000

const overview = ref(null)
const preview = ref(null)
const newPiece = ref(null)
const uploading = ref(false)
const fileInput = ref(null)
// The previews started on this page, whose result opens as soon as it is there.
const awaited = new Set()
let target = null
let timer = null
// Set when the panel goes, so that an answer still on its way schedules no further round.
let stopped = false

const checking = computed(() => overview.value.active.some((job) => job.action === 'check'))

/**
 * The name of the piece of a job. A piece that left the folder, such as into the archive,
 * keeps the name the result of its job gives.
 */
function nameOf(job) {
	return overview.value?.pieces.find((piece) => piece.id === job.piece)?.name
		?? job.result?.piece
		?? t('pult', 'a piece no longer in this folder')
}

function locked(piece) {
	return !overview.value.backendRunning || overview.value.active.some((job) => job.piece === piece.id)
}

// The previews a run was started from; Pult confirms each preview once.
const confirmed = computed(() => new Set([...(overview.value?.active ?? []), ...(overview.value?.recent ?? [])]
	.map((job) => job.previewId).filter((id) => id !== null)))

function apply(state) {
	overview.value = state
	for (const job of state.recent) {
		if (awaited.has(job.id) && job.state !== 'queued' && job.state !== 'running') {
			awaited.delete(job.id)
			if (job.state === 'done') {
				preview.value = job
			}
		}
	}
}

async function refresh() {
	clearTimeout(timer)
	try {
		const state = await fetchJobs(props.workspace.fileId)
		if (stopped) {
			return
		}
		apply(state)
	} catch {
		// The next round tries again; a page left open must not fill up with messages.
	}
	if (!stopped) {
		timer = setTimeout(refresh, overview.value?.active.length > 0 ? BUSY_MS : IDLE_MS)
	}
}

async function start(action, piece) {
	try {
		const job = await startJob(props.workspace.fileId, action, piece?.id ?? null)
		if (job.mode === 'preview') {
			awaited.add(job.id)
		}
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be started'))
	}
	await refresh()
}

async function confirm(job) {
	preview.value = null
	try {
		await confirmJob(job.id)
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be started'))
	}
	await refresh()
}

async function cancel(job) {
	try {
		await cancelJob(job.id)
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be cancelled'))
	}
	await refresh()
}

function chooseNewPiece() {
	target = null
	fileInput.value.value = ''
	fileInput.value.click()
}

function chooseVersion(piece) {
	target = piece
	fileInput.value.value = ''
	fileInput.value.click()
}

async function fileChosen(event) {
	const file = event.target.files?.[0]
	if (!file) {
		return
	}
	if (target === null) {
		newPiece.value = { file, name: await suggestedName(file), build: overview.value.backendRunning }
		return
	}
	const piece = target
	uploading.value = true
	try {
		apply(await uploadVersion(props.workspace.fileId, piece.id, file))
		showSuccess(t('pult', 'New version of {piece} uploaded', { piece: piece.name }))
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The file could not be uploaded'))
	} finally {
		uploading.value = false
	}
}

async function uploadNewPiece() {
	const { file, build } = newPiece.value
	const name = newPiece.value.name.trim()
	uploading.value = true
	try {
		apply(await uploadPiece(props.workspace.fileId, name, file))
		newPiece.value = null
		showSuccess(t('pult', '{piece} uploaded', { piece: name }))
		const created = overview.value.pieces.find((piece) => piece.name === name)
		if (build && created) {
			await start('build', created)
		}
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The file could not be uploaded'))
	} finally {
		uploading.value = false
	}
}

onMounted(refresh)
onUnmounted(() => {
	stopped = true
	clearTimeout(timer)
})
</script>

<style scoped>
.pieces-panel__table {
	border-collapse: collapse;
	margin-bottom: 12px;
}

.pieces-panel__table th,
.pieces-panel__table td {
	text-align: start;
	padding: 4px 16px 4px 0;
	vertical-align: middle;
}

.pieces-panel__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
}

.pieces-panel__state--outdated,
.pieces-panel__state--problems {
	color: var(--color-warning-text);
}

.pieces-panel__toolbar {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.pieces-panel__hint {
	color: var(--color-text-maxcontrast);
}

.pieces-panel__queue {
	list-style: none;
	padding: 0;
}

.pieces-panel__queue li {
	display: flex;
	align-items: center;
	gap: 12px;
}

.pieces-panel__what {
	font-weight: bold;
}

.pieces-panel__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 12px 0;
}
</style>
