/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { chooseSpeed, login } from './helpers'

async function openPiece(page: Page, user: string, section: string, piece: string) {
	await login(page, user)
	await page.goto('apps/pult/')
	await expect(page.getByTestId('pieces')).toBeVisible()
	// On a phone the navigation is folded away; the first section is open anyway.
	if (!await page.getByRole('heading', { name: section, exact: true }).isVisible()) {
		await page.getByRole('navigation', { name: 'Sections' }).getByRole('link', { name: section }).click()
	}
	await page.getByTestId('pieces').getByRole('link', { name: piece, exact: true }).click()
	await expect(page.getByRole('heading', { name: piece, exact: true })).toBeVisible()
}

const pdf = (page: Page) => page.getByTestId('pdf-viewer')
const player = (page: Page) => page.getByTestId('player')
const track = (page: Page) => page.getByTestId('track')
const pageCount = (page: Page) => page.getByTestId('page-count')
const zoom = (page: Page) => page.getByTestId('zoom')

test('piece page shows the PDF of the part', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')

	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await expect(pdf(page)).toContainText('1 page')
})

test('pdf.js draws in its own worker, which the page allows', async ({ page }) => {
	// Without a worker, pdf.js falls back to the main thread and still draws, so the canvas
	// alone would not show whether the Content Security Policy blocked the worker.
	const workers: string[] = []
	page.on('worker', (worker) => workers.push(worker.url()))
	const warnings: string[] = []
	page.on('console', (message) => warnings.push(message.text()))
	await openPiece(page, 'member1', 'Trumpet 1', 'March')

	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	expect(workers.some((url) => url.includes('/dist/pdf.worker'))).toBe(true)
	expect(warnings.filter((text) => text.includes('fake worker'))).toEqual([])
})

test('the shown PDF opens in a new tab to print or download it', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const open = page.getByRole('link', { name: 'Open PDF to print or download' })

	await expect(open).toHaveAttribute('target', '_blank')
	await expect(open).toHaveAttribute('href', /March%20-%20Trumpet%201\.pdf$/)
	await page.getByRole('tab', { name: 'Trumpet 1 (Bb)' }).click()
	await expect(open).toHaveAttribute('href', /March%20-%20Trumpet%201%20\(Bb\)\.pdf$/)
	const response = await page.request.get(await open.getAttribute('href') ?? '')
	expect(response.headers()['content-type']).toContain('application/pdf')
})

test('a single sheet needs no choice, it still opens to print', async ({ page }) => {
	await openPiece(page, 'member2', 'Percussion', 'March')

	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await expect(page.getByRole('tablist')).toHaveCount(0)
	await expect(page.getByRole('link', { name: 'Open PDF to print or download' }))
		.toHaveAttribute('href', /March%20-%20Toms\.pdf$/)
})

test('the tracks of the piece are offered by their labels, the part first', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')

	await expect(player(page).locator('audio')).toHaveCount(1)
	await expect(track(page).locator('option')).toHaveText(['Full band', 'Trumpet 1', 'Trumpet 1 (slow)'])
	await expect(track(page).locator('option:checked')).toHaveText('Trumpet 1')
	await expect(player(page).locator('audio')).toHaveAttribute('src', /March%20-%20Trumpet%201\.mp3$/)
})

test('the own controls play, pause and move through the recording', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')
	await audio.evaluate((element: HTMLAudioElement) => {
		element.muted = true
		element.loop = true
	})
	const position = player(page).getByRole('slider', { name: 'Position' })
	// The browser estimates the length of the three seconds a little short.
	await expect.poll(async () => Number(await position.getAttribute('max'))).toBeGreaterThan(2.5)

	await player(page).getByRole('button', { name: 'Play' }).click()
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
	await player(page).getByRole('button', { name: 'Pause' }).click()
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(true)

	await position.fill('2')
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.currentTime)).toBeCloseTo(2, 0)
	await expect(player(page).getByTestId('time')).toHaveText(/^0:02 \/ 0:0[23]$/)

	// The jumps stop at the start and at the end of the recording, which is shorter than
	// ten seconds.
	await player(page).getByRole('button', { name: 'Back 10 seconds' }).click()
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.currentTime)).toBe(0)
	await player(page).getByRole('button', { name: 'Forward 10 seconds' }).click()
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.duration - element.currentTime)).toBeLessThan(0.1)
})

