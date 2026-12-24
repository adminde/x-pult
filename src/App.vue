<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcContent app-name="pult">
		<NcAppNavigation :aria-label="manageMode ? t('pult', 'Management') : t('pult', 'Sections')">
			<template #list>
				<ManageNavigation v-if="manageMode"
					:workspaces="workspaces"
					:route="route"
					:back-href="sectionsHref"
					@add-folder="addFolder"
					@new-piece="(workspace) => newPieceDialog.choose(workspace)" />
				<template v-else>
					<NcAppNavigationCaption :name="t('pult', 'Sections')" />
					<NcAppNavigationItem v-for="section in sections"
						:key="section.id"
						:name="section.name"
						:active="section.id === sectionId"
						:href="`#/${section.id}`"
						@click.prevent="openSection(section.id)" />
					<NcAppNavigationItem v-if="manager" class="pult-management" :name="t('pult', 'Management')" href="#/manage">
						<template #icon>
							<Cog :size="20" />
						</template>
					</NcAppNavigationItem>
				</template>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<div class="pult-page">
				<template v-if="manageMode">
					<FolderSettings v-if="currentWorkspace && route.view === 'settings'"
						:key="`manage-${currentWorkspace.fileId}`"
						:workspace="currentWorkspace"
						@saved="reloadSections"
						@ended="onEnded" />
					<template v-else-if="currentWorkspace && route.view === 'piece'">
						<ManagePiece v-if="managedPiece"
							:key="`piece-${currentWorkspace.fileId}-${managedPiece.id}`"
							:workspace="currentWorkspace"
							:piece="managedPiece"
							:file-id="route.file" />
						<NcEmptyContent v-else-if="failed[currentWorkspace.fileId]" :name="t('pult', 'The jobs of the folder could not be loaded')" />
						<NcLoadingIcon v-else-if="!overviews[currentWorkspace.fileId]" :size="44" />
						<NcEmptyContent v-else :name="t('pult', 'This piece is no longer in the folder')" />
					</template>
					<NcEmptyContent v-else-if="workspaces.length === 0"
						:name="t('pult', 'No folders yet')"
						:description="t('pult', 'Add a folder whose pieces Pult builds and gives to the sections.')" />
					<NcEmptyContent v-else :name="t('pult', 'Choose a piece or the settings of a folder')" />
				</template>

				<NcLoadingIcon v-else-if="loading" :size="44" />

				<NcEmptyContent v-else-if="sections.length === 0"
					:name="t('pult', 'No sections')"
					:description="t('pult', 'None of the section folders is shared with you.')" />

				<PieceView v-else-if="currentPiece"
					:key="currentPiece.name"
					:piece="currentPiece"
					:section-name="currentSection?.name ?? ''"
					:back-href="`#/${sectionId}`" />

				<template v-else>
					<PageHeader :crumbs="[{ name: currentSection?.name ?? '' }]" />
					<!-- The path shows the name; the heading is for screen readers. -->
					<h2 class="hidden-visually">
						{{ currentSection?.name }}
					</h2>
					<NcEmptyContent v-if="pieces.length === 0"
						:name="t('pult', 'No pieces in this section yet')" />
					<SheetTiles v-else :tiles="sectionTiles" data-testid="pieces" />
				</template>
			</div>
		</NcAppContent>

		<NewPieceDialog v-if="manager" ref="newPieceDialog" @added="openManagedPiece" />
		<PreviewDialog v-if="preview"
			:job="preview.job"
			:piece-name="nameOf(preview.workspace, preview.job)"
			:can-confirm="overviews[preview.workspace]?.backendRunning ?? false"
			@close="closePreview"
			@confirm="confirm(preview.workspace, preview.job)" />
	</NcContent>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import Cog from 'vue-material-design-icons/Cog.vue'
