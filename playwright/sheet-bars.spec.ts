/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { login } from './helpers'
import { mp3, serveMp3 } from './mp3'
import { type Bar, pdf, servePdf } from './pdf'

// 24 bars of two seconds after a count-in of four.
const TIMES = { bars: Array.from({ length: 24 }, (_, index) => [String(index + 1), 4 + 2 * index] as [string, number]) }

// Two rows of four bars on each of three pages, a hundred points apart from each other.
const BARS: Bar[] = Array.from({ length: 24 }, (_, index) => [
	index, 1 + Math.floor(index / 8), 60 + 120 * (index % 4), 200 + 100 * (Math.floor(index / 4) % 2), 120, 20,
])

const viewer = (page: Page) => page.getByTestId('pdf-viewer')
const marker = (page: Page) => page.getByTestId('played-bar')
const audio = (page: Page) => page.getByTestId('player').locator('audio')
const time = (page: Page) => audio(page).evaluate((element: HTMLAudioElement) => element.currentTime)
const paused = (page: Page) => audio(page).evaluate((element: HTMLAudioElement) => element.paused)

/** Opens the march with the sheet and the recording, once both are there. */
async function openMarch(page: Page, sheet: Buffer, { viewport = { width: 1000, height: 900 }, times = TIMES as Parameters<typeof mp3>[0] } = {}) {
	await page.setViewportSize(viewport)
	await servePdf(page, /March - Trumpet 1\.pdf$/, sheet)
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(times))
	await login(page, 'member1')
	await page.goto('apps/pult/')
	await page.getByTestId('pieces').getByRole('link', { name: 'March', exact: true }).click()
	await expect(viewer(page).locator('canvas').first()).toBeVisible()
	await expect(page.getByRole('button', { name: times === null ? 'Forward 10 seconds' : 'Forward 5 bars' })).toBeVisible()
	await audio(page).evaluate((element: HTMLAudioElement) => { element.muted = true })
}

/** Where a point of a page, given in points of the PDF, is on the screen. */
async function onScreen(page: Page, number: number, x: number, y: number) {
	const box = (await viewer(page).getByLabel(`Page ${number}`, { exact: true }).boundingBox())!
	return { x: box.x + x / 595 * box.width, y: box.y + y / 842 * box.height }
}

async function clickSheet(page: Page, number: number, x: number, y: number) {
	const point = await onScreen(page, number, x, y)
	await page.mouse.click(point.x, point.y)
}

/** The marker lies over the bar with this index. */
async function expectMarked(page: Page, index: number, bars = BARS) {
	const [, number, x, y, width, height] = bars.find((bar) => bar[0] === index)!
	await expect(async () => {
		const box = (await marker(page).boundingBox({ timeout: 500 }))!
		const start = await onScreen(page, number, x, y)
		const end = await onScreen(page, number, x + width, y + height)
		for (const [is, should] of [[box.x, start.x], [box.y, start.y], [box.x + box.width, end.x], [box.y + box.height, end.y]]) {
			expect(Math.abs(is - should)).toBeLessThanOrEqual(1)
		}
	}).toPass({ timeout: 5000 })
}

const move = (page: Page, seconds: number) => audio(page).evaluate((element: HTMLAudioElement, to) => { element.currentTime = to }, seconds)
const play = (page: Page) => audio(page).evaluate((element: HTMLAudioElement) => element.play())

async function goToBar(page: Page, number: string) {
	const field = page.getByRole('textbox', { name: 'Go to bar' })
	await field.click()
	await field.fill(number)
	await field.press('Enter')
}

test('a click on a bar plays from there and marks it', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await expect(marker(page)).toBeHidden()

	await clickSheet(page, 1, 240, 310)
	await expect.poll(() => paused(page)).toBe(false)
	expect(await time(page)).toBeGreaterThanOrEqual(13.9)
	expect(await time(page)).toBeLessThan(16)
	await expectMarked(page, 5)

	// While it plays, a click jumps.
	await clickSheet(page, 1, 100, 210)
	await expect.poll(() => time(page)).toBeLessThan(6)
	expect(await paused(page)).toBe(false)
	await expectMarked(page, 0)
})