test('an open select keeps its highlighted choice while the recording plays', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')
	await audio.evaluate((element: HTMLAudioElement) => {
		element.muted = true
		element.loop = true
		return element.play()
	})
	// An open select moves its choice before it commits it with a change event; the player
	// must not put the old choice back while the time runs.
	await track(page).evaluate((select: HTMLSelectElement) => {
		select.selectedIndex = 1
	})
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.currentTime)).toBeGreaterThan(1)

	expect(await track(page).evaluate((select: HTMLSelectElement) => select.selectedIndex)).toBe(1)
})

test('switching the PDF keeps the audio playing', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')
	await audio.evaluate((element: HTMLAudioElement) => {
		element.muted = true
		element.loop = true
		return element.play()
	})

	await page.getByRole('tab', { name: 'Trumpet 1 (Bb)' }).click()
	await expect(page.getByRole('tab', { name: 'Trumpet 1 (Bb)' })).toHaveAttribute('aria-selected', 'true')
	await expect(pdf(page).locator('canvas')).toHaveCount(1)

	expect(await audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
	await expect(track(page).locator('option:checked')).toHaveText('Trumpet 1')
})

test('switching the track keeps the place in the piece and keeps playing', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')
	await audio.evaluate(async (element: HTMLAudioElement) => {
		element.muted = true
		element.loop = true
		await element.play()
		element.currentTime = 1.5
	})

	await track(page).selectOption({ label: 'Full band' })

	await expect(audio).toHaveAttribute('src', /March%20-%20Full%20band\.mp3$/)
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.currentTime)).toBeGreaterThanOrEqual(1.4)
	expect(await audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
})

test('the speed slows the track down and stays when the track changes', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')

	await chooseSpeed(page, '75 %')
	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.playbackRate)).toBe(0.75)
	await track(page).selectOption({ label: 'Full band' })

	await expect.poll(() => audio.evaluate((element: HTMLAudioElement) => element.playbackRate)).toBe(0.75)
})

test('the player bar stays in view over the sheets while they scroll', async ({ page }) => {
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	// On a phone the navigation is folded away, so the piece is opened first.
	await page.setViewportSize({ width: 375, height: 812 })
	await page.getByRole('button', { name: 'Zoom in' }).click()
	await expect(pdf(page).locator('canvas')).toHaveCount(3)

	await pdf(page).locator('canvas').first().hover()
	await page.mouse.wheel(0, 600)

	await expect.poll(async () => {
		const box = (await player(page).boundingBox())!
		return box.y + box.height
	}).toBeLessThanOrEqual(812)
	const last = (await pdf(page).locator('canvas').last().boundingBox())!
	expect(last.y + last.height).toBeGreaterThan(812)
})

test('video is shown for Percussion March', async ({ page }) => {
	await openPiece(page, 'admin', 'Percussion', 'March')

	await expect(page.locator('video')).toHaveCount(1)
	await expect(page.getByTestId('video-label')).toContainText(['Toms'])
})

test('member2 opens files under the renamed share', async ({ page }) => {
	await openPiece(page, 'member2', 'Percussion', 'March')

	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await expect(player(page).locator('audio')).toHaveAttribute('src', /\/remote\.php\/dav\/files\/member2\/My%20drums\//)
})

test('piece with special characters opens and plays', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'Ännchen & Co #2')

	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await expect(pdf(page)).toContainText('1 page')
	expect(page.url()).toContain(encodeURIComponent('Ännchen & Co #2'))
})

