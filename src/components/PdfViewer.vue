<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="container"
		class="pdf-viewer"
		:class="{ 'pdf-viewer--idle': idle }"
		data-testid="pdf-viewer"
		@pointermove="wake"
		@pointerdown.capture="wake">
		<NcLoadingIcon v-if="loading" :size="44" />
		<p v-else-if="failed" class="pdf-viewer__error">
			{{ t('pult', 'The PDF could not be shown.') }}
			<a :href="url" target="_blank" rel="noopener">{{ t('pult', 'Open it in a new tab') }}</a>
		</p>
		<!-- The controls float over the top of the sheets in two translucent islands instead of
			taking a row of their own, so the pages get that height. They stay at the top while
			wide pages scroll. -->
		<div v-else class="pdf-viewer__header">
			<div class="pdf-viewer__island">
				<NcButton v-if="turnable"
					variant="tertiary"
					:aria-label="mode === 'spread' ? t('pult', 'Previous pages') : t('pult', 'Previous page')"
					:disabled="!canGoBack"
					@click="turn(-1)">
					<template #icon>
						<ChevronLeft :size="24" />
					</template>
				</NcButton>
				<p class="pdf-viewer__count" data-testid="page-count">
					{{ countText }}
				</p>
				<NcButton v-if="turnable"
					variant="tertiary"
					:aria-label="mode === 'spread' ? t('pult', 'Next pages') : t('pult', 'Next page')"
					:disabled="!canGoOn"
					@click="turn(1)">
					<template #icon>
						<ChevronRight :size="24" />
					</template>
				</NcButton>
			</div>
			<div class="pdf-viewer__island">
				<!-- Minus and plus step through the levels, the select between them jumps to one.
					A phone has room only for the buttons and a short name of the level. -->
				<div v-if="!fullscreen" class="pdf-viewer__zoom" role="group" :aria-label="t('pult', 'Zoom')">
					<NcButton variant="tertiary"
						:aria-label="t('pult', 'Zoom out')"
						:disabled="zoomIndex === 0"
						@click="stepZoom(-1)">
						<template #icon>
							<MagnifyMinusOutline :size="20" />
						</template>
					</NcButton>
					<label class="pdf-viewer__zoom-choice">
						<span class="hidden-visually">{{ t('pult', 'Zoom') }}</span>
						<!-- The choice is set on the options, which Vue writes only when it changes;
							v-model would put it back whenever the islands fade and so move the
							highlight of an open select. -->
						<select data-testid="zoom"
							@change="zoom = ZOOMS[$event.target.selectedIndex]; $event.target.blur()">
							<option v-for="level in ZOOMS"
								:key="level"
								:value="level"
								:selected="level === zoom">
								{{ zoomName(level, false) }}
							</option>
						</select>
					</label>
					<span class="pdf-viewer__zoom-short" data-testid="zoom-short">{{ zoomName(zoom, true) }}</span>
					<NcButton variant="tertiary"
						:aria-label="t('pult', 'Zoom in')"
						:disabled="zoomIndex === ZOOMS.length - 1"
						@click="stepZoom(1)">
						<template #icon>
							<MagnifyPlusOutline :size="20" />
						</template>
					</NcButton>
				</div>
				<NcButton variant="tertiary"
					:aria-label="fullscreen ? t('pult', 'Exit full screen') : t('pult', 'Full screen')"
					@click="emit('toggle-fullscreen')">
					<template #icon>
						<FullscreenExit v-if="fullscreen" :size="24" />
						<Fullscreen v-else :size="24" />
					</template>
				</NcButton>
			</div>
		</div>
		<div class="pdf-viewer__stage" @pointerdown="swipeStart" @pointerup="swipeEnd">
			<div ref="pages"
				class="pdf-viewer__pages"
				:class="{
					'pdf-viewer__pages--fitted': mode !== 'scroll',
					'pdf-viewer__pages--spread': mode === 'spread',
					'pdf-viewer__pages--zoomed': mode === 'scroll' && zoom !== 'page' && zoom !== 'width',
					'pdf-viewer__pages--playable': pointed,
				}"
				@click="playBarAt"
				@pointermove="pointed = barUnder($event) !== undefined" />
			<!-- In full screen each half of the sheets turns the pages, like the edges of a book;
				the arrows show where. The class button-vue keeps Nextcloud's global button style,
				with its background and border, off these transparent halves. -->
			<template v-if="fullscreen && turnable">
				<button type="button"
					class="button-vue pdf-viewer__side pdf-viewer__side--previous"
					:aria-label="t('pult', 'Back')"
					:disabled="!canGoBack"
					@click="sideClick(-1)">
					<span class="pdf-viewer__side-arrow"><ChevronLeft :size="40" /></span>
				</button>
				<button type="button"
					class="button-vue pdf-viewer__side pdf-viewer__side--next"
					:aria-label="t('pult', 'Next')"
					:disabled="!canGoOn"
					@click="sideClick(1)">
					<span class="pdf-viewer__side-arrow"><ChevronRight :size="40" /></span>
				</button>
			</template>
		</div>
	</div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import Fullscreen from 'vue-material-design-icons/Fullscreen.vue'
