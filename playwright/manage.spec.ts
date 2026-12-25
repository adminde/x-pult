/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { api, asUser, login } from './helpers'

// The tests change the settings of the current folder Sections; the hooks put back what was
// there, also when a test fails.
test.describe.configure({ mode: 'serial' })

let sectionsId: number
let saved: unknown

test.beforeAll(async ({ browser }, testInfo) => {
	await asUser(browser, testInfo, 'manager', async (page) => {
		const { data } = await api(page, 'GET', '/apps/pult/api/workspaces')
		sectionsId = data.workspaces.find((workspace: { name: string }) => workspace.name === 'Sections').fileId
		saved = (await api(page, 'GET', `/apps/pult/api/workspaces/${sectionsId}`)).data.document
	})
})

test.afterAll(async ({ browser }, testInfo) => {
	await asUser(browser, testInfo, 'manager', async (page) => {
		expect((await api(page, 'PUT', `/apps/pult/api/workspaces/${sectionsId}`, { document: saved })).status).toBe(200)
	})
})

async function openSections(page: Page): Promise<void> {
	await login(page, 'manager')
	await page.goto(`apps/pult/#/manage/${sectionsId}/settings`)
	await expect(page.getByTestId('section-1')).toBeVisible()
}

async function openTab(page: Page, name: string): Promise<void> {
	await page.getByRole('tab', { name, exact: true }).click()
}

async function save(page: Page): Promise<void> {
	await page.getByRole('button', { name: 'Save', exact: true }).click()
}

test('a member has no management', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')
	await expect(page.getByRole('link', { name: 'Trumpet 1' })).toBeVisible()
	await expect(page.getByText('Management')).toHaveCount(0)
	expect((await api(page, 'GET', '/apps/pult/api/workspaces')).status).toBe(403)

	await page.goto('apps/pult/#/manage')
	await expect(page).toHaveURL(/#\/\d+$/)
	await expect(page.getByRole('link', { name: 'Trumpet 1' })).toBeVisible()
})

test('the sidebar of a manager has one entry Management and no folders', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	await expect(page.getByRole('link', { name: 'Management' })).toBeVisible()
	await expect(page.getByText('Current', { exact: true })).toHaveCount(0)
	await expect(page.getByRole('link', { name: 'Add folder' })).toHaveCount(0)
})

test('Management switches the sidebar to the folders and back', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	await page.getByRole('link', { name: 'Management' }).click()

	const navigation = page.getByRole('navigation', { name: 'Management' })
	await expect(navigation.getByText('Current', { exact: true })).toBeVisible()
	await expect(navigation.getByRole('link', { name: 'Etude' })).toBeVisible()
	await expect(navigation.getByRole('link', { name: 'Add folder' })).toBeVisible()
	// New piece stands right above the settings of its folder.
	const entries = await navigation.getByRole('link').allInnerTexts()
	const settings = entries.lastIndexOf('Settings')
	expect(entries[settings - 1]).toBe('New piece')

	await navigation.getByRole('link', { name: 'Sections', exact: true }).click()
	await expect(page.getByRole('link', { name: 'Management' })).toBeVisible()
	await expect(page.getByRole('link', { name: 'Etude' })).toHaveCount(0)
})

test('an old bookmark of a folder opens its settings', async ({ page }) => {
	await login(page, 'manager')
	await page.goto(`apps/pult/#/manage/${sectionsId}`)
	await expect(page.getByTestId('section-1')).toBeVisible()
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

	await openTab(page, 'Groups')
	await page.getByRole('button', { name: 'Add group' }).click()
	const group = page.getByTestId('group-1')
	await group.getByLabel('Group name').fill('Brass')
	await group.getByRole('combobox', { name: 'Parts' }).fill('Trumpet 1')
	// The list of options hangs at the end of the page, outside the group.
	await page.getByRole('option').filter({ hasText: 'Trumpet 1' }).first().click()
	await group.getByRole('combobox', { name: 'Parts' }).fill('Trombone 1')
	await group.getByRole('combobox', { name: 'Parts' }).press('Enter')

	await openTab(page, 'File names')
	await page.getByLabel('Score name').fill('Score')
	await page.getByLabel('Folder for PDFs').fill('Sheets')
	await openTab(page, 'Design')
	await page.getByLabel('Accent colour').fill('#0082C9')
	await page.getByText('Line under the title and the running header').click()
	await save(page)
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()

	await page.reload()
	await expect(page.getByTestId('section-1')).toContainText('Trumpet*')
	await expect(page.getByTestId('section-1').getByRole('checkbox', { name: 'Full score' })).toBeChecked()
	await openTab(page, 'Groups')
	await expect(page.getByTestId('group-1').getByLabel('Group name')).toHaveValue('Brass')
	await expect(page.getByTestId('group-1')).toContainText('Trombone 1')
	await openTab(page, 'File names')
	await expect(page.getByLabel('Score name')).toHaveValue('Score')
	await openTab(page, 'Design')
	await expect(page.getByLabel('Accent colour')).toHaveValue('#0082c9')
	await expect(page.getByRole('checkbox', { name: 'Line under the title and the running header' })).toBeChecked()
})

