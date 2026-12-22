<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="manage">
		<PageHeader :crumbs="[{ name: t('pult', 'Management') }, { name: workspace.name }]" />
		<h2 class="hidden-visually">
			{{ workspace.name }}
		</h2>
		<NcLoadingIcon v-if="document === null" :size="44" />

		<form v-else class="manage__form" @submit.prevent="save">
			<p class="manage__hint">
				{{ t('pult', 'Current folder {path}. X-Satz makes the files of every piece in it and gives them to the sections.', { path: workspace.path }) }}
			</p>
			<p v-if="pieces.length > 0" class="manage__hint" data-testid="pieces-of-folder">
				{{ t('pult', 'Pieces: {pieces}', { pieces: pieces.join(', ') }) }}
			</p>
			<!-- Up here and not beside Save, which stands alone at the end of the page. -->
			<NcButton variant="tertiary" @click="end">
				<template #icon>
					<FolderRemoveOutline :size="20" />
				</template>
				{{ t('pult', 'End as current folder') }}
			</NcButton>

			<h3>{{ t('pult', 'Sections') }}</h3>
			<SectionCard v-for="(section, index) in document.sections"
				:key="index"
				:section="section"
				:index="index"
				:folder="folders[section.fileId] ?? null"
				:readers="readers[section.fileId] ?? null"
				:parts="parts"
				:groups="groupNames"
				@choose-folder="chooseSectionFolder(section)"
				@remove="document.sections.splice(index, 1)" />
			<NcButton variant="secondary" @click="addSection">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('pult', 'Add section') }}
			</NcButton>

			<h3>{{ t('pult', 'Substitutes') }}</h3>
			<p class="manage__hint">
				{{ t('pult', 'When a piece lacks a part, a section reads another part instead.') }}
			</p>
			<RowTable :rows="document.missing"
				:columns="[
					{ key: 'part', label: t('pult', 'Missing part') },
					{ key: 'section', label: t('pult', 'Section') },
					{ key: 'reader', label: t('pult', 'Part read instead') },
				]"
				:name="t('pult', 'Substitutes')"
				:add-label="t('pult', 'Add substitute')" />

			<h3>{{ t('pult', 'Groups') }}</h3>
			<p class="manage__hint">
				{{ t('pult', 'Parts that belong together get a score and a mix of their own in every piece in which the group holds at least two parts and not all of them.') }}
			</p>
			<div v-for="(group, index) in document.groups"
				:key="index"
				class="manage__group"
				role="group"
				:aria-label="t('pult', 'Group {number}', { number: index + 1 })"
				:data-testid="`group-${index + 1}`">
				<label>
					{{ t('pult', 'Group name') }}
					<input v-model="group.name" type="text">
				</label>
				<NcSelect v-model="group.parts"
					class="manage__group-parts"
					:input-label="t('pult', 'Parts')"
					:options="parts"
					:multiple="true"
					:taggable="true"
					:close-on-select="false" />
				<NcButton variant="tertiary"
					:aria-label="t('pult', 'Remove group {number}', { number: index + 1 })"
					@click="document.groups.splice(index, 1)">
					<template #icon>
						<Close :size="20" />
					</template>
				</NcButton>
			</div>
			<NcButton variant="secondary" @click="document.groups.push({ name: '', parts: [] })">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('pult', 'Add group') }}
			</NcButton>

			<h3>{{ t('pult', 'File names') }}</h3>
			<div class="manage__fields">
				<label>
					{{ t('pult', 'Score name') }}
					<input v-model="document.names.scoreName" type="text" :placeholder="t('pult', 'such as Score')">
				</label>
				<label>
					{{ t('pult', 'Band name') }}
					<input v-model="document.names.bandName" type="text" :placeholder="t('pult', 'such as Band')">
				</label>
				<label>
					{{ t('pult', 'Folder for MusicXML') }}
					<input v-model="document.names.musicxmlPath" type="text" :placeholder="t('pult', 'such as Data')">
				</label>
				<label>
					{{ t('pult', 'Folder for PDFs') }}
					<input v-model="document.names.pdfPath" type="text" :placeholder="t('pult', 'such as Sheets')">
				</label>
				<label>
					{{ t('pult', 'Folder for audio') }}
					<input v-model="document.names.audioPath" type="text" :placeholder="t('pult', 'such as Audio')">
				</label>
				<label>
					{{ t('pult', 'Folder for videos') }}
					<input v-model="document.names.videoPath" type="text" :placeholder="t('pult', 'such as Video')">
				</label>
			</div>
			<p class="manage__hint">
				{{ t('pult', 'The score and the band are called after the piece and this word, such as March - Score.pdf. The folders lie inside every section. Empty fields put the files straight into the section.') }}
				{{ t('pult', 'The MusicXML of a piece is named after it and lies in its folder for MusicXML, or else straight in the folder of the piece.') }}
			</p>

			<h3>{{ t('pult', 'Archive') }}</h3>
			<div class="manage__folder">
				<span v-if="document.archiveFolder && folders[document.archiveFolder]" class="manage__path">
					{{ folders[document.archiveFolder].path }}
				</span>
				<span v-else-if="document.archiveFolder" class="manage__hint">{{ t('pult', 'Not in your files') }}</span>
				<span v-else class="manage__hint">{{ t('pult', 'No archive folder chosen') }}</span>
				<NcButton variant="secondary" @click="chooseArchive">
					{{ t('pult', 'Choose archive folder') }}
				</NcButton>
			</div>

			<h3>{{ t('pult', 'Output') }}</h3>
			<NcCheckboxRadioSwitch v-model="document.output.mscz">
				{{ t('pult', 'MuseScore file next to every PDF') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="document.output.midi">
				{{ t('pult', 'MIDI next to every MP3') }}
			</NcCheckboxRadioSwitch>

			<h3>{{ t('pult', 'Design') }}</h3>
			<div class="manage__fields">
				<label>
					{{ t('pult', 'Accent colour') }}
					<input v-model="document.theme.color" type="text" :placeholder="t('pult', 'such as #0082c9')">
				</label>
			</div>
			<p class="manage__hint">
				{{ t('pult', 'Without an accent colour X-Satz takes the colour of the logo.') }}
			</p>
			<PictureField v-model:present="pictures.logo"
				:workspace="workspace.fileId"
				kind="logo"
				:label="t('pult', 'logo')"
				:empty-text="t('pult', 'No logo yet: the PDFs have none.')" />

			<h3>{{ t('pult', 'Tags of the MP3s') }}</h3>
			<div class="manage__fields">
				<label>
					{{ t('pult', 'Album') }}
					<input v-model="document.tags.album" type="text">
				</label>
				<label>
					{{ t('pult', 'Artist') }}
					<input v-model="document.tags.artist" type="text">
				</label>
				<label>
					{{ t('pult', 'Album artist') }}
					<input v-model="document.tags.albumArtist" type="text">
				</label>
				<label>
					{{ t('pult', 'Genre') }}
					<input v-model="document.tags.genre" type="text">
				</label>
			</div>
			<PictureField v-model:present="pictures.cover"
				:workspace="workspace.fileId"
				kind="cover"
				:label="t('pult', 'cover')"
				:empty-text="t('pult', 'No cover yet: the MP3s show the logo.')" />

			<!-- Alone at the end of the page, so that it is clear that it saves everything above. -->
			<div class="manage__save">
				<NcButton variant="primary" type="submit" :disabled="saving">
					{{ t('pult', 'Save') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import Close from 'vue-material-design-icons/Close.vue'
import FolderRemoveOutline from 'vue-material-design-icons/FolderRemoveOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import PageHeader from '../components/PageHeader.vue'
import PictureField from '../settings/PictureField.vue'
import RowTable from '../settings/RowTable.vue'
import { pickFolder } from '../settings/pickFolder.js'
import { fetchParts, fetchWorkspace, removeWorkspace, saveWorkspace } from '../api.js'
import SectionCard from './SectionCard.vue'

const props = defineProps({
	// { fileId, name, path } of the current folder.
	workspace: { type: Object, required: true },
})
const emit = defineEmits(['ended', 'saved'])

const document = ref(null)
const folders = ref({})
const readers = ref({})
const pieces = ref([])
const parts = ref([])
const pictures = reactive({ logo: false, cover: false })
const saving = ref(false)

const groupNames = computed(() => document.value.groups.map((group) => group.name).filter((name) => name !== ''))

function apply(state) {
	document.value = state.document
	folders.value = state.folders
	readers.value = state.readers
	pieces.value = state.pieces
	pictures.logo = state.pictures.logo
	pictures.cover = state.pictures.cover
}

function addSection() {
	document.value.sections.push({ fileId: null, name: '', parts: [], files: [], groups: [], flat: true })
}

async function chooseSectionFolder(section) {
	const folder = await pickFolder(t('pult', 'Folder of the section'), (name) => t('pult', 'Choose {name}', { name }))
	if (folder === null) {
		return
	}
	section.fileId = folder.fileId
	if (section.name === '') {
		section.name = folder.name
	}
	folders.value = { ...folders.value, [folder.fileId]: { name: folder.name, path: folder.path } }
	// The readers are counted again when the page is saved.
	delete readers.value[folder.fileId]
}

async function chooseArchive() {
	const folder = await pickFolder(t('pult', 'Archive folder'), (name) => t('pult', 'Choose {name}', { name }))
	if (folder !== null) {
		document.value.archiveFolder = folder.fileId
		folders.value = { ...folders.value, [folder.fileId]: { name: folder.name, path: folder.path } }
	}
}

async function save() {
	saving.value = true
	try {
		apply(await saveWorkspace(props.workspace.fileId, document.value))
		showSuccess(t('pult', 'Settings saved'))
		emit('saved')
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'Settings could not be saved'))
	} finally {
		saving.value = false
	}
}

async function end() {
	// eslint-disable-next-line no-alert
	const question = n('pult',
		'End {name} as current folder? Its settings and pictures are deleted, and the members no longer see its section. Its files stay where they are.',
		'End {name} as current folder? Its settings and pictures are deleted, and the members no longer see its %n sections. Its files stay where they are.',
		document.value.sections.length, { name: props.workspace.name })
	if (!window.confirm(question)) {
		return
	}
	try {
		emit('ended', await removeWorkspace(props.workspace.fileId))
	} catch {
		showError(t('pult', 'The current folder could not be ended'))
	}
}

onMounted(async () => {
	try {
		const [state, found] = await Promise.all([fetchWorkspace(props.workspace.fileId), fetchParts(props.workspace.fileId)])
		apply(state)
		parts.value = found
	} catch {
		showError(t('pult', 'The settings could not be loaded'))
	}
})
</script>

<style scoped>
.manage__form h3 {
	margin-top: 24px;
}

.manage__hint {
	color: var(--color-text-maxcontrast);
	max-width: 720px;
}

.manage__fields {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 24px;
}

.manage__fields label,
.manage__group label {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.manage__group {
	display: flex;
	flex-wrap: wrap;
	align-items: end;
	gap: 12px;
	margin-bottom: 8px;
}

.manage__group-parts {
	min-width: 280px;
	flex: 1;
	max-width: 480px;
}

.manage__folder {
	display: flex;
	align-items: center;
	gap: 12px;
}

.manage__path {
	font-family: var(--font-face-monospace, monospace);
}

.manage__save {
	margin-top: 32px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border);
}
</style>