import FullscreenExit from 'vue-material-design-icons/FullscreenExit.vue'
import MagnifyMinusOutline from 'vue-material-design-icons/MagnifyMinusOutline.vue'
import MagnifyPlusOutline from 'vue-material-design-icons/MagnifyPlusOutline.vue'
import { drawPage, openPdf } from '../pdf.js'
import { barAt, readPositions } from '../positions.js'

const props = defineProps({
	url: { type: String, required: true },
	// Height in CSS pixels at the bottom of the visible area that something covers, such as
	// the player bar; fitted pages have to fit above it.
	bottomInset: { type: Number, default: 0 },
	// The piece fills the screen; the pages are always fitted then and turned at the sides.
	fullscreen: { type: Boolean, default: false },
	// The index of the bar the recording is at, null if it is at none.
	bar: { type: Number, default: null },
	// How many bars the recording has, 0 for one that does not know its bars.
	barCount: { type: Number, default: 0 },
})

const emit = defineEmits(['toggle-fullscreen', 'play-bar'])

// Below this height a fitted page is too small to play from, so the pages stay one below
// the other at the full width instead, unless the piece fills the screen.
const MIN_PAGE_HEIGHT = 480
const GAP = 12
const SWIPE_DISTANCE = 60
// Room between the top of the view and a bar scrolled there, for the controls that float at
// the top.
const BAR_MARGIN = 72
// Each device keeps the zoom it was last given: a phone reads at the page width, a tablet
// on a music stand shows whole pages.
const ZOOM_KEY = 'pult.zoom'
// From small to large: the whole page, the page width, then shares of the page width.
const ZOOMS = ['page', 'width', '1.25', '1.5', '2', '3']
// Page turners for musicians are Bluetooth keyboards with two keys. Depending on their mode
// they send the arrows left and right, up and down, or page up and page down.
const TURN_KEYS = { ArrowRight: 1, ArrowDown: 1, PageDown: 1, ArrowLeft: -1, ArrowUp: -1, PageUp: -1 }
// The controls fade out after this long without a move of the pointer, so that only the
// sheets remain. Keys do not bring them back: a page turner turns without a look at them.
const IDLE_DELAY = 3000

const container = ref(null)
const pages = ref(null)
const loading = ref(true)
const failed = ref(false)
const pageCount = ref(0)
const zoom = ref(ZOOMS.includes(window.localStorage.getItem(ZOOM_KEY)) ? window.localStorage.getItem(ZOOM_KEY) : 'page')
// "spread": two pages side by side, turned two at a time; "single": one whole page, turned
// one at a time; "scroll": every page one below the other, at the width or zoomed.
const mode = ref('scroll')
// The first page shown; in a spread always odd, so page 1 opens like the front of a part.
const first = ref(1)

const zoomIndex = computed(() => ZOOMS.indexOf(zoom.value))

/**
 * The name of a zoom level: in full in the select, short where only it fits.
 *
 * @param {string} level one of ZOOMS
 * @param {boolean} short the short name
 * @return {string}
 */
function zoomName(level, short) {
	if (level === 'page') {
		return short ? t('pult', 'Page') : t('pult', 'Whole page')
	}
	if (level === 'width') {
		return short ? t('pult', 'Width') : t('pult', 'Page width')
	}
	return `${Math.round(Number(level) * 100)} %`
}

function stepZoom(direction) {
	const index = zoomIndex.value + direction
	if (index >= 0 && index < ZOOMS.length) {
		zoom.value = ZOOMS[index]
	}
}

