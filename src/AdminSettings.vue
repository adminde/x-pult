<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcSettingsSection :name="t('pult', 'X-Pult')"
		:description="t('pult', 'Who may open Pult, and which folders are the sections of the band.')">
		<h3>{{ t('pult', 'Readers') }}</h3>
		<p class="pult-admin__hint">
			{{ t('pult', 'Nextcloud admins can always read. Each reader sees only the sections whose folders are shared with them.') }}
		</p>
		<NcSelect v-model="readers"
			class="pult-admin__readers"
			:input-label="t('pult', 'Groups and people who may read')"
			:options="options"
			:loading="searching"
			:filterable="false"
			:multiple="true"
			:close-on-select="false"
			label="label"
			data-testid="readers"
			@search="search" />

		<h3>{{ t('pult', 'Sections') }}</h3>
		<p class="pult-admin__hint">
			{{ t('pult', 'One folder per section. Its pieces are read from all files inside it, subfolders included.') }}
		</p>
		<ul class="pult-admin__sections" data-testid="sections">
			<li v-for="(section, index) in sections" :key="section.fileId">
				<span>{{ section.name }}</span>
				<NcButton variant="tertiary"
					:aria-label="t('pult', 'Remove {name}', { name: section.name })"
					@click="sections.splice(index, 1)">
					{{ t('pult', 'Remove') }}
				</NcButton>
			</li>
		</ul>
		<p v-if="sections.length === 0" class="pult-admin__hint">
			{{ t('pult', 'No sections yet.') }}
		</p>
		<div class="pult-admin__actions">
			<NcButton @click="addFolders">
				{{ t('pult', 'Add folder') }}
			</NcButton>
			<NcButton variant="primary" :disabled="saving" @click="save">
				{{ t('pult', 'Save') }}
			</NcButton>
		</div>
	</NcSettingsSection>
</template>

<script setup>
import { ref } from 'vue'
import axios from '@nextcloud/axios'
import { getFilePickerBuilder, showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'

const SHARE_TYPE_USER = 0
const SHARE_TYPE_GROUP = 1

const settings = loadState('pult', 'settings')
const labels = loadState('pult', 'labels')

function reader(type, id, label) {
	const kind = type === SHARE_TYPE_GROUP ? t('pult', 'group') : t('pult', 'person')
	return { key: `${type}:${id}`, type, id, label: `${label} (${kind})` }
}

const readers = ref([
	...settings.readGroups.map((id) => reader(SHARE_TYPE_GROUP, id, labels.groups[id] ?? id)),
	...settings.readUsers.map((id) => reader(SHARE_TYPE_USER, id, labels.users[id] ?? id)),
])
const sections = ref([...settings.sections])
const options = ref([])
const searching = ref(false)
const saving = ref(false)

// The sharees API is what the share dialog of Files uses, so it finds groups and people
// the same way and respects the instance's rules for who may be found.
async function search(query) {
	if (query.trim() === '') {
		options.value = []
		return
	}
	searching.value = true
	try {
		const response = await axios.get(generateOcsUrl('apps/files_sharing/api/v1/sharees'), {
			params: { search: query, itemType: 'file', perPage: 20, shareType: [SHARE_TYPE_USER, SHARE_TYPE_GROUP] },
		})
		const data = response.data.ocs.data
		options.value = [...data.exact.groups, ...data.groups, ...data.exact.users, ...data.users]
			.map((entry) => reader(entry.value.shareType, entry.value.shareWith, entry.label))
	} finally {
		searching.value = false
	}
}

async function addFolders() {
	let nodes
	try {
		// The picker shows only the buttons it is given; pickNodes() resolves with the
		// selection when one of them is pressed.
		nodes = await getFilePickerBuilder(t('pult', 'Choose section folders'))
			.setMimeTypeFilter(['httpd/unix-directory'])
			.allowDirectories()
			.setMultiSelect(true)
			.addButton({ label: t('pult', 'Add as sections'), variant: 'primary', callback: () => {} })
			.build()
			.pickNodes()
	} catch {
		// Closing the picker without a choice rejects the promise; nothing to do then.
		return
	}
	for (const node of nodes) {
		if (!sections.value.some((section) => section.fileId === node.fileid)) {
			sections.value.push({ fileId: node.fileid, name: node.basename })
		}
	}
}

async function save() {
	saving.value = true
	try {
		await axios.put(generateUrl('/apps/pult/api/settings'), {
			readGroups: readers.value.filter((r) => r.type === SHARE_TYPE_GROUP).map((r) => r.id),
			readUsers: readers.value.filter((r) => r.type === SHARE_TYPE_USER).map((r) => r.id),
			sections: sections.value,
		})
		showSuccess(t('pult', 'Settings saved'))
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'Settings could not be saved'))
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
.pult-admin__hint {
	color: var(--color-text-maxcontrast);
}

.pult-admin__readers {
	width: 100%;
	max-width: 600px;
}

.pult-admin__sections li {
	display: flex;
	align-items: center;
	gap: 8px;
	max-width: 600px;
	justify-content: space-between;
}

.pult-admin__actions {
	display: flex;
	gap: 8px;
	margin-top: 12px;
}
</style>
