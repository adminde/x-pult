<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="title"
		:open="true"
		size="normal"
		:buttons="buttons"
		data-testid="preview"
		@update:open="(open) => !open && emit('close')">
		<NcNoteCard v-if="problems.length > 0" type="error" :heading="t('pult', 'Problems')">
			<p>{{ t('pult', 'Nothing happens until they are solved. Solve them and start a new preview.') }}</p>
			<ul class="preview__list">
				<li v-for="problem in problems" :key="problem">
					{{ problem }}
				</li>
			</ul>
		</NcNoteCard>
		<NcNoteCard v-for="note in notes" :key="note" type="info">
			{{ note }}
		</NcNoteCard>
		<p v-if="groups.length === 0 && problems.length === 0">
			{{ t('pult', 'Nothing to do.') }}
		</p>
		<section v-for="group in groups" :key="group.name" class="preview__group">
			<h3>{{ group.name }}</h3>
			<ul class="preview__list">
				<li v-for="operation in group.operations" :key="operation.target">
					<span class="preview__status" :class="`preview__status--${operation.status || operation.action}`">{{ operationLabel(operation) }}</span>
					{{ operation.action === 'move' ? operation.target : baseName(operation.target) }}
				</li>
			</ul>
		</section>
	</NcDialog>
</template>

<script setup>
import { computed } from 'vue'
import { t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { baseName, operationLabel } from './jobs.js'

const props = defineProps({
	// A finished preview of a distribution or an archive.
	job: { type: Object, required: true },
	pieceName: { type: String, required: true },
	// The container runs, so the run can start.
	canConfirm: { type: Boolean, required: true },
})
const emit = defineEmits(['close', 'confirm'])

const result = computed(() => props.job.result ?? { operations: [], problems: [], notes: [] })
const problems = computed(() => result.value.problems ?? [])
const notes = computed(() => result.value.notes ?? [])

const title = computed(() => props.job.action === 'archive'
	? t('pult', 'Archive {piece}?', { piece: props.pieceName })
	: t('pult', 'Distribute {piece}?', { piece: props.pieceName }))

// Grouped by section in the order of the plan; the move of an archive has no section.
const groups = computed(() => {
	const byName = new Map()
	for (const operation of result.value.operations ?? []) {
		const name = operation.section || t('pult', 'Archive')
		if (!byName.has(name)) {
			byName.set(name, { name, operations: [] })
		}
		byName.get(name).operations.push(operation)
	}
	return [...byName.values()]
})

const buttons = computed(() => [
	{ label: t('pult', 'Cancel'), callback: () => emit('close') },
	{
		label: props.job.action === 'archive' ? t('pult', 'Archive now') : t('pult', 'Distribute now'),
		variant: 'primary',
		disabled: problems.value.length > 0 || !props.canConfirm,
		callback: () => emit('confirm'),
	},
])
</script>

<style scoped>
.preview__group h3 {
	margin: 12px 0 4px;
	font-size: 1em;
}

.preview__list {
	list-style: none;
	padding: 0;
}

.preview__list li {
	padding: 2px 0;
}

.preview__status {
	display: inline-block;
	min-width: 9em;
	color: var(--color-text-maxcontrast);
}

.preview__status--new,
.preview__status--replaced,
.preview__status--delete,
.preview__status--move {
	color: var(--color-main-text);
	font-weight: bold;
}
</style>
