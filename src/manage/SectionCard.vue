<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<fieldset class="section-card" :data-testid="`section-${index + 1}`">
		<legend>{{ section.name || t('pult', 'New section') }}</legend>
		<div class="section-card__grid">
			<label>
				{{ t('pult', 'Name') }}
				<input v-model="section.name" type="text">
			</label>
			<div class="section-card__folder">
				<span>{{ t('pult', 'Folder') }}</span>
				<span class="section-card__folder-row">
					<span v-if="folder" class="section-card__path">{{ folder.path }}</span>
					<span v-else-if="section.fileId" class="section-card__missing">
						{{ t('pult', 'Not in your files') }}
					</span>
					<span v-else class="section-card__missing">{{ t('pult', 'No folder chosen') }}</span>
				<NcButton variant="secondary" @click="$emit('choose-folder')">
					{{ t('pult', 'Choose folder') }}
				</NcButton>
				</span>
			</div>
		</div>
		<NcNoteCard v-if="readers && readers.total === 0" type="warning">
			{{ t('pult', 'There are no readers yet. The admin chooses them in the settings of X-Pult.') }}
		</NcNoteCard>
		<NcNoteCard v-else-if="readers && readers.seeing === 0" type="warning" data-testid="no-readers">
			{{ t('pult', 'None of the readers can open this folder. Share it in Files with the people of the section.') }}
		</NcNoteCard>
		<p v-else-if="readers" class="section-card__hint" data-testid="readers-count">
			{{ n('pult', '%n of the readers can open this folder.', '%n of the readers can open this folder.', readers.seeing) }}
		</p>

		<NcSelect v-model="section.parts"
			:input-label="t('pult', 'Parts')"
			:options="parts"
			:multiple="true"
			:taggable="true"
			:close-on-select="false" />
		<p class="section-card__hint">
			{{ t('pult', 'Part names as in the file names, or patterns such as Trumpet*.') }}
		</p>

		<div class="section-card__kinds" role="group" :aria-label="t('pult', 'Files')">
			<!-- The last kind cannot be taken away: no kinds at all means the default kinds. -->
			<NcCheckboxRadioSwitch v-for="kind in KINDS"
				:key="kind.id"
				:model-value="files.includes(kind.id)"
				:disabled="files.length === 1 && files.includes(kind.id)"
				@update:model-value="toggle(kind.id, $event)">
				{{ kind.label }}
			</NcCheckboxRadioSwitch>
		</div>

		<NcSelect v-model="section.groups"
			:input-label="t('pult', 'Groups')"
			:options="groups"
			:multiple="true"
			:taggable="true"
			:close-on-select="false"
			:placeholder="t('pult', 'The groups that hold one of its parts')" />

		<NcCheckboxRadioSwitch :model-value="!section.flat" @update:model-value="section.flat = !$event">
			{{ t('pult', 'A folder per piece inside the section') }}
		</NcCheckboxRadioSwitch>

		<NcButton variant="tertiary" class="section-card__remove" @click="$emit('remove')">
			{{ t('pult', 'Remove section') }}
		</NcButton>
	</fieldset>
</template>

<script setup>
import { computed } from 'vue'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { DEFAULT_FILES, KINDS } from './kinds.js'

const props = defineProps({
	section: { type: Object, required: true },
	index: { type: Number, required: true },
	// The folder as the manager sees it, or null.
	folder: { type: Object, default: null },
	// { seeing, total } as the server counted it when the page was loaded or saved.
	readers: { type: Object, default: null },
	parts: { type: Array, required: true },
	groups: { type: Array, required: true },
})
defineEmits(['choose-folder', 'remove'])

// An empty list means the default kinds; the checkboxes show what the section gets.
const files = computed(() => props.section.files.length > 0 ? props.section.files : DEFAULT_FILES)

function toggle(kind, on) {
	const next = new Set(files.value)
	if (on) {
		next.add(kind)
	} else {
		next.delete(kind)
	}
	const chosen = KINDS.map((entry) => entry.id).filter((id) => next.has(id))
	// The default is kept as an empty list, so that a section follows the default of X-Satz.
	props.section.files = chosen.join() === DEFAULT_FILES.join() ? [] : chosen
}
</script>

<style scoped>
.section-card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	padding: 12px 16px;
	margin-bottom: 16px;
	display: flex;
	flex-direction: column;
	gap: 8px;
	max-width: 720px;
}

.section-card legend {
	font-weight: bold;
	padding: 0 4px;
}

.section-card__grid {
	display: flex;
	flex-wrap: wrap;
	gap: 12px 24px;
	align-items: end;
}

.section-card__grid label,
.section-card__folder {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.section-card__folder-row {
	display: flex;
	align-items: center;
	gap: 12px;
	min-height: var(--default-clickable-area, 34px);
}

.section-card__path {
	font-family: var(--font-face-monospace, monospace);
}

.section-card__missing,
.section-card__hint {
	color: var(--color-text-maxcontrast);
}

.section-card__kinds {
	display: flex;
	flex-wrap: wrap;
	gap: 0 16px;
}

.section-card__remove {
	align-self: flex-start;
}
</style>
