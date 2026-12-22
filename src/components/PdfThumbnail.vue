<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="frame" class="pdf-thumbnail" data-testid="pdf-thumbnail">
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

// The width of a tile in CSS pixels; the canvas is drawn for it and scaled down by CSS.
const WIDTH = 200

const frame = ref(null)
const box = ref(null)
const drawn = ref(false)

let observer = null
let task = null
let unmounted = false

// The first page is drawn by pdf.js in the browser instead of taken from Nextcloud's
// previews, because a server draws PDF previews only with an extra provider that the
// default installation does not enable. Only tiles in view load, and only the parts of
// the file the first page needs.
async function draw() {
	task = openPdf(props.url, { disableAutoFetch: true, disableStream: true })
	try {
		const doc = await task.promise
		const page = await doc.getPage(1)
		const canvas = await drawPage(page, WIDTH / page.getViewport({ scale: 1 }).width)
		if (!unmounted) {
			canvas.style.width = '100%'
			canvas.style.height = 'auto'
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
	align-self: flex-start;
	width: 100%;
}

.pdf-thumbnail__canvas:empty {
	display: none;
}

.pdf-thumbnail__canvas :deep(canvas) {
	display: block;
}
</style>