const step = computed(() => mode.value === 'spread' ? 2 : 1)
const turnable = computed(() => mode.value !== 'scroll' && pageCount.value > 1)
const canGoBack = computed(() => first.value > 1)
const canGoOn = computed(() => first.value + step.value <= pageCount.value)

const countText = computed(() => {
	if (!turnable.value) {
		return n('pult', '%n page', '%n pages', pageCount.value)
	}
	return mode.value === 'spread' && first.value + 1 <= pageCount.value
		? t('pult', 'Pages {first} and {second} of {count}', { first: first.value, second: first.value + 1, count: pageCount.value })
		: t('pult', 'Page {first} of {count}', { first: first.value, count: pageCount.value })
})

let documentTask = null
let pdfDocument = null
let renderedKey = ''
// Each load and each render takes a number; work whose number is no longer the latest
// stops quietly, because switching PDFs, resizing or turning may start new work before the
// old one is done.
let loadNumber = 0
let renderNumber = 0
let resizeTimer = null
let observer = null
let swipe = null
let swipedAt = -Infinity
let idleTimer = null

// The pages as they are drawn, each with its number, its element and its size in points, and
// the layout they are drawn for.
let drawn = []
let drawnFor = { width: 0, fullscreen: false }
// The place of every bar on the sheet, and the one that is marked as being played.
const positions = shallowRef([])
let marked = null
// Whether the sheets turn along with the music. Who turns or scrolls away while it plays is
// reading something else and is left there, until the music gets there or jumps.
let following = true
const marker = document.createElement('div')
marker.className = 'pdf-viewer__marker'
marker.dataset.testid = 'played-bar'
marker.hidden = props.bar === null
// Whether the pointer is at a bar that a click plays.
const pointed = ref(false)

const idle = ref(false)

function wake() {
	idle.value = false
	window.clearTimeout(idleTimer)
	idleTimer = window.setTimeout(() => {
		idle.value = true
	}, IDLE_DELAY)
}

function scrollParentOf(element) {
	for (let node = element.parentElement; node !== null; node = node.parentElement) {
		const overflow = window.getComputedStyle(node).overflowY
		if (overflow === 'auto' || overflow === 'scroll') {
			return node
		}
	}
	return document.documentElement
}

/**
 * The height fitted pages may take: from where the pages begin, with the piece scrolled to
 * its top, down to the bar at the bottom. So a fitted page or spread shows whole together
 * with the path and the tabs, without scrolling.
 */
function availableHeight() {
	if (props.fullscreen) {
		return window.innerHeight - pages.value.getBoundingClientRect().top - props.bottomInset - GAP
	}
	const parent = scrollParentOf(container.value)
	const root = parent === document.documentElement
	const top = root ? 0 : parent.getBoundingClientRect().top
	const visible = root ? window.innerHeight : Math.min(parent.clientHeight, window.innerHeight - top)
	const offset = pages.value.getBoundingClientRect().top - top + parent.scrollTop
	return visible - offset - props.bottomInset - GAP
}

async function render() {
	const doc = pdfDocument
	if (doc === null || pages.value === null) {
		return
	}
	const width = pages.value.clientWidth
	if (width === 0) {
		return
	}
	const size = (await doc.getPage(1)).getViewport({ scale: 1 })
	const height = Math.floor(availableHeight())
	let next = 'scroll'
	if ((props.fullscreen || zoom.value === 'page') && (props.fullscreen || height >= MIN_PAGE_HEIGHT)) {
		const pageWidth = size.width * (height / size.height)
		next = doc.numPages >= 2 && 2 * pageWidth + GAP <= width ? 'spread' : 'single'
	}
	if (next === 'spread' && first.value % 2 === 0) {
		first.value -= 1
	}
	first.value = Math.min(Math.max(first.value, 1), doc.numPages)
	const factor = Number(zoom.value) || 1
	const key = `${next} ${width} ${height} ${first.value} ${factor}`
	if (key === renderedKey) {
		return
	}
	renderedKey = key
	drawnFor = { width, fullscreen: props.fullscreen }
	mode.value = next
	const numbers = next === 'scroll'
		? Array.from({ length: doc.numPages }, (_, index) => index + 1)
		: [first.value, first.value + 1].slice(0, step.value).filter((number) => number <= doc.numPages)
	const current = ++renderNumber
	const sheets = []
	try {
		for (const number of numbers) {
			const page = await doc.getPage(number)
			if (current !== renderNumber) {
				return
			}
			const unscaled = page.getViewport({ scale: 1 })
			const scale = {
				spread: height / unscaled.height,
				single: Math.min(height / unscaled.height, width / unscaled.width),
				scroll: width * factor / unscaled.width,
			}[next]
			const canvas = await drawPage(page, scale)
			canvas.setAttribute('aria-label', t('pult', 'Page {number}', { number }))
			const element = document.createElement('div')
			element.className = 'pdf-viewer__page'
			element.append(canvas)
			sheets.push({ number, element, width: unscaled.width, height: unscaled.height })
		}
	} catch (error) {
		if (current === renderNumber) {
			console.error('X-Pult: the PDF could not be drawn', error)
			failed.value = true
		}
		return
	}
	if (current === renderNumber) {
		drawn = sheets
		pages.value.replaceChildren(...sheets.map(({ element }) => element))
		placeMarker()
	}
}

