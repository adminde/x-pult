<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="frame" class="pdf-thumbnail" :class="{ 'pdf-thumbnail--wide': wide }" data-testid="pdf-thumbnail">
		<!-- The canvas goes into a box of its own, which Vue leaves empty, so that drawing does
			not take away the placeholder that Vue removes itself. -->
		<div ref="box" class="pdf-thumbnail__canvas" />
		<FileMusicOutline v-if="!drawn" class="pdf-thumbnail__placeholder" :size="48" />
	</div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import FileMusicOutline from 'vue-material-design-icons/FileMusicOutline.vue'
import { drawPage, openPdf } from '../pdf.js'

const props = defineProps({
	url: { type: String, required: true },
})

// The width of an upright page in CSS pixels; a page in landscape has twice the width.
const WIDTH = 200
// The least width such a page is drawn with, in pixels of the screen. pdf.js draws no line thinner
// than a pixel, so drawn at the size of a tile the lines of a staff run together into black bars.
// Drawn larger and shrunk they turn grey, as on paper seen from afar.
const DRAWN_WIDTH = 800

const frame = ref(null)
const box = ref(null)
const drawn = ref(false)
const wide = ref(false)

let observer = null
let task = null
let unmounted = false

// Shrinks a canvas by half at most, down to the width. A browser that shrinks by more at once
// skips pixels, and with them some lines of a staff.
function shrunk(canvas, width) {
	const smaller = document.createElement('canvas')
	smaller.width = Math.max(width, Math.ceil(canvas.width / 2))
	smaller.height = Math.round(canvas.height * smaller.width / canvas.width)
	smaller.getContext('2d').drawImage(canvas, 0, 0, smaller.width, smaller.height)
	// Phones have little memory for canvases and free it late, unless the canvas is empty.
	canvas.width = 0
	canvas.height = 0
	return smaller
}

// The first page is drawn by pdf.js in the browser instead of taken from Nextcloud's
// previews, because a server draws PDF previews only with an extra provider that the
// default installation does not enable. Only tiles in view load, and only the parts of
// the file the first page needs.
async function draw() {
	task = openPdf(props.url, { disableAutoFetch: true, disableStream: true })
	try {
		const doc = await task.promise
		const page = await doc.getPage(1)
		const paper = page.getViewport({ scale: 1 })
		// A page that is only a little wider than high fits an upright tile better.
		wide.value = paper.width > 1.2 * paper.height
		const fields = wide.value ? 2 : 1
		const ratio = window.devicePixelRatio || 1
		const width = Math.round(fields * WIDTH * ratio)
		let canvas = await drawPage(page, Math.max(fields * DRAWN_WIDTH, width) / ratio / paper.width)
		while (canvas.width > width) {
			canvas = shrunk(canvas, width)
		}
		if (!unmounted) {
			canvas.style.width = '100%'
			canvas.style.height = '100%'
			box.value.replaceChildren(canvas)
			drawn.value = true
		}
	} catch (error) {
		// The placeholder stays; the tile still opens the piece.
		console.warn('X-Pult: no preview for', props.url, error)
	} finally {
		task.destroy()
		task = null
	}
}

onMounted(() => {
	observer = new IntersectionObserver((entries) => {
		if (entries.some((entry) => entry.isIntersecting)) {
			observer.disconnect()
			draw()
		}
	}, { rootMargin: '200px' })
	observer.observe(frame.value)
})

onBeforeUnmount(() => {
	unmounted = true
	observer?.disconnect()
	task?.destroy()
})
</script>

<style scoped>
.pdf-thumbnail {
	display: flex;
	align-items: center;
	justify-content: center;
	aspect-ratio: 210 / 297;
	overflow: hidden;
	background: white;
	border-radius: var(--border-radius, 4px);
	box-shadow: 0 0 4px var(--color-box-shadow);
}

.pdf-thumbnail__placeholder {
	color: #767676;
}

.pdf-thumbnail__canvas {
	width: 100%;
	height: 100%;
}

/* A page in landscape, such as a full score. */
.pdf-thumbnail--wide {
	aspect-ratio: 297 / 210;
}

.pdf-thumbnail__canvas:empty {
	display: none;
}

.pdf-thumbnail__canvas :deep(canvas) {
	display: block;
	/* Paper of another shape than A4 shows whole. */
	object-fit: contain;
	object-position: top;
}
</style>
