/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Locator, type Page, test } from '@playwright/test'
import { login } from './helpers'

/**
 * The entries of the app menu. Nextcloud renders the menu as a popover whose entries are
 * only in the page once it is open, and gives them the role menuitem.
 */
async function appMenuEntry(page: Page, name: string) {
	await page.goto('apps/dashboard/')
	const waffle = page.getByRole('button', { name: 'Open apps menu', exact: true })
	if (await waffle.count() > 0) {
		await waffle.click()
	}
	return page.getByRole('menuitem', { name }).or(page.getByRole('link', { name, exact: true }))
}

const navigation = (page: Page) => page.getByRole('navigation', { name: 'Sections' })

test('member1 sees Pult in the app menu and only Trumpet 1', async ({ page }) => {
	await login(page, 'member1')
	await expect(await appMenuEntry(page, 'Pult')).toBeVisible()

	await page.goto('apps/pult/')
	await expect(navigation(page).getByRole('link')).toHaveText(['Trumpet 1'])
})

test('member3 has no Pult entry and gets 403 on the page', async ({ page }) => {
	await login(page, 'member3')
	await expect(await appMenuEntry(page, 'Pult')).toHaveCount(0)

	const response = await page.goto('apps/pult/')
	expect(response?.status()).toBe(403)
})

test('piece list is alphabetical and flat', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')

	await expect(page.getByTestId('pieces').getByRole('link')).toHaveText(['Ännchen & Co #2', 'March', 'Warm-up'])
})

test('the section name stands in the path beside the navigation toggle', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')
	const path = page.getByRole('navigation', { name: 'Path' })

	await expect(path).toHaveText('Trumpet 1')
	const toggle = (await page.locator('.app-navigation-toggle').boundingBox())!
	const name = (await path.boundingBox())!
	expect(Math.abs((name.y + name.height / 2) - (toggle.y + toggle.height / 2))).toBeLessThan(4)
	expect(name.x).toBeGreaterThan(toggle.x + toggle.width)
})

test('every piece shows the first page of its sheets as a tile', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')

	await expect(page.getByTestId('pieces').getByTestId('pdf-thumbnail').locator('canvas')).toHaveCount(3)
	await page.getByTestId('pieces').getByRole('link', { name: 'Warm-up', exact: true }).click()
	await expect(page.getByRole('heading', { name: 'Warm-up', exact: true })).toBeVisible()
})

/** The share of dark pixels in a canvas, which tells a drawn page from an empty white one. */
function darkShare(canvas: Locator) {
	return canvas.evaluate((element: HTMLCanvasElement) => {
		const { data } = element.getContext('2d')!.getImageData(0, 0, element.width, element.height)
		let dark = 0
		for (let index = 0; index < data.length; index += 4) {
			dark += data[index] < 128 ? 1 : 0
		}
		return dark / (data.length / 4)
	})
}

test('a scanned sheet shows its image in the tile, and the list logs no errors', async ({ page }) => {
	await login(page, 'member2')
	const errors: string[] = []
	page.on('console', (message) => {
		if (message.type() === 'error') {
			errors.push(message.text())
		}
	})
	page.on('pageerror', (error) => errors.push(error.message))
	await page.goto('apps/pult/')

	const tiles = page.getByTestId('pieces').getByTestId('pdf-thumbnail')
	await expect(tiles.locator('canvas')).toHaveCount(2)
	// Polka is a scan: one image, compressed as CCITT Group 4, with a black stripe over half
	// of the page.
	expect(await darkShare(tiles.nth(1).locator('canvas'))).toBeGreaterThan(0.3)
	expect(errors).toEqual([])
})

test('last chosen section is preselected after reload', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('apps/pult/')
	await navigation(page).getByRole('link', { name: 'Percussion' }).click()
	await expect(page.getByRole('heading', { name: 'Percussion' })).toBeVisible()

	await page.goto('apps/pult/')
	await expect(page.getByRole('heading', { name: 'Percussion' })).toBeVisible()
	await expect(page.getByTestId('pieces').getByRole('link')).toHaveText(['March', 'Polka'])
})

test('empty section shows an empty-state text', async ({ page }) => {
	await login(page, 'admin')
	await page.goto('apps/pult/')
	await navigation(page).getByRole('link', { name: 'Flutes' }).click()

	await expect(page.getByText('No pieces in this section yet')).toBeVisible()
})
