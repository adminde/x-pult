<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<article ref="article"
		class="piece"
		:class="{ 'piece--fullscreen': fullscreen }"
		@play.capture="pauseOthers">
		<PageHeader class="piece__header" :crumbs="crumbs ?? [{ name: sectionName, href: backHref }, { name: piece.name }]">
			<a v-if="selectedPdf"
				class="piece__open"
				:href="davUrl(selectedPdf.path)"
				target="_blank"
				rel="noopener"
				:aria-label="t('pult', 'Open PDF to print or download')"
				:title="t('pult', 'Open PDF to print or download')">
				<OpenInNew :size="20" />
			</a>
		</PageHeader>
		<!-- The path shows the name; the heading is for screen readers. -->
		<h2 class="hidden-visually">
			{{ piece.name }}
		</h2>

		<section class="piece__sheets" :aria-label="t('pult', 'Sheets')">
			<!-- A member with one sheet for the piece has nothing to choose. -->
			<div v-if="pdfs.length > 1" class="piece__tabs" role="tablist">
				<button v-for="file in pdfs"
					:key="file.fileId"
					role="tab"
					type="button"
					:aria-selected="file.fileId === selectedPdf?.fileId ? 'true' : 'false'"
					:class="{ 'piece__tab--active': file.fileId === selectedPdf?.fileId }"
					class="piece__tab"
					@click="selectedPdfId = file.fileId">
					{{ labelOf(file) }}
				</button>
			</div>
			<PdfViewer v-if="selectedPdf"
				ref="viewer"
				:url="davUrl(selectedPdf.path)"
				:bottom-inset="barHeight"
				:fullscreen="fullscreen"
				:bar="playedBar"
				:bar-count="barCount"
				:range="range"
				@play-bar="player.playBar($event)"
				@select="range = $event"
				@toggle-fullscreen="toggleFullscreen" />
			<p v-else class="piece__empty">
				{{ t('pult', 'No sheets for this piece.') }}
			</p>
		</section>

		<section v-if="videos.length > 0" class="piece__videos" :aria-label="t('pult', 'Videos')">
			<figure v-for="file in videos" :key="file.fileId" class="piece__video">
				<figcaption data-testid="video-label">
					{{ labelOf(file) }}
				</figcaption>
				<video :src="davUrl(file.path)"
					:aria-label="labelOf(file)"
					controls
					playsinline
					preload="metadata" />
			</figure>
		</section>

		<ul v-if="midis.length > 0" class="piece__downloads">
			<li v-for="file in midis" :key="file.fileId">
				<a :href="davUrl(file.path)" :download="file.name">
					{{ t('pult', '{label} (MIDI)', { label: labelOf(file) }) }}
				</a>
			</li>
		</ul>

		<!-- Last and sticky at the bottom: the player stays at the lower edge while the sheets
			scroll, and the piece is at least as high as the page, so that no space opens below
			the bar when the sheets are shorter than the screen. -->
		<div ref="bar" class="piece__bar">
			<MediaPlayer ref="player"
				:tracks="audios"
				:part="selectedPdf ? labelOf(selectedPdf) : ''"
				:range="range"
				@bar="playedBar = $event"
				@bar-count="barCount = $event"
				@move="viewer?.follow()" />
		</div>
	</article>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import MediaPlayer from './MediaPlayer.vue'
import PageHeader from './PageHeader.vue'
import PdfViewer from './PdfViewer.vue'
import { davUrl, labelOf } from '../files.js'

const props = defineProps({
	piece: { type: Object, required: true },
	sectionName: { type: String, required: true },
	backHref: { type: String, required: true },
	// The path above the sheets, where it is not the section and the piece.
	crumbs: { type: Array, default: null },
	// The sheet shown first, where it is not the first one.
	initialPdfId: { type: Number, default: null },
})

const pdfs = computed(() => props.piece.files.filter((file) => file.kind === 'pdf'))
const audios = computed(() => props.piece.files.filter((file) => file.kind === 'audio'))
const videos = computed(() => props.piece.files.filter((file) => file.kind === 'video'))
const midis = computed(() => props.piece.files.filter((file) => file.kind === 'midi'))

const selectedPdfId = ref(props.initialPdfId)
const selectedPdf = computed(() => pdfs.value.find((file) => file.fileId === selectedPdfId.value) ?? pdfs.value[0])

// The bar the recording is at and how many it has, so that the sheets can mark the one and
// know whether their bars are those of the recording.
const player = ref(null)
const viewer = ref(null)
const playedBar = ref(null)
const barCount = ref(0)

// The bars chosen in a sheet to be repeated, as the indexes of the first and the last one. They
// stay when another sheet or recording of the piece is chosen, unless the recording does not
// have them.
const range = ref(null)
watch(barCount, (count) => {
	if (range.value !== null && range.value.to >= count) {
		range.value = null
	}
})

const article = ref(null)
const bar = ref(null)
const barHeight = ref(0)
let barObserver = null

