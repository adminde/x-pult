<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="pult-admin">
		<NcSettingsSection :name="t('pult', 'X-Pult')"
			:description="t('pult', 'Who may open Pult and who manages its current folders, and how the practice files sound.')">
			<h3>{{ t('pult', 'Readers') }}</h3>
			<p class="pult-admin__hint">
				{{ t('pult', 'Nextcloud admins can always read. Each reader sees only the sections whose folders are shared with them.') }}
			</p>
			<PrincipalPicker v-model:groups="rights.readGroups"
				v-model:users="rights.readUsers"
				:labels="labels"
				:label="t('pult', 'Groups and people who may read')"
				data-testid="readers" />

			<h3>{{ t('pult', 'Managers') }}</h3>
			<p class="pult-admin__hint">
				{{ t('pult', 'Managers add the current folders they find in their own files and set up their sections in Pult. Each manager sees only the current folders shared with them. Managers can also read.') }}
			</p>
			<PrincipalPicker v-model:groups="rights.manageGroups"
				v-model:users="rights.manageUsers"
				:labels="labels"
				:label="t('pult', 'Groups and people who may manage')"
				data-testid="managers" />
			<p v-if="settings.legacySections > 0" class="pult-admin__hint" data-testid="legacy-sections">
				{{ n('pult', 'The section of the first version stays visible to the members and moves into the first current folder a manager adds.', 'The %n sections of the first version stay visible to the members and move into the first current folder a manager adds.', settings.legacySections) }}
			</p>
		</NcSettingsSection>

		<NcSettingsSection :name="t('pult', 'Sound')"
			:description="t('pult', 'How X-Satz makes the practice files of every current folder.')">
			<SoundFontList v-model="soundfonts" />
			<SoundSettings :sound="sound" :count-in="countIn" :soundfonts="soundfonts" />
		</NcSettingsSection>

		<div class="pult-admin__save">
			<NcButton variant="primary" :disabled="saving" @click="save">
				{{ t('pult', 'Save') }}
			</NcButton>
		</div>
	</div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { n, t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import PrincipalPicker from './settings/PrincipalPicker.vue'
import SoundFontList from './settings/SoundFontList.vue'
import SoundSettings from './settings/SoundSettings.vue'

const settings = loadState('pult', 'settings')
const labels = reactive(loadState('pult', 'labels'))

const rights = reactive({
	readGroups: [...settings.readGroups],
	readUsers: [...settings.readUsers],
	manageGroups: [...settings.manageGroups],
	manageUsers: [...settings.manageUsers],
})
const stored = settings.sound ?? {}
const sound = reactive({
	softer: stored.softer ?? null,
	reverb: stored.reverb ?? null,
	transpose: (stored.transpose ?? []).map((row) => ({ ...row })),
	sounds: (stored.sounds ?? []).map((row) => ({ ...row })),
	partSounds: (stored.partSounds ?? []).map((row) => ({ ...row })),
})
const soundfonts = ref(settings.soundfonts)
const countIn = reactive({ key: stored.countIn?.key ?? null, dynamic: stored.countIn?.dynamic ?? '' })
const saving = ref(false)

async function save() {
	saving.value = true
	try {
		await axios.put(generateUrl('/apps/pult/api/settings'), {
			...rights,
			sound: { ...sound, countIn: (countIn.key ?? '') === '' && countIn.dynamic === '' ? null : { ...countIn } },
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

/* Alone at the end of the page, away from the buttons that add rows, so that it is clear
   that it saves everything above. */
.pult-admin__save {
	padding: 0 30px 30px;
}
</style>
