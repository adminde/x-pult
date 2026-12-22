<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcSelect v-model="chosen"
		class="principal-picker"
		:input-label="label"
		:options="options"
		:loading="searching"
		:filterable="false"
		:multiple="true"
		:close-on-select="false"
		label="label"
		@search="search" />
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcSelect from '@nextcloud/vue/components/NcSelect'

const props = defineProps({
	label: { type: String, required: true },
	// Ids of the chosen groups and people, and their display names for the chips.
	groups: { type: Array, required: true },
	users: { type: Array, required: true },
	labels: { type: Object, required: true },
})
const emit = defineEmits(['update:groups', 'update:users'])

// vue-select tells options apart by their id, and a group and a person may share one, such
// as the group and the user admin. So the id carries the type, and the principal is apart.
function option(type, principal, name) {
	const kind = type === 'group' ? t('pult', 'group') : t('pult', 'person')
	return { id: `${type}:${principal}`, type, principal, label: `${name} (${kind})` }
}

const chosen = computed({
	get: () => [
		...props.groups.map((id) => option('group', id, props.labels.groups[id] ?? id)),
		...props.users.map((id) => option('user', id, props.labels.users[id] ?? id)),
	],
	set: (value) => {
		emit('update:groups', value.filter((entry) => entry.type === 'group').map((entry) => entry.principal))
		emit('update:users', value.filter((entry) => entry.type === 'user').map((entry) => entry.principal))
		for (const entry of value) {
			props.labels[entry.type === 'group' ? 'groups' : 'users'][entry.principal] ??= entry.label.replace(/ \([^)]*\)$/, '')
		}
	},
})
const options = ref([])
const searching = ref(false)

// An admin-only route that lists every group and person of the instance. The sharees API
// of the share dialog would only find whom the admin may share with.
async function search(query) {
	if (query.trim() === '') {
		options.value = []
		return
	}
	searching.value = true
	try {
		const response = await axios.get(generateUrl('/apps/pult/api/settings/principals'), { params: { search: query } })
		options.value = response.data.principals.map((entry) => option(entry.type, entry.id, entry.label))
	} finally {
		searching.value = false
	}
}
</script>

<style scoped>
.principal-picker {
	width: 100%;
	max-width: 600px;
}
</style>