test('audio src is the WebDAV URL, not a blob', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')
	const audio = player(page).locator('audio')

	for (const label of ['Full band', 'Trumpet 1', 'Trumpet 1 (slow)']) {
		await track(page).selectOption({ label })
		await expect(audio).toHaveAttribute('src', /^http:\/\/localhost:8080\/remote\.php\/dav\/files\/member1\/Trumpet%201\/Audio\//)
	}
})

test('MIDI is offered as download only', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')

	const midi = page.getByRole('link', { name: 'Trumpet 1 (MIDI)' })
	await expect(midi).toHaveAttribute('download', 'March - Trumpet 1.mid')
	await expect(player(page).locator('audio[src$=".mid"]')).toHaveCount(0)
})

test('two pages stand side by side and turn when the screen has room', async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openPiece(page, 'admin', 'Conductor', 'Overture')

	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
	await expect(pdf(page).locator('canvas')).toHaveCount(2)
	await expect(page.getByRole('button', { name: 'Previous pages' })).toBeDisabled()

	await page.keyboard.press('ArrowRight')
	await expect(pageCount(page)).toHaveText('Page 3 of 3')
	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await expect(pdf(page).getByLabel('Page 3')).toBeVisible()
	await expect(page.getByRole('button', { name: 'Next pages' })).toBeDisabled()

	await page.getByRole('button', { name: 'Previous pages' }).click()
	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
	await expect(pdf(page).locator('canvas')).toHaveCount(2)
	// The spread fits above the player bar without scrolling.
	const barTop = (await player(page).boundingBox())!.y
	const bottoms = await pdf(page).locator('canvas').evaluateAll(
		(canvases) => canvases.map((canvas) => canvas.getBoundingClientRect().bottom),
	)
	for (const bottom of bottoms) {
		expect(bottom).toBeLessThanOrEqual(barTop)
	}
})

test('on a phone a whole page shows and turns, at the page width they stand one below the other', async ({ page }) => {
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	await page.setViewportSize({ width: 375, height: 812 })

	await expect(pageCount(page)).toHaveText('Page 1 of 3')
	await expect(pdf(page).locator('canvas')).toHaveCount(1)
	await page.getByRole('button', { name: 'Next page' }).click()
	await expect(pageCount(page)).toHaveText('Page 2 of 3')

	// A phone has no room for the select; plus steps from the whole page to the page width.
	await expect(page.getByTestId('zoom-short')).toHaveText('Page')
	await page.getByRole('button', { name: 'Zoom in' }).click()
	await expect(page.getByTestId('zoom-short')).toHaveText('Width')
	await expect(pageCount(page)).toHaveText('3 pages')
	await expect(pdf(page).locator('canvas')).toHaveCount(3)
	await expect(page.getByRole('button', { name: 'Next page' })).toHaveCount(0)
})

test('every key a page turner sends turns the page, also right after choosing a track', async ({ page }) => {
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	// Too narrow for two pages side by side, so one page turns at a time. The navigation
	// folds away at this width, so the piece is opened first.
	await page.setViewportSize({ width: 1000, height: 900 })
	await expect(pageCount(page)).toHaveText('Page 1 of 3')

	for (const [key, shown] of [
		['PageDown', 2], ['ArrowDown', 3], ['ArrowUp', 2], ['PageUp', 1], ['ArrowRight', 2], ['ArrowLeft', 1],
	] as const) {
		await page.keyboard.press(key)
		await expect(pageCount(page)).toHaveText(`Page ${shown} of 3`)
	}

	await track(page).selectOption({ label: 'Full band' })
	await chooseSpeed(page, '75 %')
	await page.keyboard.press('ArrowDown')
	await expect(pageCount(page)).toHaveText('Page 2 of 3')
	await expect(page.getByRole('combobox', { name: 'Set the speed in percent' })).toHaveValue('75')
})