test('a click just above or below a staff counts, one away from the staves does not', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))

	// Nearer to the first row, then nearer to the second one.
	for (const [y, start] of [[170, 6], [250, 6], [265, 14]]) {
		await clickSheet(page, 1, 240, y)
		await expect.poll(() => paused(page), { message: `at ${y}` }).toBe(false)
		await audio(page).evaluate((element: HTMLAudioElement) => element.pause())
		expect(Math.floor(await time(page)), `at ${y}`).toBe(start)
	}

	for (const [x, y] of [[240, 100], [30, 210], [570, 210], [240, 500]]) {
		await clickSheet(page, 1, x, y)
	}
	await page.waitForTimeout(300)
	expect(await paused(page)).toBe(true)
	expect(Math.floor(await time(page))).toBe(14)
})

test('the pointer shows a hand only where a click plays a bar', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const cursorAt = async (x: number, y: number) => {
		const point = await onScreen(page, 1, x, y)
		await page.mouse.move(point.x, point.y)
		return page.evaluate(({ x, y }) => new Promise((resolve) => requestAnimationFrame(() => {
			resolve(getComputedStyle(document.elementFromPoint(x, y)!).cursor)
		})), point)
	}

	expect(await cursorAt(240, 210)).toBe('pointer')
	expect(await cursorAt(240, 500)).not.toBe('pointer')
})

test('the mark follows the music and stays on a rest of several bars as a whole', async ({ page }) => {
	// Bars 2 to 6 are drawn as one rest.
	const bars: Bar[] = [[0, 1, 60, 200, 120, 20], [1, 1, 180, 200, 240, 20], [6, 1, 420, 200, 120, 20]]
	await openMarch(page, pdf(1, bars))

	// The count-in belongs to no bar.
	await move(page, 1)
	await expect(page.getByTestId('time')).toHaveText(/^0:01/)
	await expect(marker(page)).toBeHidden()
	await move(page, 4)
	await expect(marker(page)).toBeVisible()
	await expectMarked(page, 0, bars)
	await play(page)
	await expectMarked(page, 1, bars)
	await move(page, 13)
	await expectMarked(page, 1, bars)
	await move(page, 16.5)
	await expectMarked(page, 6, bars)

	// The click plays the rest from its start.
	await clickSheet(page, 1, 400, 210)
	await expect.poll(() => time(page)).toBeLessThan(8)
	await expectMarked(page, 1, bars)
})

test('the pages turn along with the music and after a jump', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	await expect(count).toHaveText('Page 1 of 3')

	await move(page, 18)
	await expectMarked(page, 7)
	await expect(count).toHaveText('Page 1 of 3')
	await play(page)
	await expectMarked(page, 8)
	await expect(count).toHaveText('Page 2 of 3')

	await goToBar(page, '20')
	await expectMarked(page, 19)
	await expect(count).toHaveText('Page 3 of 3')
	// The count-in is played with the page of the first bar in view.
	await move(page, 1)
	await expect(count).toHaveText('Page 1 of 3')
	await expect(marker(page)).toBeHidden()
})

test('who turns away while it plays is left there, until the music gets there or jumps', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	await move(page, 16)
	await expectMarked(page, 6)
	await play(page)

	// Turned on early, as musicians do: bar 8 does not turn back, and the mark comes with bar 9.
	await page.keyboard.press('ArrowRight')
	await expect(count).toHaveText('Page 2 of 3')
	await expect(marker(page)).toBeHidden()
	await expect.poll(() => time(page), { timeout: 8000 }).toBeGreaterThan(18.5)
	await expect(count).toHaveText('Page 2 of 3')
	await expectMarked(page, 8)

	await page.keyboard.press('ArrowLeft')
	await expect(count).toHaveText('Page 1 of 3')
	await move(page, 37)
	await expect(count).toHaveText('Page 3 of 3')
})