/**
 * Draw the pages again after the room for them or the zoom has changed, and stay with the music
 * if the sheets follow it.
 */
async function redraw() {
	if (marked !== null && following) {
		first.value = marked.page
	}
	await render()
	// A sheet that nobody has played yet stays at its title.
	if (props.bar !== null && marked !== null && following) {
		showMarked()
	}
}

// The bars of the sheet that can be played. A sheet with more bars than the recording belongs to
// another version of the piece, whose bars are at other times.
const playable = computed(() => positions.value.every(({ index }) => index < props.barCount) ? positions.value : [])

/**
 * The bar under the pointer.
 *
 * @param {MouseEvent} event the event of the pointer
 * @return {import('../positions.js').Position|undefined}
 */
function barUnder(event) {
	const sheet = drawn.find(({ element }) => element.contains(event.target))
	if (sheet === undefined) {
		return undefined
	}
	const box = sheet.element.getBoundingClientRect()
	return barAt(
		playable.value,
		sheet.number,
		(event.clientX - box.left) / box.width * sheet.width,
		(event.clientY - box.top) / box.height * sheet.height,
	)
}

function playBarAt(event) {
	const bar = barUnder(event)
	if (bar !== undefined && !justSwiped()) {
		emit('play-bar', bar.index)
	}
}

/**
 * The outline that shows the bar being played. Bars of rest drawn as one stand under the first
 * of them, so it is the last one that begins at the bar or before it. Before the first bar it is
 * the one the music begins with.
 */
function markedPosition() {
	return playable.value.findLast(({ index }) => index <= props.bar) ?? playable.value[0] ?? null
}

// Moves the marker to the bar being played, and the sheets along with it.
function mark() {
	marker.hidden = props.bar === null
	const position = markedPosition()
	if (position === marked) {
		return
	}
	marked = position
	placeMarker()
	// Before the first bar there is nothing to follow yet, only a jump there leads to it.
	if (marked === null || props.bar === null) {
		return
	}
	if (following) {
		showMarked()
	} else {
		following = showsMarked()
	}
}

/**
 * Show the bar being played and follow the music from there, after it has started or jumped.
 */
async function follow() {
	following = true
	// The bar it jumped to arrives with the next update.
	await nextTick()
	if (marked !== null && following) {
		showMarked()
	}
}

defineExpose({ follow })

// Scrolling away stops the sheets from following, scrolling back lets them follow again. The
// browser also scrolls by itself when the layout changes, which says nothing about the reader.
function onScroll(event) {
	const settled = drawnFor.width === pages.value?.clientWidth && drawnFor.fullscreen === props.fullscreen
	if (mode.value === 'scroll' && marker.isConnected && settled && event.target.contains(pages.value)) {
		following = showsMarked()
	}
}

// The marker is measured in shares of the page, so that it fits at every size.
function placeMarker() {
	const sheet = drawn.find(({ number }) => number === marked?.page)
	if (sheet === undefined) {
		marker.remove()
		return
	}
	const share = (length, whole) => `${length / whole * 100}%`
	marker.style.left = share(marked.x, sheet.width)
	marker.style.top = share(marked.y, sheet.height)
	marker.style.width = share(marked.width, sheet.width)
	marker.style.height = share(marked.height, sheet.height)
	sheet.element.append(marker)
}