test('at the page width the keys jump to the start of the next page', async ({ page }) => {
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	await page.setViewportSize({ width: 1000, height: 900 })
	await zoom(page).selectOption({ label: 'Page width' })
	await expect(pdf(page).locator('canvas')).toHaveCount(3)

	const top = (label: string) => pdf(page).getByLabel(label).evaluate((canvas) => canvas.getBoundingClientRect().top)
	await page.keyboard.press('PageDown')
	await expect.poll(() => top('Page 2')).toBeLessThan(120)
	await page.keyboard.press('ArrowDown')
	await expect.poll(() => top('Page 3')).toBeLessThan(120)
	await page.keyboard.press('ArrowUp')
	await expect.poll(() => top('Page 2')).toBeLessThan(120)
	await expect.poll(() => top('Page 2')).toBeGreaterThan(0)
})

test('minus and plus step through the zoom, which stays for the next visit', async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	// The pages are drawn again when a scroll bar takes some of the width, so the width is
	// read until it holds still.
	const canvasWidth = () => pdf(page).locator('canvas').first()
		.evaluate((canvas) => canvas.getBoundingClientRect().width).catch(() => 0)
	let width = -1
	const settled = async () => {
		const now = await canvasWidth()
		const same = now === width && now > 0
		width = now
		return same
	}

	const zoomIn = page.getByRole('button', { name: 'Zoom in' })
	const zoomOut = page.getByRole('button', { name: 'Zoom out' })
	await expect(zoomOut).toBeDisabled()

	await zoomIn.click()
	await expect(zoom(page).locator('option:checked')).toHaveText('Page width')
	await expect(pdf(page).locator('canvas')).toHaveCount(3)
	await expect.poll(settled).toBe(true)
	const pageWidth = width
	for (const shown of ['125 %', '150 %', '200 %']) {
		await zoomIn.click()
		await expect(zoom(page).locator('option:checked')).toHaveText(shown)
	}
	await expect.poll(canvasWidth).toBeGreaterThan(1.9 * pageWidth)

	await page.reload()
	await expect(zoom(page).locator('option:checked')).toHaveText('200 %')
	await zoomIn.click()
	await expect(zoom(page).locator('option:checked')).toHaveText('300 %')
	await expect(zoomIn).toBeDisabled()
	await zoomOut.click()
	await expect(zoom(page).locator('option:checked')).toHaveText('200 %')
	await zoom(page).selectOption({ label: 'Whole page' })
	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
})

test('full screen shows the pages with Back and Next at the sides and the player below', async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openPiece(page, 'admin', 'Conductor', 'Overture')

	await page.getByRole('button', { name: 'Full screen' }).click()
	await expect(page.getByRole('button', { name: 'Exit full screen' })).toBeVisible()
	await expect(page.getByRole('navigation', { name: 'Path' })).toBeHidden()
	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
	await expect(page.getByRole('button', { name: 'Back', exact: true })).toBeDisabled()

	// The hand shows on the arrow itself, not only around it.
	expect(await page.getByRole('button', { name: 'Next', exact: true }).locator('svg')
		.evaluate((svg) => getComputedStyle(svg).cursor)).toBe('pointer')
	await page.getByRole('button', { name: 'Next', exact: true }).click()
	await expect(pageCount(page)).toHaveText('Page 3 of 3')
	await page.getByRole('button', { name: 'Back', exact: true }).click()
	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
	const barTop = (await player(page).boundingBox())!.y
	const bottoms = await pdf(page).locator('canvas').evaluateAll(
		(canvases) => canvases.map((canvas) => canvas.getBoundingClientRect().bottom),
	)
	for (const bottom of bottoms) {
		expect(bottom).toBeLessThanOrEqual(barTop)
	}

	await page.getByRole('button', { name: 'Exit full screen' }).click()
	await expect(page.getByRole('navigation', { name: 'Path' })).toBeVisible()
	await expect(page.getByRole('button', { name: 'Next', exact: true })).toHaveCount(0)
})