test('a page turned just when the next bar starts is not turned back', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await move(page, 16)
	await expectMarked(page, 6)
	// Bar 8 starts while the page is still being drawn.
	await audio(page).evaluate((element: HTMLAudioElement) => new Promise<void>((resolve) => {
		const turnLate = () => {
			if (element.currentTime < 17.96) {
				requestAnimationFrame(turnLate)
				return
			}
			window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }))
			resolve()
		}
		element.play().then(turnLate)
	}))

	await expect(page.getByTestId('page-count')).toHaveText('Page 2 of 3')
	await expect.poll(() => time(page)).toBeGreaterThan(19)
	await expect(page.getByTestId('page-count')).toHaveText('Page 2 of 3')
	await expect(marker(page)).toBeHidden()
})

test('playing on after turning away brings the sheet back to the music', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	await goToBar(page, '12')
	await expect(count).toHaveText('Page 2 of 3')
	await page.keyboard.press('ArrowRight')
	await expect(count).toHaveText('Page 3 of 3')

	await page.getByTestId('player').getByRole('button', { name: 'Play', exact: true }).click()
	await expect(count).toHaveText('Page 2 of 3')
	await expectMarked(page, 11)
})

test('who scrolls away while it plays is left there until a jump', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
	await viewer(page).dispatchEvent('pointermove')
	await page.getByRole('button', { name: 'Zoom in' }).click()
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	await goToBar(page, '8')
	await expectMarked(page, 7)
	await viewer(page).getByLabel('Page 3', { exact: true }).evaluate((canvas) => canvas.scrollIntoView())
	const top = () => viewer(page).evaluate((element) => element.getBoundingClientRect().top)
	await expect(marker(page)).not.toBeInViewport()
	const there = await top()

	await play(page)
	// Starting to play leads to the music.
	await expect(marker(page)).toBeInViewport()
	await viewer(page).getByLabel('Page 3', { exact: true }).evaluate((canvas) => canvas.scrollIntoView())
	await expect.poll(() => time(page)).toBeGreaterThan(20.5)
	expect(await top()).toBeCloseTo(there, 0)

	await goToBar(page, '1')
	await expect(marker(page)).toBeInViewport()
})

test('two pages side by side turn together', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 1700, height: 1000 } })
	const count = page.getByTestId('page-count')
	await expect(count).toHaveText('Pages 1 and 2 of 3')

	await clickSheet(page, 2, 100, 210)
	await expectMarked(page, 8)
	await expect(count).toHaveText('Pages 1 and 2 of 3')
	await goToBar(page, '17')
	await expectMarked(page, 16)
	await expect(count).toHaveText('Page 3 of 3')
	await goToBar(page, '10')
	await expectMarked(page, 9)
	await expect(count).toHaveText('Pages 1 and 2 of 3')
})

test('pages below each other scroll to the bar, also sideways when they are zoomed', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
	const inView = async () => {
		const box = (await marker(page).boundingBox())!
		const bar = (await page.getByTestId('player').boundingBox())!
		const header = (await page.locator('#header').boundingBox())!
		return box.x >= -1 && box.x + box.width <= 376 && box.y >= header.y + header.height && box.y + box.height <= bar.y
	}
	for (const zoom of ['Width', '125 %', '150 %', '200 %']) {
		await viewer(page).dispatchEvent('pointermove')
		await page.getByRole('button', { name: 'Zoom in' }).click()
		await expect(page.getByTestId('zoom-short')).toHaveText(zoom)
		for (const bar of [24, 9, 4, 1]) {
			await goToBar(page, String(bar))
			await expectMarked(page, bar - 1)
			await expect.poll(inView, { message: `bar ${bar} at ${zoom}` }).toBe(true)
		}
		// The count-in shows where the music begins.
		await goToBar(page, '24')
		await expectMarked(page, 23)
		await move(page, 1)
		await expect(marker(page)).toBeHidden()
		await expect.poll(inView, { message: `count-in at ${zoom}` }).toBe(true)
	}
})

