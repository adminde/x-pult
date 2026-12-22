/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { login } from './helpers'

// OC is a global Nextcloud injects into every page; it has no TypeScript declaration.
declare const OC: { generateUrl: (path: string) => string, requestToken: string }

// The tests change the settings of the current folder Sections and end with them as
// dev/seed.py writes them.
test.describe.configure({ mode: 'serial' })

async function openSections(page: Page): Promise<void> {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	await page.getByRole('link', { name: 'Sections', exact: true }).click()
	await expect(page.getByTestId('section-1')).toBeVisible()
}

async function save(page: Page): Promise<void> {
	await page.getByRole('button', { name: 'Save', exact: true }).click()
}

test('a member has no management', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')
	await expect(page.getByRole('link', { name: 'Trumpet 1' })).toBeVisible()
	await expect(page.getByText('Management')).toHaveCount(0)
	const status = await page.evaluate(async () => (await fetch(OC.generateUrl('/apps/pult/api/workspaces'), {
		headers: { requesttoken: OC.requestToken },
	})).status)
	expect(status).toBe(403)
})

test('the manager sees which section folders the readers can open', async ({ page }) => {
	await openSections(page)
	const trumpet = page.getByRole('group', { name: 'Trumpet 1' })
	await expect(trumpet.getByTestId('readers-count')).toHaveText('1 of the readers can open this folder.')
	await expect(trumpet).toContainText('/Sections/Trumpet 1')
	// Nobody but the admin and the manager sees the flutes.
	await expect(page.getByRole('group', { name: 'Flutes' }).getByTestId('no-readers')).toBeVisible()
})

test('the manager saves the settings of a current folder and finds them after a reload', async ({ page }) => {
	await openSections(page)
	const trumpet = page.getByTestId('section-1')
	await trumpet.getByRole('combobox', { name: 'Parts' }).fill('Trumpet*')
	await trumpet.getByRole('combobox', { name: 'Parts' }).press('Enter')
	await trumpet.getByRole('checkbox', { name: 'Full score' }).check({ force: true })

	await page.getByRole('button', { name: 'Add group' }).click()
	const group = page.getByTestId('group-1')
	await group.getByLabel('Group name').fill('Brass')
	await group.getByRole('combobox', { name: 'Parts' }).fill('Trumpet 1')
	// The list of options hangs at the end of the page, outside the group.
	await page.getByRole('option').filter({ hasText: 'Trumpet 1' }).first().click()
	await group.getByRole('combobox', { name: 'Parts' }).fill('Trombone 1')
	await group.getByRole('combobox', { name: 'Parts' }).press('Enter')

	await page.getByLabel('Score name').fill('Score')
	await page.getByLabel('Folder for PDFs').fill('Sheets')
	await page.getByLabel('Accent colour').fill('#0082C9')
	await save(page)
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()

	await page.reload()
	await expect(page.getByTestId('section-1')).toContainText('Trumpet*')
	await expect(page.getByTestId('section-1').getByRole('checkbox', { name: 'Full score' })).toBeChecked()
	await expect(page.getByTestId('group-1').getByLabel('Group name')).toHaveValue('Brass')
	await expect(page.getByTestId('group-1')).toContainText('Trombone 1')
	await expect(page.getByLabel('Score name')).toHaveValue('Score')
	await expect(page.getByLabel('Accent colour')).toHaveValue('#0082c9')
})

test('a group named like the score is refused with a message', async ({ page }) => {
	await openSections(page)
	await page.getByTestId('group-1').getByLabel('Group name').fill('score')
	await save(page)
	await expect(page.getByText(/score.*Score name|Score name.*score/i).first()).toBeVisible()
})

test('the settings of the current folder end as the seed wrote them', async ({ page }) => {
	await openSections(page)
	const trumpet = page.getByTestId('section-1')
	await trumpet.getByRole('button', { name: /^Deselect / }).click()
	await trumpet.getByRole('checkbox', { name: 'Full score' }).uncheck({ force: true })
	await page.getByRole('button', { name: 'Remove group 1' }).click()
	await page.getByLabel('Score name').fill('')
	await page.getByLabel('Folder for PDFs').fill('')
	await page.getByLabel('Accent colour').fill('')
	await save(page)
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()
})

test('the manager adds a folder of their own as current folder and ends it again', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	await page.getByRole('link', { name: 'Add current folder' }).click()
	const picker = page.getByRole('dialog', { name: 'Add current folder' })
	await picker.getByText('Rehearsals', { exact: true }).click()
	await picker.getByRole('button', { name: 'Add Rehearsals' }).click()

	await expect(page.getByRole('link', { name: 'Rehearsals' })).toBeVisible()
	await expect(page).toHaveURL(/#\/manage\/\d+$/)
	await expect(page.getByText('Current folder /Rehearsals.')).toBeVisible()

	page.once('dialog', (dialog) => dialog.accept())
	await page.getByRole('button', { name: 'End as current folder' }).click()
	await expect(page.getByRole('link', { name: 'Rehearsals' })).toHaveCount(0)
	await expect(page.getByRole('link', { name: 'Sections', exact: true })).toBeVisible()
})
