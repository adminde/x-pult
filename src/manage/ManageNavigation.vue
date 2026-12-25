<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="manage-navigation">
		<NcAppNavigationItem :name="t('pult', 'Sections')" :href="backHref">
			<template #icon>
				<ArrowLeft :size="20" />
			</template>
		</NcAppNavigationItem>
		<template v-for="workspace in workspaces" :key="workspace.fileId">
			<NcAppNavigationCaption :name="workspace.name" :title="workspace.path" />
			<NcAppNavigationItem v-for="piece in overviews[workspace.fileId]?.pieces ?? []"
				:key="piece.id"
				:name="piece.name"
				:active="route.workspace === workspace.fileId && route.piece === piece.id"
				:href="`#/manage/${workspace.fileId}/piece/${piece.id}`">
				<template #counter>
					<NcLoadingIcon v-if="dotOf(workspace.fileId, piece) === 'busy'"
						:size="16"
						:name="stateText(workspace.fileId, piece)" />
					<span v-else
						class="manage-navigation__dot"
						:class="`manage-navigation__dot--${dotOf(workspace.fileId, piece)}`"
						:title="stateText(workspace.fileId, piece)"
						:data-testid="`dot-${piece.name}`"
						role="img"
						:aria-label="stateText(workspace.fileId, piece)" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('pult', 'New piece')" @click.prevent="emit('new-piece', workspace)">
				<template #icon>
					<Plus :size="20" />
				</template>
			</NcAppNavigationItem>
			<NcAppNavigationItem :name="t('pult', 'Settings')"
				:active="route.workspace === workspace.fileId && route.view === 'settings'"
				:href="`#/manage/${workspace.fileId}/settings`">
				<template #icon>
					<Cog :size="20" />
				</template>
			</NcAppNavigationItem>
		</template>
		<NcAppNavigationItem class="manage-navigation__add" :name="t('pult', 'Add folder')" @click.prevent="emit('add-folder')">
			<template #icon>
				<Plus :size="20" />
			</template>
		</NcAppNavigationItem>
	</div>
</template>

<script setup>
import { t } from '@nextcloud/l10n'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import { jobStateLabel, pieceDot, pieceStateLabel } from './jobs.js'
import { activeJobOf, lastJobOf, overviews } from './store.js'

defineProps({
	// The current folders of the manager: { fileId, name, path }.
	workspaces: { type: Array, required: true },
	// The parsed location: { workspace, view, piece }.
	route: { type: Object, required: true },
	backHref: { type: String, required: true },
})
const emit = defineEmits(['add-folder', 'new-piece'])

function dotOf(workspace, piece) {
	return pieceDot(piece, activeJobOf(workspace, piece.id), lastJobOf(workspace, piece.id))
}

function stateText(workspace, piece) {
	const active = activeJobOf(workspace, piece.id)
	if (active) {
		return jobStateLabel(active.state)
	}
	if (!piece.musicxml) {
		return t('pult', 'No MusicXML named {name}', { name: piece.name })
	}
	return lastJobOf(workspace, piece.id)?.state === 'failed' ? t('pult', 'The last job failed') : pieceStateLabel(piece.state)
}
</script>

<style scoped>
.manage-navigation__dot {
	display: inline-block;
	box-sizing: border-box;
	width: 10px;
	height: 10px;
	border-radius: 50%;
}

.manage-navigation__dot--ok {
	background: var(--color-primary-element);
}

.manage-navigation__dot--todo {
	border: 2px solid var(--color-text-maxcontrast);
}

.manage-navigation__dot--problem {
	background: var(--color-warning);
}

.manage-navigation__add {
	margin-top: 12px;
}
</style>