test('a group named like the score is refused with a message', async ({ page }) => {
	await openSections(page)
	await openTab(page, 'Groups')
	await page.getByTestId('group-1').getByLabel('Group name').fill('score')
	await save(page)
	await expect(page.getByText(/score.*Score name|Score name.*score/i).filter({ visible: true }).first()).toBeVisible()
})

test('a renamed section shows its new name in the navigation at once', async ({ page }) => {
	await openSections(page)
	await page.getByRole('group', { name: 'Flutes' }).getByLabel('Name').fill('Piccolos')
	await save(page)
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()
	await page.getByRole('link', { name: 'Sections', exact: true }).click()
	await expect(page.getByRole('link', { name: 'Piccolos' })).toBeVisible()
})

test('a bookmark of a folder that is no current folder leads to the sections', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/#/manage/999999')
	await expect(page).toHaveURL(/#\/\d+$/)
	await expect(page.getByTestId('section-1')).toHaveCount(0)
})

test('the settings of the instance stay the admins\' own', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	expect((await api(page, 'PUT', '/apps/pult/api/settings', { readGroups: ['members'] })).status).toBe(403)
	expect((await api(page, 'GET', '/apps/pult/api/settings/principals?search=a')).status).toBe(403)
})

test('the manager adds a folder of their own as current folder and ends it again', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/#/manage')
	await page.getByRole('link', { name: 'Add folder' }).click()
	const picker = page.getByRole('dialog', { name: 'Add folder' })
	await picker.getByText('Rehearsals', { exact: true }).click()
	await picker.getByRole('button', { name: 'Add Rehearsals' }).click()

	const navigation = page.getByRole('navigation', { name: 'Management' })
	await expect(navigation.getByText('Rehearsals', { exact: true })).toBeVisible()
	await expect(page).toHaveURL(/#\/manage\/\d+\/settings$/)
	await expect(page.getByText('Current folder /Rehearsals.')).toBeVisible()

	page.once('dialog', (dialog) => dialog.accept())
	await page.getByRole('button', { name: 'Stop managing this folder' }).click()
	await expect(navigation.getByText('Rehearsals', { exact: true })).toHaveCount(0)
	await expect(page).toHaveURL(/#\/manage$/)
})

test('the settings are split into tabs, and Save keeps the fields of every tab', async ({ page }) => {
	await openSections(page)
	const tabs = await page.getByRole('tab').allInnerTexts()
	expect(tabs).toEqual(['Sections', 'Substitutes', 'Groups', 'File names', 'Archive', 'Design', 'Tags of the MP3s'])
	await expect(page.getByLabel('Score name')).toBeHidden()
	await page.getByRole('tab', { name: 'Sections' }).focus()
	await page.keyboard.press('ArrowRight')
	await expect(page.getByRole('tab', { name: 'Substitutes' })).toBeFocused()
	await expect(page.getByRole('tab', { name: 'Substitutes' })).toHaveAttribute('aria-selected', 'true')
	await page.keyboard.press('End')
	await expect(page.getByRole('tab', { name: 'Tags of the MP3s' })).toBeFocused()

	await openTab(page, 'Tags of the MP3s')
	await page.getByLabel('Genre', { exact: true }).fill('Brass')
	await openTab(page, 'File names')
	await page.getByLabel('Score name').fill('Full score')
	await save(page)
	await expect(page.getByText('Settings saved', { exact: true })).toBeVisible()

	await page.reload()
	await openTab(page, 'Tags of the MP3s')
	await expect(page.getByLabel('Genre', { exact: true })).toHaveValue('Brass')
	await openTab(page, 'File names')
	await expect(page.getByLabel('Score name')).toHaveValue('Full score')
})

test('the last check of all pieces shows on the settings page', async ({ page }) => {
	await login(page, 'manager')
	await page.goto('apps/pult/')
	await page.route(`**/apps/pult/api/workspaces/${sectionsId}/jobs`, async (route) => {
		if (route.request().method() !== 'GET') {
			return route.fallback()
		}
		const overview = await (await route.fetch()).json()
		overview.recent = [{ id: 999201, workspace: sectionsId, piece: null, action: 'check', mode: 'run', state: 'done', user: 'manager', created: 1, started: 1, finished: 2, progress: null, log: null, previewId: null,
			result: { pieces: [{ folder: '/Sections/March', piece: 'March', problems: ['no section gets the part \'Tuba\''] }], leftovers: [] } }]
		await route.fulfill({ json: overview })
	})
	await page.goto(`apps/pult/#/manage/${sectionsId}/settings`)

	await expect(page.getByRole('button', { name: 'Check all pieces' })).toBeVisible()
	const check = page.getByTestId('job-999201')
	await check.locator('summary').click()
	await expect(check).toContainText('no section gets the part \'Tuba\'')
	await page.unrouteAll({ behavior: 'ignoreErrors' })
})