test('a sheet nobody has played stays at its title', async ({ page }) => {
	// The first bar lies below the lower edge of a phone held sideways.
	await openMarch(page, pdf(3, BARS), { viewport: { width: 812, height: 375 } })
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	const top = () => viewer(page).evaluate((element) => element.getBoundingClientRect().top)
	const there = await top()
	// The pages are drawn again a moment after a change of size.
	await page.setViewportSize({ width: 800, height: 375 })
	await page.waitForTimeout(800)

	expect(await top()).toBeCloseTo(there, 0)
	await goToBar(page, '1')
	await expect(marker(page)).toBeInViewport()
	expect(await top()).toBeLessThan(there - 50)
})

test('the bar being played stays in view when the zoom changes', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await goToBar(page, '20')
	await expectMarked(page, 19)

	await page.getByTestId('zoom').selectOption('width')
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	await expectMarked(page, 19)
	await expect(marker(page)).toBeInViewport()
	await page.getByTestId('zoom').selectOption('page')
	await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')
	await expectMarked(page, 19)
})

for (const viewport of [{ width: 1000, height: 900 }, { width: 375, height: 812 }]) {
	test(`full screen opens at the bar being played, from pages below each other at ${viewport.width}`, async ({ page }) => {
		await openMarch(page, pdf(3, BARS), { viewport })
		await viewer(page).dispatchEvent('pointermove')
		await page.getByRole('button', { name: 'Zoom in' }).click()
		await expect(viewer(page).locator('canvas')).toHaveCount(3)
		await goToBar(page, '20')
		await expectMarked(page, 19)

		await viewer(page).dispatchEvent('pointermove')
		await page.getByRole('button', { name: 'Full screen' }).click()
		await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')
		await expectMarked(page, 19)

		await viewer(page).dispatchEvent('pointermove')
		await page.getByRole('button', { name: 'Exit full screen' }).click()
		await expect(viewer(page).locator('canvas')).toHaveCount(3)
		await expectMarked(page, 19)
		await expect(marker(page)).toBeInViewport()
	})
}

test('in full screen the mark shows and the halves turn the pages instead of playing', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	await goToBar(page, '2')
	await page.getByRole('button', { name: 'Full screen' }).click()
	await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeVisible()
	await expectMarked(page, 1)

	await clickSheet(page, 1, 480, 210)
	await expect(count).toHaveText('Page 2 of 3')
	expect(await paused(page)).toBe(true)
	expect(await time(page)).toBeCloseTo(6, 1)

	await goToBar(page, '24')
	await expect(count).toHaveText('Page 3 of 3')
	await expectMarked(page, 23)
})

test('another sheet of the piece opens where the music is', async ({ page }) => {
	await servePdf(page, /March - Trumpet 1 \(Bb\)\.pdf$/, pdf(3, BARS))
	await openMarch(page, pdf(3, BARS))
	await clickSheet(page, 1, 100, 210)
	await goToBar(page, '18')
	await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')

	await page.getByRole('tab', { name: 'Trumpet 1 (Bb)' }).click()
	await expect(page.getByRole('tab', { name: 'Trumpet 1 (Bb)' })).toHaveAttribute('aria-selected', 'true')
	await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')
	await expect(marker(page)).toBeVisible()
	expect(await paused(page)).toBe(false)
})

test('switching the track keeps the page and the mark', async ({ page }) => {
	await serveMp3(page, /March - Full band\.mp3$/, mp3(TIMES))
	await openMarch(page, pdf(3, BARS))
	await goToBar(page, '12')
	await expectMarked(page, 11)
	// Every page the sheets turn to on the way, which must be none.
	await page.evaluate(() => {
		const count = document.querySelector('[data-testid="page-count"]')!
		Object.assign(window, { turned: [] })
		new MutationObserver(() => (window as any).turned.push(count.textContent)).observe(count, { characterData: true, childList: true, subtree: true })
	})

	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect.poll(() => time(page)).toBeCloseTo(26, 1)
	await expectMarked(page, 11)
	expect(await page.evaluate(() => (window as any).turned)).toEqual([])
})

