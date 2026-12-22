/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test'
import { login } from './helpers'

// The test changes the stored settings and ends with the state dev/seed.py writes.
test.describe.configure({ mode: 'serial' })

test('admin picks readers and section folders, and they survive a reload', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('settings/admin/pult')
	const form = page.locator('#pult_admin_root')

	// Start from an empty form so the test does not depend on earlier runs.
	const remove = form.getByRole('button', { name: /^Remove / })
	while (await remove.count() > 0) {
		await remove.first().click()
	}
	const deselect = form.getByRole('button', { name: /^Deselect / })
	while (await deselect.count() > 0) {
		await deselect.first().click()
	}

	await form.getByRole('combobox', { name: 'Groups and people who may read' }).fill('members')
	await page.getByRole('option', { name: 'members (group)' }).click()

	await form.getByRole('button', { name: 'Add folder' }).click()
	const picker = page.getByRole('dialog', { name: 'Choose section folders' })
	await picker.getByRole('cell', { name: 'Sections', exact: true }).click()
	for (const name of ['Trumpet 1', 'Percussion', 'Conductor', 'Flutes']) {
		await picker.getByRole('checkbox', { name: `Select the row for ${name}` }).check({ force: true })
	}
	await picker.getByRole('button', { name: 'Add as sections' }).click()
	await expect(form.getByTestId('sections')).toContainText('Trumpet 1')

	await form.getByRole('button', { name: 'Save' }).click()
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()

	await page.reload()
	await expect(form.getByTestId('sections').getByRole('listitem')).toHaveText([/Trumpet 1/, /Percussion/, /Conductor/, /Flutes/])
	await expect(form.getByTestId('readers')).toContainText('members (group)')
})