// Full screen shows the sheets, their tabs and the player bar on the whole screen. Where the
// browser cannot put a page into full screen, as Safari on the iPhone, the piece fills the
// window instead.
const fullscreen = ref(false)

async function toggleFullscreen() {
	if (fullscreen.value) {
		fullscreen.value = false
		if (document.fullscreenElement) {
			await document.exitFullscreen().catch(() => {})
		}
		return
	}
	fullscreen.value = true
	try {
		await article.value.requestFullscreen()
	} catch {
		// Nextcloud lays its header over whatever stands in its content. Only a popover gets
		// above it without being moved in the page, which would stop the recording.
		if (fullscreen.value && article.value?.showPopover) {
			article.value.popover = 'manual'
			article.value.showPopover()
		}
	}
}

watch(fullscreen, (on) => {
	if (!on) {
		article.value.popover = null
	}
})

function onFullscreenChange() {
	if (document.fullscreenElement === null) {
		fullscreen.value = false
	}
}

function onKeydown(event) {
	if (event.key === 'Escape' && fullscreen.value && document.fullscreenElement === null) {
		fullscreen.value = false
	}
}

onMounted(() => {
	barObserver = new ResizeObserver(() => {
		barHeight.value = bar.value.offsetHeight
	})
	barObserver.observe(bar.value)
	document.addEventListener('fullscreenchange', onFullscreenChange)
	window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
	barObserver?.disconnect()
	document.removeEventListener('fullscreenchange', onFullscreenChange)
	window.removeEventListener('keydown', onKeydown)
	if (document.fullscreenElement === article.value) {
		document.exitFullscreen().catch(() => {})
	}
})

// Two recordings at once are never what a member wants, so starting one stops the rest.
// The play event does not bubble, hence the capture listener on the whole piece.
function pauseOthers(event) {
	for (const element of document.querySelectorAll('.piece audio, .piece video')) {
		if (element !== event.target) {
			element.pause()
		}
	}
}
</script>

<style scoped>
.piece__tabs {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	margin-bottom: 12px;
}

.piece__tab {
	border-radius: var(--border-radius-element, 8px);
	padding: 6px 12px;
	background: var(--color-background-dark);
	border: none;
}

.piece__tab--active {
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
}

.piece__open {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 34px;
	height: 34px;
	border-radius: var(--border-radius-element, 8px);
	color: var(--color-main-text);
}

.piece__open:hover,
.piece__open:focus-visible {
	background-color: var(--color-background-hover);
}

.piece {
	display: flex;
	flex: 1 0 auto;
	flex-direction: column;
}

/* The bottom margin takes back the padding of the page, so that the bar ends at the edge. */
.piece__bar {
	position: sticky;
	bottom: 0;
	z-index: 2;
	margin: auto calc(-1 * var(--pult-padding-right, 0px)) calc(-1 * var(--pult-padding-bottom, 0px)) calc(-1 * var(--pult-padding-left, 0px));
	/* The same at both ends: the left one of the page only makes room for the button of the
	   navigation at its top. */
	padding: 8px var(--pult-padding-right, 8px);
	background: var(--color-main-background);
	border-top: 1px solid var(--color-border);
	box-shadow: 0 -2px 6px var(--color-box-shadow);
}

/* In full screen the piece is a column as high as the screen: tabs, sheets, player bar. */
.piece--fullscreen {
	--pult-padding-left: 12px;
	--pult-padding-right: 12px;
	--pult-padding-bottom: 0px;
	position: fixed;
	inset: 0;
	z-index: 10000;
	/* A popover would be as large as its content, with a frame around it. */
	box-sizing: border-box;
	width: 100%;
	height: 100%;
	margin: 0;
	border: none;
	color: inherit;
	display: flex;
	flex-direction: column;
	padding: 8px var(--pult-padding-right) 0 var(--pult-padding-left);
	overflow: hidden;
	background-color: var(--color-main-background);
}

.piece--fullscreen .piece__header,
.piece--fullscreen .piece__videos,
.piece--fullscreen .piece__downloads {
	display: none;
}

.piece--fullscreen .piece__sheets {
	flex: 1 1 auto;
	min-height: 0;
	margin-bottom: 0;
}

.piece--fullscreen .piece__bar {
	margin-top: 0;
}

.piece__videos {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
	gap: 16px;
	margin-top: 20px;
}

.piece__video {
	margin: 0;
}

.piece__video figcaption {
	font-weight: bold;
	margin-bottom: 4px;
}

.piece__video video {
	width: 100%;
}

.piece__downloads {
	margin-top: 16px;
}

/* The bar keeps this distance to what comes before it; above that its top margin takes up
   the rest of the page. */
.piece__sheets,
.piece__videos,
.piece__downloads {
	margin-bottom: 12px;
}

.piece__downloads a {
	text-decoration: underline;
}

.piece__empty {
	color: var(--color-text-maxcontrast);
}
</style>