import PageHeader from './components/PageHeader.vue'
import PieceView from './components/PieceView.vue'
import SheetTiles from './components/SheetTiles.vue'
import ManageNavigation from './manage/ManageNavigation.vue'
import FolderSettings from './manage/FolderSettings.vue'
import ManagePiece from './manage/ManagePiece.vue'
import NewPieceDialog from './manage/NewPieceDialog.vue'
import PreviewDialog from './manage/PreviewDialog.vue'
import { confirm, failed, nameOf, overviews, preview, watchWorkspaces } from './manage/store.js'
import { pickFolder } from './settings/pickFolder.js'
import { addWorkspace, fetchPieces, fetchSections, fetchWorkspaces } from './api.js'
import { davUrl } from './files.js'

// The last section a member opened is preselected the next time, so a trumpet player
// lands on the trumpet pieces without a click.
const STORAGE_KEY = 'pult.section'

const sections = ref([])
const sectionId = ref(null)
const pieces = ref([])
const pieceName = ref(null)
const loading = ref(true)
const manager = loadState('pult', 'manager', false)
const workspaces = ref([])
const route = ref({ manage: false, workspace: null, view: null, piece: null, file: null })
const newPieceDialog = ref(null)

const manageMode = computed(() => manager && route.value.manage)
const currentSection = computed(() => sections.value.find((section) => section.id === sectionId.value))
const currentPiece = computed(() => pieces.value.find((piece) => piece.name === pieceName.value))
const currentWorkspace = computed(() => workspaces.value.find((workspace) => workspace.fileId === route.value.workspace))
const managedPiece = computed(() => overviews[route.value.workspace]?.pieces.find((piece) => piece.id === route.value.piece))
const sectionsHref = computed(() => `#/${sectionId.value ?? sections.value[0]?.id ?? ''}`)
const sectionTiles = computed(() => pieces.value.map((piece) => {
	const pdf = piece.files.find((file) => file.kind === 'pdf')
	return {
		key: `${sectionId.value}/${piece.name}`,
		name: piece.name,
		href: `#/${sectionId.value}/${encodeURIComponent(piece.name)}`,
		url: pdf ? davUrl(pdf.path) : null,
	}
}))

/**
 * The location hash, so that the back button and bookmarks work without a router:
 * "#/<section id>" or "#/<section id>/<piece>" for the sections, and for managers "#/manage",
 * "#/manage/<folder id>/settings", "#/manage/<folder id>/piece/<piece id>" and
 * "#/manage/<folder id>/piece/<piece id>/view/<file id>". The bare "#/manage/<folder id>"
 * of older bookmarks opens the settings of the folder.
 */
function parseHash() {
	const [, first, ...rest] = window.location.hash.split('/')
	const number = (value) => {
		const parsed = Number.parseInt(value ?? '', 10)
		return Number.isNaN(parsed) ? null : parsed
	}
	if (first === 'manage') {
		const [workspace, view, piece, , file] = rest
		return {
			manage: true,
			workspace: number(workspace),
			view: workspace === undefined ? null : (view === 'piece' ? 'piece' : 'settings'),
			piece: view === 'piece' ? number(piece) : null,
			file: view === 'piece' ? number(file) : null,
			section: null,
			pieceName: null,
		}
	}
	return {
		manage: false,
		workspace: null,
		view: null,
		piece: null,
		file: null,
		section: number(first),
		pieceName: rest[0] === undefined ? null : decodeURIComponent(rest[0]),
	}
}

async function loadPieces(id) {
	loading.value = true
	try {
		pieces.value = await fetchPieces(id)
	} catch (error) {
		pieces.value = []
		showError(t('pult', 'The pieces could not be loaded'))
	} finally {
		loading.value = false
	}
}

async function openSection(id) {
	if (window.location.hash !== `#/${id}`) {
		window.location.hash = `#/${id}`
	}
	pieceName.value = null
	if (id === sectionId.value) {
		return
	}
	sectionId.value = id
	window.localStorage.setItem(STORAGE_KEY, String(id))
	await loadPieces(id)
}

