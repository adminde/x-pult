<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="row-table">
		<table v-if="rows.length > 0">
			<thead>
				<tr>
					<th v-for="column in columns" :key="column.key" scope="col">
						{{ column.label }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{ t('pult', 'Actions') }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="(row, index) in rows" :key="index">
					<td v-for="column in columns" :key="column.key">
						<input v-if="column.type === 'number'"
							v-model.number="row[column.key]"
							type="number"
							:step="column.step ?? 1"
							:min="column.min"
							:max="column.max"
							:aria-label="`${column.label} ${index + 1}`">
						<input v-else
							v-model="row[column.key]"
							type="text"
							:list="column.options ? `${id}-${column.key}` : undefined"
							:style="column.width ? { width: column.width } : undefined"
							:placeholder="column.placeholder"
							:aria-label="`${column.label} ${index + 1}`">
					</td>
					<td>
						<NcButton variant="tertiary"
							:aria-label="t('pult', 'Remove row {number} of {table}', { number: index + 1, table: name })"
							@click="rows.splice(index, 1)">
							<template #icon>
								<Close :size="20" />
							</template>
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
		<template v-for="column in columns" :key="column.key">
			<datalist v-if="column.options" :id="`${id}-${column.key}`">
				<option v-for="option in column.options" :key="option" :value="option" />
			</datalist>
		</template>
		<NcButton variant="secondary" @click="rows.push(blank())">
			<template #icon>
				<Plus :size="20" />
			</template>
			{{ addLabel }}
		</NcButton>
	</div>
</template>

<script setup>
import { useId } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import Close from 'vue-material-design-icons/Close.vue'
import Plus from 'vue-material-design-icons/Plus.vue'

// A table of rows the admin or manager adds and removes, such as the transpositions. The
// rows are edited in place; the page saves them all with its one Save button.
const props = defineProps({
	rows: { type: Array, required: true },
	// { key, label, type: 'text' | 'number', step, min, max, placeholder, width, options },
	// options being the values a text column suggests
	columns: { type: Array, required: true },
	name: { type: String, required: true },
	addLabel: { type: String, required: true },
})

const id = useId()

function blank() {
	return Object.fromEntries(props.columns.map((column) => [column.key, column.type === 'number' ? null : '']))
}
</script>

<style scoped>
.row-table table {
	border-collapse: collapse;
	margin-bottom: 8px;
}

.row-table th {
	text-align: start;
	font-weight: normal;
	color: var(--color-text-maxcontrast);
	padding: 0 4px;
}

.row-table td {
	padding: 2px 4px;
}

.row-table input[type="number"] {
	width: 7em;
}
</style>