/**
 * How much of the marker is in view, in CSS pixels in both directions, with the corner of
 * the view that it is measured in.
 */
function markerInView() {
	const parent = scrollParentOf(container.value)
	const root = parent === document.documentElement
	const view = root ? { top: 0, bottom: window.innerHeight } : parent.getBoundingClientRect()
	const sides = pages.value.getBoundingClientRect()
	const bottom = Math.min(view.bottom, window.innerHeight) - props.bottomInset
	const box = marker.getBoundingClientRect()
	return {
		parent,
		top: view.top,
		left: sides.left,
		box,
		height: Math.min(box.bottom, bottom) - Math.max(box.top, view.top),
		width: Math.min(box.right, sides.right) - Math.max(box.left, sides.left),
		viewHeight: bottom - view.top,
		viewWidth: sides.width,
	}
}

// Whether the bar being played is in view, or its page where whole pages are shown.
function showsMarked() {
	if (mode.value !== 'scroll') {
		return marked !== null && firstPageFor(marked.page) === first.value
	}
	const { height, width } = markerInView()
	return height > 0 && width > 0
}

// In a spread the pages are turned two at a time, so an even page stands on the right.
function firstPageFor(page) {
	return mode.value === 'spread' && page % 2 === 0 ? page - 1 : page
}

/**
 * Turn or scroll to the marked bar, unless it is in view.
 */
function showMarked() {
	if (mode.value !== 'scroll') {
		first.value = firstPageFor(marked.page)
		render()
		return
	}
	if (!marker.isConnected) {
		return
	}
	const { parent, top, left, box, height, width, viewHeight, viewWidth } = markerInView()
	// Of a bar larger than the view, such as one of a zoomed score, half a view is enough.
	if (height < Math.min(box.height, viewHeight / 2) - 1) {
		parent.scrollTop += box.top - top - BAR_MARGIN
	}
	if (width < Math.min(box.width, viewWidth / 2) - 1) {
		pages.value.scrollLeft += box.left - left - GAP
	}
}

/**
 * Show the next or the previous pages: turn them where pages are fitted, else scroll the
 * start of the next or the previous page to the top.
 *
 * @param {number} direction 1 for on, -1 for back
 */
function turn(direction) {
	if (mode.value === 'scroll') {
		jump(direction)
		return
	}
	const target = first.value + direction * step.value
	if (target < 1 || target > pageCount.value) {
		return
	}
	first.value = target
	following = showsMarked()
	render()
}

function jump(direction) {
	const sheets = [...pages.value.children]
	if (sheets.length === 0) {
		return
	}
	const parent = scrollParentOf(pages.value)
	const root = parent === document.documentElement
	const top = root ? 0 : parent.getBoundingClientRect().top
	// The page being read is the last one that begins in the upper third of the view.
	const line = top + (root ? window.innerHeight : parent.clientHeight) / 3
	let index = 0
	sheets.forEach((sheet, number) => {
		if (sheet.getBoundingClientRect().top <= line) {
			index = number
		}
	})
	// Back goes to the start of the page being read first, if that start is out of view.
	const target = direction > 0
		? sheets[index + 1]
		: sheets[sheets[index].getBoundingClientRect().top < top - 8 ? index : index - 1]
	target?.scrollIntoView({ block: 'start' })
}

function onKeydown(event) {
	if (loading.value || failed.value || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
		return
	}
	// Keys typed into a field, a select or a player belong to that element.
	const target = event.target
	if (target instanceof HTMLElement && (target.isContentEditable || target.closest('input, select, textarea, audio, video'))) {
		return
	}
	const direction = TURN_KEYS[event.key]
	if (direction !== undefined) {
		event.preventDefault()
		turn(direction)
	}
}

function swipeStart(event) {
	swipe = event.pointerType === 'mouse' || mode.value === 'scroll' ? null : { x: event.clientX, y: event.clientY }
}

function swipeEnd(event) {
	if (swipe === null) {
		return
	}
	const dx = event.clientX - swipe.x
	const dy = event.clientY - swipe.y
	swipe = null
	if (Math.abs(dx) >= SWIPE_DISTANCE && Math.abs(dx) > Math.abs(dy)) {
		swipedAt = performance.now()
		turn(dx < 0 ? 1 : -1)
	}
}

