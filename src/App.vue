<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcContent app-name="pult">
		<NcAppNavigation :aria-label="t('pult', 'Sections')">
			<template #list>
				<NcAppNavigationCaption :name="t('pult', 'Sections')" />
				<NcAppNavigationItem v-for="section in sections"
					:key="section.id"
					:name="section.name"
					:active="section.id === sectionId"
					:href="`#/${section.id}`"
					@click.prevent="openSection(section.id)" />
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<div class="pult-page">
				<NcLoadingIcon v-if="loading" :size="44" />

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
					<ul v-else class="pult-pieces" data-testid="pieces">
						<li v-for="piece in pieces" :key="`${sectionId}/${piece.name}`">
							<a :href="pieceHash(piece.name)" :aria-label="piece.name">
								<PdfThumbnail v-if="firstPdf(piece)" :url="davUrl(firstPdf(piece).path)" />
								<span v-else class="pult-pieces__none">
									<FileMusicOutline :size="48" />
								</span>
								<span class="pult-pieces__name">{{ piece.name }}</span>
							</a>
						</li>
					</ul>
				</template>
			</div>
		</NcAppContent>
	</NcContent>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import FileMusicOutline from 'vue-material-design-icons/FileMusicOutline.vue'
import PageHeader from './components/PageHeader.vue'
import PdfThumbnail from './components/PdfThumbnail.vue'
import PieceView from './components/PieceView.vue'
import { fetchPieces, fetchSections } from './api.js'
import { davUrl } from './files.js'

// The last section a member opened is preselected the next time, so a trumpet player
// lands on the trumpet pieces without a click.
const STORAGE_KEY = 'pult.section'

const sections = ref([])
const sectionId = ref(null)
const pieces = ref([])
const pieceName = ref(null)
const loading = ref(true)

const currentSection = computed(() => sections.value.find((section) => section.id === sectionId.value))
const currentPiece = computed(() => pieces.value.find((piece) => piece.name === pieceName.value))

/**
 * The location hash is "#/<section id>" or "#/<section id>/<piece>", so the back button
 * and bookmarks work without a router.
 */
function parseHash() {
	const [, section, piece] = window.location.hash.split('/')
	return {
		section: Number.parseInt(section ?? '', 10),
		piece: piece === undefined ? null : decodeURIComponent(piece),
	}
}

function firstPdf(piece) {
	return piece.files.find((file) => file.kind === 'pdf')
}

function pieceHash(name) {
	return `#/${sectionId.value}/${encodeURIComponent(name)}`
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

async function onHashChange() {
	const { section, piece } = parseHash()
	if (!sections.value.some((s) => s.id === section)) {
		return
	}
	if (section !== sectionId.value) {
		sectionId.value = section
		window.localStorage.setItem(STORAGE_KEY, String(section))
		await loadPieces(section)
	}
	pieceName.value = piece
}

onMounted(async () => {
	try {
		sections.value = await fetchSections()
	} catch (error) {
		showError(t('pult', 'The sections could not be loaded'))
	}
	const visible = (id) => sections.value.some((section) => section.id === id)
	const fromHash = parseHash().section
	const stored = Number.parseInt(window.localStorage.getItem(STORAGE_KEY) ?? '', 10)
	const first = [fromHash, stored, sections.value[0]?.id].find(visible)
	if (first === undefined) {
		loading.value = false
		return
	}
	sectionId.value = first
	window.localStorage.setItem(STORAGE_KEY, String(first))
	if (fromHash !== first) {
		window.history.replaceState(null, '', `#/${first}`)
	} else {
		pieceName.value = parseHash().piece
	}
	await loadPieces(first)
	window.addEventListener('hashchange', onHashChange)
})

onBeforeUnmount(() => window.removeEventListener('hashchange', onHashChange))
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

/* Tiles like the grid view of Files: the first page of the piece above its name. */
.pult-pieces {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
	gap: 16px;
}

.pult-pieces a {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 8px;
	border-radius: var(--border-radius-large, 10px);
}

.pult-pieces a:hover,
.pult-pieces a:focus-visible {
	background-color: var(--color-background-hover);
}

.pult-pieces__none {
	display: flex;
	align-items: center;
	justify-content: center;
	aspect-ratio: 210 / 297;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-dark);
	border-radius: var(--border-radius, 4px);
}

.pult-pieces__name {
	overflow: hidden;
	text-align: center;
	text-overflow: ellipsis;
	white-space: nowrap;
}

@media (max-width: 500px) {
	.pult-pieces {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}
</style>
