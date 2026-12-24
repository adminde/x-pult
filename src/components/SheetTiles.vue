<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- Tiles like the grid view of Files: the first page of a sheet above its name. -->
	<ul class="sheet-tiles">
		<li v-for="tile in tiles" :key="tile.key">
			<a :href="tile.href" :aria-label="tile.name" :data-testid="tile.testid">
				<PdfThumbnail v-if="tile.url" :url="tile.url" />
				<span v-else class="sheet-tiles__none">
					<FileMusicOutline :size="48" />
				</span>
				<span class="sheet-tiles__name">{{ tile.name }}</span>
			</a>
		</li>
	</ul>
</template>

<script setup>
import FileMusicOutline from 'vue-material-design-icons/FileMusicOutline.vue'
import PdfThumbnail from './PdfThumbnail.vue'

defineProps({
	// { key, name, href, url of the PDF or null, testid or undefined } each.
	tiles: { type: Array, required: true },
})
</script>

<style scoped>
.sheet-tiles {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
	gap: 16px;
}

.sheet-tiles a {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 8px;
	border-radius: var(--border-radius-large, 10px);
}

.sheet-tiles a:hover,
.sheet-tiles a:focus-visible {
	background-color: var(--color-background-hover);
}

.sheet-tiles__none {
	display: flex;
	align-items: center;
	justify-content: center;
	aspect-ratio: 210 / 297;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-dark);
	border-radius: var(--border-radius, 4px);
}

.sheet-tiles__name {
	overflow: hidden;
	text-align: center;
	text-overflow: ellipsis;
	white-space: nowrap;
}

@media (max-width: 500px) {
	.sheet-tiles {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}
</style>