/**
 * Shows the section of the hash, else the one opened last, else the first, and rewrites a
 * hash that names no section of the user.
 */
async function showSections(parsed) {
	const visible = (id) => sections.value.some((section) => section.id === id)
	const first = [parsed.section, Number.parseInt(window.localStorage.getItem(STORAGE_KEY) ?? '', 10), sections.value[0]?.id].find(visible)
	if (first === undefined) {
		loading.value = false
		return
	}
	if (parsed.section !== first) {
		window.history.replaceState(null, '', `#/${first}`)
	}
	pieceName.value = parsed.section === first ? parsed.pieceName : null
	if (first !== sectionId.value) {
		sectionId.value = first
		window.localStorage.setItem(STORAGE_KEY, String(first))
		await loadPieces(first)
	} else {
		loading.value = false
	}
}

async function applyHash() {
	const parsed = parseHash()
	// A member, or a bookmark of a folder that is no longer current or not the user's to
	// manage, leads to the sections instead of an empty page.
	if (parsed.manage && (!manager || (parsed.workspace !== null && !workspaces.value.some((w) => w.fileId === parsed.workspace)))) {
		route.value = { ...parsed, manage: false }
		await showSections({ section: null, pieceName: null })
		return
	}
	route.value = parsed
	if (!parsed.manage) {
		await showSections(parsed)
	}
}

function openManagedPiece(workspace, piece) {
	window.location.hash = `#/manage/${workspace.fileId}/piece/${piece.id}`
}

function closePreview() {
	preview.value = null
}

async function addFolder() {
	const folder = await pickFolder(t('pult', 'Add folder'), (name) => t('pult', 'Add {name}', { name }))
	if (folder === null) {
		return
	}
	try {
		workspaces.value = await addWorkspace(folder.fileId)
		window.location.hash = `#/manage/${folder.fileId}/settings`
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The folder could not be added'))
	}
}

// What a manager changes in a current folder changes the sections in the navigation too.
async function reloadSections() {
	try {
		sections.value = await fetchSections()
	} catch {
		showError(t('pult', 'The sections could not be loaded'))
	}
}

async function onEnded(remaining) {
	workspaces.value = remaining
	await reloadSections()
	window.location.hash = '#/manage'
}

// The jobs of the folders are followed only while the management is open.
watch([manageMode, workspaces], () => watchWorkspaces(manageMode.value ? workspaces.value.map((w) => w.fileId) : []))

onMounted(async () => {
	try {
		[sections.value, workspaces.value] = await Promise.all([fetchSections(), manager ? fetchWorkspaces() : []])
	} catch (error) {
		showError(t('pult', 'The sections could not be loaded'))
	}
	// Only now, since a hash read before the folders are known would count every folder as
	// unknown.
	window.addEventListener('hashchange', applyHash)
	await applyHash()
})

onBeforeUnmount(() => {
	window.removeEventListener('hashchange', applyHash)
	watchWorkspaces([])
})
</script>

<style scoped>
/* The padding is shared with the player bar of a piece, which reaches over it to span the
   whole content area. The left side leaves room for the navigation toggle. */
/* At least as high as the content area, so that a piece can put its player bar at the
   lower edge however short its sheets are. */
.pult-page {
	--pult-padding-left: 52px;
	--pult-padding-right: 20px;
	--pult-padding-bottom: 20px;
	display: flex;
	flex-direction: column;
	box-sizing: border-box;
	min-height: 100%;
	padding: 8px var(--pult-padding-right) var(--pult-padding-bottom) var(--pult-padding-left);
}

/* On a phone only the path keeps clear of the navigation toggle; the sheets below take the
   width up to the edge. */
@media (max-width: 600px) {
	.pult-page {
		--pult-padding-left: 12px;
		--pult-padding-right: 12px;
	}
}

.pult-management {
	margin-top: 12px;
}
</style>