// A swipe also clicks what it started and ended on. That click neither turns the pages a
// second time nor plays a bar.
function justSwiped() {
	return performance.now() - swipedAt <= 500
}

function sideClick(direction) {
	if (!justSwiped()) {
		turn(direction)
	}
}

async function load() {
	const current = ++loadNumber
	loading.value = true
	failed.value = false
	renderedKey = ''
	first.value = 1
	renderNumber++
	positions.value = []
	marked = null
	drawn = []
	pages.value?.replaceChildren()
	const previous = documentTask
	pdfDocument = null
	previous?.destroy()
	const task = openPdf(props.url)
	documentTask = task
	try {
		const doc = await task.promise
		if (current !== loadNumber) {
			return
		}
		const found = await readPositions(doc)
		if (current !== loadNumber) {
			return
		}
		pdfDocument = doc
		pageCount.value = doc.numPages
		positions.value = found
		// Another sheet of the piece opens where the recording is.
		marked = markedPosition()
		first.value = props.bar === null ? 1 : marked?.page ?? 1
		following = marked === null || marked.page === first.value
	} catch (error) {
		if (current === loadNumber) {
			console.error('X-Pult: the PDF could not be loaded', error)
			failed.value = true
			loading.value = false
		}
		return
	}
	loading.value = false
	await render()
	if (current === loadNumber && props.bar !== null && marked !== null && following) {
		showMarked()
	}
}

function scheduleRender() {
	window.clearTimeout(resizeTimer)
	resizeTimer = window.setTimeout(redraw, 200)
}

watch(() => props.url, load)
watch(() => props.bottomInset, scheduleRender)
watch(() => props.fullscreen, async () => {
	await nextTick()
	scheduleRender()
})
watch(zoom, (value) => {
	window.localStorage.setItem(ZOOM_KEY, value)
	redraw()
})
watch([() => props.bar, playable], mark)

onMounted(() => {
	load()
	observer = new ResizeObserver(scheduleRender)
	observer.observe(container.value)
	// The visible height changes with the window, not with the viewer itself.
	window.addEventListener('resize', scheduleRender)
	window.addEventListener('keydown', onKeydown)
	// Scroll events do not bubble, and the element that scrolls lies outside the viewer.
	document.addEventListener('scroll', onScroll, { capture: true, passive: true })
	wake()
})

onBeforeUnmount(() => {
	observer?.disconnect()
	window.removeEventListener('resize', scheduleRender)
	window.removeEventListener('keydown', onKeydown)
	document.removeEventListener('scroll', onScroll, { capture: true })
	window.clearTimeout(resizeTimer)
	window.clearTimeout(idleTimer)
	loadNumber++
	renderNumber++
	documentTask?.destroy()
})
</script>

<style scoped>
.pdf-viewer__header {
	position: sticky;
	top: 4px;
	z-index: 2;
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 8px;
	height: var(--pult-island-height);
	/* Takes no height: the pages begin where the islands float. */
	margin-bottom: calc(-1 * var(--pult-island-height));
	padding: 4px 4px 0;
	pointer-events: none;
	--pult-island-height: calc(var(--default-clickable-area, 44px) + 8px);
}

.pdf-viewer__island {
	display: flex;
	align-items: center;
	gap: 2px;
	min-width: 0;
	padding: 2px;
	border-radius: calc(var(--default-clickable-area, 44px) / 2 + 2px);
	background-color: color-mix(in srgb, var(--color-main-background) 75%, transparent);
	backdrop-filter: blur(6px);
	box-shadow: 0 0 6px var(--color-box-shadow);
	pointer-events: auto;
}


.pdf-viewer__zoom {
	display: flex;
	align-items: center;
	gap: 2px;
}

.pdf-viewer__zoom-short {
	display: none;
	min-width: 3.5em;
	text-align: center;
	white-space: nowrap;
}

/* The quiet grey of the selects in the player bar. */
/* Looks like the tertiary buttons beside it: no fill of its own on the translucent island,
   only the hover background of a button. */
.pdf-viewer__zoom select {
	min-height: var(--default-clickable-area, 44px);
	margin: 0;
	border: none;
	border-radius: calc(var(--default-clickable-area, 44px) / 2);
	background-color: transparent;
	color: var(--color-main-text);
	cursor: pointer;
}