test('a bar clicked while another track loads is played from there', async ({ page }) => {
	await serveMp3(page, /March - Full band\.mp3$/, mp3(TIMES))
	let release = () => {}
	const released = new Promise<void>((resolve) => { release = resolve })
	await page.route(/March%20-%20Full%20band\.mp3$/, async (route) => {
		await released
		await route.fallback()
	})
	await openMarch(page, pdf(3, BARS))
	await goToBar(page, '2')
	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(audio(page)).toHaveAttribute('src', /Full%20band/)
	await clickSheet(page, 1, 240, 310)
	release()

	await expect.poll(() => paused(page)).toBe(false)
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(13.9)
	await expectMarked(page, 5)
})

test('switching the track leaves a page turned to by hand', async ({ page }) => {
	await serveMp3(page, /March - Full band\.mp3$/, mp3(TIMES))
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	const track = page.getByTestId('track')
	const settled = (name: string) => expect.poll(() => audio(page).evaluate((element: HTMLAudioElement, name) => element.src.includes(name)
		&& element.readyState > 0 && !element.seeking, encodeURIComponent(name))).toBe(true)

	// Before anybody has played, then paused at a bar.
	await page.keyboard.press('ArrowRight')
	await expect(count).toHaveText('Page 2 of 3')
	await track.selectOption({ label: 'Full band' })
	await settled('Full band')
	await page.waitForTimeout(500)
	await expect(count).toHaveText('Page 2 of 3')

	await goToBar(page, '3')
	await expect(count).toHaveText('Page 1 of 3')
	await page.keyboard.press('ArrowRight')
	await track.selectOption({ label: 'Trumpet 1' })
	await settled('Trumpet 1.')
	await expect.poll(() => time(page)).toBeCloseTo(8, 1)
	await page.waitForTimeout(500)
	await expect(count).toHaveText('Page 2 of 3')

	// A jump on the new track leads back to the music.
	await goToBar(page, '4')
	await expect(count).toHaveText('Page 1 of 3')
})

for (const [name, sheet, times] of [
	['a sheet without places', pdf(3, BARS, null), TIMES],
	['places that cannot be read', pdf(3, BARS, '[[0,1,"left"]]'), TIMES],
	['a sheet with more bars than the recording', pdf(3, BARS), { bars: TIMES.bars.slice(0, 23) }],
	['a recording without bars', pdf(3, BARS), null],
] as const) {
	test(`${name}: a click does nothing and no bar is marked`, async ({ page }) => {
		await openMarch(page, sheet, { times: times as Parameters<typeof mp3>[0] })

		await clickSheet(page, 1, 240, 210)
		await page.waitForTimeout(300)
		expect(await paused(page)).toBe(true)
		await move(page, 10)
		await expect(page.getByTestId('time')).toHaveText(/^0:10/)
		await expect(marker(page)).toBeHidden()
	})
}

test.describe('with a finger', () => {
	test.use({ hasTouch: true })

	test('a tap on a bar plays it', async ({ page }) => {
		await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
		const point = await onScreen(page, 1, 360, 318)
		await page.touchscreen.tap(point.x, point.y)

		await expect.poll(() => paused(page)).toBe(false)
		await expectMarked(page, 6)
	})

	test('a swipe turns the page and plays nothing', async ({ page }) => {
		await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
		const from = await onScreen(page, 1, 480, 210)
		const to = await onScreen(page, 1, 100, 210)
		const session = await page.context().newCDPSession(page)
		const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', x?: number) => session.send('Input.dispatchTouchEvent', {
			type, touchPoints: x === undefined ? [] : [{ x, y: from.y }],
		})
		await touch('touchStart', from.x)
		for (let step = 1; step <= 5; step++) {
			await touch('touchMove', from.x + (to.x - from.x) * step / 5)
		}
		await touch('touchEnd')

		await expect(page.getByTestId('page-count')).toHaveText('Page 2 of 3')
		await page.waitForTimeout(300)
		expect(await paused(page)).toBe(true)
	})
})
