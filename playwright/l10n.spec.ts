/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, test } from '@playwright/test'
import { login, passwordOf } from './helpers'

const admin = { Authorization: `Basic ${Buffer.from(`admin:${passwordOf('admin')}`).toString('base64')}`, 'OCS-APIRequest': 'true' }

async function setLanguage(request, language: string) {
	const response = await request.put('../ocs/v2.php/cloud/users/member1', {
		headers: admin,
		form: { key: 'language', value: language },
	})
	expect(response.ok()).toBe(true)
}

test.afterEach(async ({ request }) => {
	await setLanguage(request, 'en')
})

test('German user sees the menu and the page in German', async ({ page, request }) => {
	await setLanguage(request, 'de')
	await login(page, 'member1')

	await page.goto('apps/dashboard/')
	const waffle = page.getByRole('button', { name: 'App-Menü öffnen', exact: true })
	if (await waffle.count() > 0) {
		await waffle.click()
	}
	// The entry is called Pult in both languages; the German menu around it shows the
	// app loads its translations at all.
	await expect(page.getByRole('menuitem', { name: 'Pult' }).or(page.getByRole('link', { name: 'Pult', exact: true }))).toBeVisible()

	await page.goto('apps/pult/')
	await expect(page.getByRole('navigation', { name: 'Register' })).toBeVisible()
	await page.getByTestId('pieces').getByRole('link', { name: 'March', exact: true }).click()
	await expect(page.getByRole('navigation', { name: 'Pfad' })).toBeVisible()
	await expect(page.getByTestId('zoom').locator('option:checked')).toHaveText('Ganze Seite')
	await expect(page.getByTestId('pdf-viewer')).toContainText('1 Seite')
	await expect(page.getByRole('link', { name: 'Trumpet 1 (MIDI)' })).toBeVisible()
})
