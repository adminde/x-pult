<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- The path sits beside the navigation toggle in the size of the path in Files, so the
		sheets below get the height a large heading would take. -->
	<div class="page-header">
		<nav :aria-label="t('pult', 'Path')">
			<ol class="page-header__crumbs">
				<li v-for="(crumb, index) in crumbs" :key="index" class="page-header__crumb">
					<ChevronRight v-if="index > 0" class="page-header__separator" :size="20" />
					<a v-if="crumb.href" :href="crumb.href" class="page-header__link">{{ crumb.name }}</a>
					<span v-else class="page-header__current" aria-current="page">{{ crumb.name }}</span>
				</li>
			</ol>
		</nav>
		<slot />
	</div>
</template>

<script setup>
import { t } from '@nextcloud/l10n'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'

defineProps({
	// The way to the page: { name, href } each, the last one without href.
	crumbs: { type: Array, required: true },
})
</script>

<style scoped>
.page-header {
	display: flex;
	align-items: center;
	gap: 4px;
	min-height: var(--default-clickable-area, 44px);
	margin-bottom: 8px;
	/* Beside the navigation toggle, also where the page has a narrower padding. */
	padding-inline-start: calc(52px - var(--pult-padding-left, 52px));
}

.page-header__crumbs {
	display: flex;
	align-items: center;
	min-width: 0;
}

.page-header__crumb {
	display: flex;
	align-items: center;
	min-width: 0;
}

.page-header__separator {
	flex: none;
	color: var(--color-text-maxcontrast);
}

.page-header__link,
.page-header__current {
	overflow: hidden;
	padding: 0 8px;
	line-height: var(--default-clickable-area, 44px);
	text-overflow: ellipsis;
	white-space: nowrap;
	border-radius: var(--border-radius-element, 8px);
}

.page-header__crumb:first-child .page-header__link,
.page-header__crumb:first-child .page-header__current {
	padding-inline-start: 4px;
}

.page-header__link:hover,
.page-header__link:focus-visible {
	background-color: var(--color-background-hover);
}

.page-header__current {
	font-weight: bold;
}
</style>
