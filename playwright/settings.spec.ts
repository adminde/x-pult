/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Locator, type Page, test } from '@playwright/test'
import { login } from './helpers'

// The tests change the stored settings and end with readers and managers as dev/seed.py
// writes them.
test.describe.configure({ mode: 'serial' })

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

	await form.getByLabel('Softer (dB)').fill('21')
	await form.getByLabel('Count-in dynamic').selectOption('mf')
	await form.getByRole('button', { name: 'Add transposition' }).click()
	await form.getByLabel('Instrument sound 1').fill('brass.trumpet')
	await form.getByLabel('Semitones 1').fill('-2')
	await form.getByRole('button', { name: 'Add sound', exact: true }).click()
	await form.getByLabel('Instrument sound 1').nth(1).fill('brass.tuba')
	await form.getByLabel('SoundFont 1').fill('Sonatina')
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
})

test('a swell of 1 is refused with a message', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')

	await form.getByLabel('Swell 1').fill('1')
	await form.getByRole('button', { name: 'Save' }).click()

	await expect(page.getByText('Swell of brass.tuba must lie between 0 and 1')).toBeVisible()
})

test('the admin page ends with the readers and managers of the seed and no sound', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')
	await clear(form)
	await form.getByLabel('Softer (dB)').fill('')
	await form.getByLabel('Count-in dynamic').selectOption('')
	await choose(page, form, 'Groups and people who may read', 'members', 'members (group)')
	await choose(page, form, 'Groups and people who may manage', 'manager', 'manager (person)')

	await form.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()
})