.pdf-viewer__zoom select:hover {
	background-color: var(--color-background-hover);
}

.pdf-viewer__zoom select:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.pdf-viewer__stage {
	position: relative;
}

.pdf-viewer__pages {
	display: flex;
	flex-direction: column;
	gap: 12px;
	width: 100%;
}

.pdf-viewer__pages--fitted {
	align-items: center;
	/* Horizontal swipes turn the pages; vertical ones still scroll. */
	touch-action: pan-y;
}

.pdf-viewer__pages--spread {
	flex-direction: row;
	justify-content: center;
}

/* Zoomed pages are wider than the screen and scroll sideways on their own. */
.pdf-viewer__pages--zoomed {
	align-items: flex-start;
	overflow-x: auto;
}

.pdf-viewer__side {
	position: absolute;
	top: 0;
	bottom: 0;
	display: flex;
	align-items: center;
	width: 50%;
	margin: 0;
	padding: 0 8px;
	border: none;
	background: transparent;
	color: inherit;
	cursor: pointer;
}

.pdf-viewer__side--previous {
	left: 0;
	justify-content: flex-start;
}

.pdf-viewer__side--next {
	right: 0;
	justify-content: flex-end;
}

.pdf-viewer__side:disabled {
	cursor: default;
}

/* Nextcloud gives every span the default cursor; the spans of the arrow take the hand of
   their button instead, since one points right at them. */
.pdf-viewer__side-arrow,
.pdf-viewer__side :deep(.material-design-icon) {
	cursor: inherit;
}

.pdf-viewer__side-arrow {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 64px;
	height: 64px;
	border-radius: 50%;
	color: white;
	background-color: rgba(0, 0, 0, 0.35);
	opacity: 0.7;
}

.pdf-viewer__side:hover .pdf-viewer__side-arrow,
.pdf-viewer__side:focus-visible .pdf-viewer__side-arrow {
	opacity: 1;
}

.pdf-viewer__side:disabled .pdf-viewer__side-arrow {
	visibility: hidden;
}

.pdf-viewer__island,
.pdf-viewer__side-arrow {
	transition: opacity 0.4s;
}

/* An island stays while the pointer rests on it or one of its controls has the focus. The
   halves of the sheets keep turning the pages while their arrows are hidden. */
.pdf-viewer--idle .pdf-viewer__island:not(:hover, :focus-within),
.pdf-viewer--idle .pdf-viewer__side:not(:focus-visible) .pdf-viewer__side-arrow {
	opacity: 0;
	pointer-events: none;
}

@media (prefers-reduced-motion: reduce) {
	.pdf-viewer__island,
	.pdf-viewer__side-arrow {
		transition: none;
	}
}

/* As wide as its page also where the pages are stretched to the full width, because the
   marker is placed in shares of it. */
.pdf-viewer__pages :deep(.pdf-viewer__page) {
	position: relative;
	flex: none;
	width: fit-content;
}

/* Nextcloud gives every element the default cursor, so the hand is set on the pages themselves
   and not only around them. */
.pdf-viewer__pages--playable :deep(*) {
	cursor: pointer;
}

/* Laid over the bar like a highlighter: the notes under it stay black. It stands out a little
   above and below the staff. Before the first bar it is hidden but keeps its place, so that
   the sheets find where the music begins. */
.pdf-viewer__pages :deep(.pdf-viewer__marker) {
	position: absolute;
	border-radius: 3px;
	outline: 3px solid;
	outline-color: color-mix(in srgb, var(--color-primary-element) 25%, white);
	background-color: color-mix(in srgb, var(--color-primary-element) 25%, white);
	mix-blend-mode: multiply;
	pointer-events: none;
}

.pdf-viewer__pages :deep(.pdf-viewer__marker[hidden]) {
	display: block;
	visibility: hidden;
}

.pdf-viewer__pages :deep(canvas) {
	display: block;
	box-shadow: 0 0 4px var(--color-box-shadow);
	background: white;
}

.pdf-viewer__count {
	margin: 0;
	padding: 0 8px;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
}

@media (max-width: 600px) {
	.pdf-viewer__zoom-choice {
		display: none;
	}

	.pdf-viewer__zoom-short {
		display: inline;
	}
}

.pdf-viewer__error a {
	text-decoration: underline;
}
</style>
