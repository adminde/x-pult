/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Locator, type Page, test } from '@playwright/test'
import { api, asUser, login } from './helpers'

// The tests change the stored settings; the hook puts back the readers and managers of
// dev/seed.py and no sound, and deletes the SoundFont they upload, also when a test fails.
test.describe.configure({ mode: 'serial' })

// The head of an SF2 file, all Pult checks of it.
const SOUNDFONT = { name: 'Test brass.sf2', mimeType: 'application/octet-stream', buffer: Buffer.from('RIFF\x04\x00\x00\x00sfbk', 'latin1') }

test.afterAll(async ({ browser }, testInfo) => {
	await asUser(browser, testInfo, 'admin', async (page) => {
		const seeded = { readGroups: ['members'], readUsers: [], manageGroups: [], manageUsers: ['manager'], sound: null }
		expect((await api(page, 'PUT', '/apps/pult/api/settings', seeded)).status).toBe(200)
		expect((await api(page, 'DELETE', '/apps/pult/api/soundfonts/Test%20brass')).status).toBe(200)
	})
})

async function clear(form: Locator): Promise<void> {
	for (const name of [/^Deselect /, /^Remove row /]) {
		const buttons = form.getByRole('button', { name })
		while (await buttons.count() > 0) {
			await buttons.first().click()
		}
	}
}

async function choose(page: Page, form: Locator, picker: string, search: string, option: string): Promise<void> {
	await form.getByRole('combobox', { name: picker }).fill(search)
	// NcSelect splits the label into the matched part and the rest, so the accessible name of
	// the option is not the plain label.
	await page.getByRole('option').filter({ hasText: option }).click()
}

test('admin sets readers, managers and sound, and finds them after a reload', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')
	await clear(form)

	// The admin is in none of these groups; the search still finds them.
	await choose(page, form, 'Groups and people who may read', 'members', 'members (group)')
	await choose(page, form, 'Groups and people who may manage', 'conductors', 'conductors (group)')
	await choose(page, form, 'Groups and people who may manage', 'member3', 'member3 (person)')

	await form.getByLabel('Upload SoundFont').setInputFiles(SOUNDFONT)
	await expect(form.getByTestId('soundfont-Test brass')).toContainText('Test brass.sf2')

	await form.getByLabel('Softer (dB)').fill('21')
	await form.getByLabel('Count-in dynamic').selectOption('mf')
	await form.getByRole('button', { name: 'Add transposition' }).click()
	await form.getByLabel('Instrument sound 1').fill('brass.trumpet')
	await form.getByLabel('Semitones 1').fill('-2')
	await form.getByRole('button', { name: 'Add sound', exact: true }).click()
	await form.getByLabel('Instrument sound 1').nth(1).fill('brass.tuba')
	await form.getByLabel('SoundFont 1').fill('Test brass')
	await form.getByLabel('Program 1').fill('34')
	await form.getByLabel('Swell 1').fill('0.5')

	await form.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()

	await page.reload()
	await expect(form.getByTestId('readers')).toContainText('members (group)')
	await expect(form.getByTestId('managers')).toContainText('conductors (group)')
	await expect(form.getByTestId('managers')).toContainText('member3 (person)')
	await expect(form.getByLabel('Softer (dB)')).toHaveValue('21')
	await expect(form.getByLabel('Count-in dynamic')).toHaveValue('mf')
	await expect(form.getByLabel('Semitones 1')).toHaveValue('-2')
	await expect(form.getByLabel('Instrument sound 1').nth(1)).toHaveValue('brass.tuba')
	await expect(form.getByLabel('Swell 1')).toHaveValue('0.5')
	await expect(form.getByTestId('soundfont-Test brass')).toBeVisible()
})

test('a SoundFont that a sound plays cannot be deleted, and only uploaded ones can be played', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')

	await form.getByRole('button', { name: 'Delete the SoundFont Test brass' }).click()
	await expect(page.getByText('The sound of brass.tuba plays Test brass, choose another SoundFont first', { exact: true })).toBeVisible()
	await expect(form.getByTestId('soundfont-Test brass')).toBeVisible()

	await form.getByLabel('SoundFont 1').fill('Not uploaded')
	await form.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByText('Upload the SoundFont Not uploaded first', { exact: true })).toBeVisible()

	await form.getByLabel('Upload SoundFont').setInputFiles({ name: 'Notes.sf2', mimeType: 'text/plain', buffer: Buffer.from('not a SoundFont') })
	await expect(page.getByText('The SoundFont must be an SF2 or SF3 file', { exact: true })).toBeVisible()
	await expect(form.getByTestId('soundfont-Notes')).toHaveCount(0)
})

test('a swell of 1 is refused with a message', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')

	await form.getByLabel('Swell 1').fill('1')
	await form.getByRole('button', { name: 'Save' }).click()

	// exact: the toast repeats its text, with "Error:" in front, for screen readers.
	await expect(page.getByText('Swell of brass.tuba must lie between 0 and 1', { exact: true })).toBeVisible()
})