test('the controls fade out while the pointer rests, keys leave them out, a move brings them back', async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	const islands = pdf(page).locator('.pdf-viewer__island')
	const box = (await pdf(page).boundingBox())!
	const center = async () => page.mouse.move(box.x + box.width / 2, box.y + box.height / 2 + Math.random())

	await center()
	await expect(islands.first()).toHaveCSS('opacity', '1')
	// An open select moves its highlight before it commits a choice; the fading must not
	// put the old choice back.
	await zoom(page).evaluate((select: HTMLSelectElement) => {
		select.selectedIndex = 2
	})
	await expect(islands.first()).toHaveCSS('opacity', '0', { timeout: 6000 })
	await expect(islands.last()).toHaveCSS('opacity', '0')
	expect(await zoom(page).evaluate((select: HTMLSelectElement) => select.selectedIndex)).toBe(2)
	await zoom(page).evaluate((select: HTMLSelectElement) => {
		select.selectedIndex = 0
	})

	await page.keyboard.press('ArrowRight')
	await expect(pageCount(page)).toHaveText('Page 3 of 3')
	await page.waitForTimeout(500)
	await expect(islands.first()).toHaveCSS('opacity', '0')

	await center()
	await expect(islands.first()).toHaveCSS('opacity', '1')

	// In full screen the arrows fade as well, but still turn the pages.
	await page.getByRole('button', { name: 'Full screen' }).click()
	const back = page.getByRole('button', { name: 'Back', exact: true })
	await expect(back.locator('.pdf-viewer__side-arrow')).toHaveCSS('opacity', '0', { timeout: 6000 })
	await back.click()
	await expect(pageCount(page)).toHaveText('Pages 1 and 2 of 3')
})

test('without the full screen of the browser the piece fills the window and plays on', async ({ page }) => {
	// As on an iPhone, whose Safari puts only videos into full screen.
	await page.addInitScript(() => Object.assign(Element.prototype, { requestFullscreen: undefined }))
	await openPiece(page, 'admin', 'Conductor', 'Overture')
	const audio = player(page).locator('audio')
	await audio.evaluate((element: HTMLAudioElement) => {
		element.muted = true
		element.loop = true
		return element.play()
	})
	const covered = () => page.locator('.piece').evaluate((piece) => {
		const { x, y, width, height } = piece.getBoundingClientRect()
		// Nothing of Nextcloud lies above the corners.
		const corners = [[1, 1], [innerWidth - 2, 1], [1, innerHeight - 2], [innerWidth - 2, innerHeight - 2]]
		return x === 0 && y === 0 && width === innerWidth && height === innerHeight
			&& corners.every(([x, y]) => piece.contains(document.elementFromPoint(x, y)))
	})

	await page.getByRole('button', { name: 'Full screen' }).click()
	await expect.poll(covered).toBe(true)
	expect(await audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
	await page.keyboard.press('Escape')
	await expect(page.getByRole('navigation', { name: 'Path' })).toBeVisible()
	expect(await covered()).toBe(false)

	await page.getByRole('button', { name: 'Full screen' }).click()
	await expect.poll(covered).toBe(true)
	await page.getByRole('button', { name: 'Exit full screen' }).click()
	await expect(page.locator('#header')).toBeVisible()
	expect(await covered()).toBe(false)
	expect(await audio.evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
})

test('the section in the path returns to the piece list', async ({ page }) => {
	await openPiece(page, 'member1', 'Trumpet 1', 'March')

	await page.getByRole('navigation', { name: 'Path' }).getByRole('link', { name: 'Trumpet 1' }).click()
	await expect(page.getByTestId('pieces').getByRole('link')).toHaveText(['Ännchen & Co #2', 'March', 'Warm-up'])
})
