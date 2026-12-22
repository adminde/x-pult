<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<details class="job" :data-testid="`job-${job.id}`">
		<summary>
			<span class="job__what">{{ actionLabel(job) }}<template v-if="pieceName"> · {{ pieceName }}</template></span>
			<span class="job__state" :class="`job__state--${job.state}`">{{ jobStateLabel(job.state) }}</span>
			<span v-if="job.finished" class="job__time">{{ new Date(job.finished * 1000).toLocaleString() }}</span>
			<span class="job__user">{{ job.user }}</span>
		</summary>
		<pre v-if="job.log" class="job__log">{{ job.log }}</pre>
		<template v-if="job.action === 'check' && job.result">
			<ul class="job__check">
				<li v-for="piece in job.result.pieces" :key="piece.folder">
					{{ piece.piece || baseName(piece.folder) }}:
					<template v-if="piece.problems.length === 0">
						{{ t('pult', 'in order') }}
					</template>
					<ul v-else>
						<li v-for="problem in piece.problems" :key="problem">
							{{ problem }}
						</li>
					</ul>
				</li>
			</ul>
			<template v-if="job.result.leftovers.length > 0">
				<p>{{ t('pult', 'Files in the sections that belong to no piece of this folder:') }}</p>
				<ul class="job__check">
					<li v-for="leftover in job.result.leftovers" :key="leftover.path">
						{{ leftover.section }}: {{ baseName(leftover.path) }}
						<template v-if="leftover.alike">
							{{ t('pult', '(written like {piece})', { piece: leftover.alike }) }}
						</template>
					</li>
				</ul>
			</template>
		</template>
		<NcButton v-if="job.mode === 'preview' && job.state === 'done' && !confirmed" variant="secondary" @click="emit('show-preview')">
			{{ t('pult', 'Show preview') }}
		</NcButton>
	</details>
</template>

<script setup>
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import { actionLabel, baseName, jobStateLabel } from './jobs.js'

defineProps({
	job: { type: Object, required: true },
	// Empty for a check of all pieces.
	pieceName: { type: String, default: '' },
	// Whether a run was started from this preview already.
	confirmed: { type: Boolean, default: false },
})
const emit = defineEmits(['show-preview'])
</script>

<style scoped>
.job {
	border-bottom: 1px solid var(--color-border);
	padding: 6px 0;
}

.job summary {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 16px;
	cursor: pointer;
}

.job__what {
	font-weight: bold;
}

.job__state--failed {
	color: var(--color-error-text);
}

.job__time,
.job__user {
	color: var(--color-text-maxcontrast);
}

.job__log {
	white-space: pre-wrap;
	font-family: var(--font-face-monospace, monospace);
	margin: 8px 0;
}
</style>
