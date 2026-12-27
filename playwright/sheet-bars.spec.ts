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

async function dragSheet(page: Page, number: number, from: number[], to: number[]) {
	const start = await onScreen(page, number, from[0], from[1])
	const end = await onScreen(page, number, to[0], to[1])
	await page.mouse.move(start.x, start.y)
	await page.mouse.down()
	await page.mouse.move(end.x, end.y, { steps: 5 })
	await page.mouse.up()
}

const chosen = (page: Page) => page.getByTestId('chosen-bars')
const repeat = (page: Page) => page.getByRole('button', { name: /^Repeat (bar|the piece)/ })
const clear = (page: Page) => page.getByRole('button', { name: 'Clear the chosen bars' })

/** The times the recording jumps back from and to, in turn, until it has done so this often. */
function jumpsBack(page: Page, count: number) {
	return audio(page).evaluate((element: HTMLAudioElement, count) => new Promise<number[]>((resolve) => {
		const turns: number[] = []
		let last = element.currentTime
		const watch = () => {
			if (element.currentTime < last - 1) {
				turns.push(last, element.currentTime)
			}
			last = element.currentTime
			if (turns.length === 2 * count) {
				resolve(turns)
			} else {
				requestAnimationFrame(watch)
			}
		}
		watch()
	}), count)
}

/** The chosen bars are marked by these rows, each with its page, left, top, right and lower edge. */
async function expectChosen(page: Page, rows: number[][]) {
	await expect(chosen(page)).toHaveCount(rows.length)
	for (const [index, [number, left, top, right, lower]] of rows.entries()) {
		const box = (await chosen(page).nth(index).boundingBox())!
		const start = await onScreen(page, number, left, top)
		const end = await onScreen(page, number, right, lower)
		for (const [is, should] of [[box.x, start.x], [box.y, start.y], [box.x + box.width, end.x], [box.y + box.height, end.y]]) {
			expect(Math.abs(is - should)).toBeLessThanOrEqual(1)
		}
	}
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

test('a mouse has to be on the bar to play it', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	for (const [x, y] of [[240, 100], [240, 195], [240, 225], [30, 210], [570, 210], [240, 500]]) {
		await clickSheet(page, 1, x, y)
	}
	await page.waitForTimeout(300)
	expect(await paused(page)).toBe(true)
	expect(await time(page)).toBe(0)
})

test('for a finger just above or below a staff counts as well', async ({ browser }) => {
	const context = await browser.newContext({ baseURL: test.info().project.use.baseURL, hasTouch: true })
	const phone = await context.newPage()
	await openMarch(phone, pdf(3, BARS))
	// Nearer to the first row, then nearer to the second one.
	for (const [y, start] of [[170, 6], [250, 6], [265, 14]]) {
		const point = await onScreen(phone, 1, 240, y)
		await phone.touchscreen.tap(point.x, point.y)
		await expect.poll(() => paused(phone), { message: `at ${y}` }).toBe(false)
		await audio(phone).evaluate((element: HTMLAudioElement) => element.pause())
		expect(Math.floor(await time(phone)), `at ${y}`).toBe(start)
	}
	const away = await onScreen(phone, 1, 240, 100)
	await phone.touchscreen.tap(away.x, away.y)
	await phone.waitForTimeout(300)
	expect(await paused(phone)).toBe(true)
	await context.close()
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

	for (const [x, y, hand] of [[240, 210, true], [240, 190, false], [240, 202, true], [240, 230, false], [240, 500, false], [530, 310, true], [550, 310, false]] as const) {
		expect(await cursorAt(x, y) === 'pointer', `at ${x}, ${y}`).toBe(hand)
	}
})

test('the bar under the mouse turns grey until the mouse leaves it, rests or draws over bars', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const pointed = page.getByTestId('pointed-bar')
	const moveTo = async (x: number, y: number) => {
		const point = await onScreen(page, 1, x, y)
		await page.mouse.move(point.x, point.y)
	}

	await moveTo(240, 210)
	const box = (await pointed.boundingBox())!
	const start = await onScreen(page, 1, 180, 200)
	const end = await onScreen(page, 1, 300, 220)
	for (const [is, should] of [[box.x, start.x], [box.y, start.y], [box.x + box.width, end.x], [box.y + box.height, end.y]]) {
		expect(Math.abs(is - should)).toBeLessThanOrEqual(1)
	}
	// As grey in the dark theme as in the light one, the paper is white in both.
	const [red, green, blue] = (await pointed.evaluate((element) => getComputedStyle(element).backgroundColor)).match(/\d+/g)!.map(Number)
	expect(red).toBe(green)
	expect(green).toBe(blue)
	expect(red).toBeGreaterThan(200)
	expect(red).toBeLessThan(245)

	await moveTo(240, 250)
	await expect(pointed).toHaveCount(0)
	await moveTo(240, 210)
	await expect(pointed).toBeVisible()
	// A resting mouse is not about to click.
	await expect(pointed).toBeHidden({ timeout: 6000 })
	await moveTo(250, 210)
	await expect(pointed).toBeVisible()

	await page.mouse.down()
	await moveTo(400, 210)
	await expect(chosen(page)).toHaveCount(1)
	await expect(pointed).toHaveCount(0)
	await page.mouse.up()
	await expect(pointed).toBeVisible()
	// The button there gives up the chosen bars instead of playing the one under it.
	await clear(page).hover({ position: { x: 6, y: 17 } })
	await expect(pointed).toHaveCount(0)

	await moveTo(240, 210)
	await expect(pointed).toBeVisible()
	await page.keyboard.press('ArrowRight')
	await expect(viewer(page).getByLabel('Page 2', { exact: true })).toBeVisible()
	await expect(pointed).toHaveCount(0)
	const point = await onScreen(page, 2, 240, 210)
	await page.mouse.move(point.x, point.y)
	await expect(pointed).toBeVisible()
	await page.getByTestId('player').hover()
	await expect(pointed).toHaveCount(0)
})

test('the grey does not move along with its bar when the sheet scrolls', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 1000, height: 600 } })
	const pointed = page.getByTestId('pointed-bar')
	const point = await onScreen(page, 1, 240, 210)
	await page.mouse.move(point.x, point.y)
	await expect(pointed).toBeVisible()

	await page.mouse.wheel(0, 60)
	await expect.poll(async () => (await onScreen(page, 1, 240, 210)).y).toBeLessThan(point.y - 50)
	await expect(pointed).toHaveCount(0)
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

test('measuring the pages again without a change does not scroll back to the music', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
	await viewer(page).dispatchEvent('pointermove')
	await page.getByRole('button', { name: 'Zoom in' }).click()
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	await goToBar(page, '8')
	await expectMarked(page, 7)

	// The timer set first scrolls away, the one of the viewer measures right after it, before
	// the browser has reported the scrolling. Both are due once the script lets go.
	await viewer(page).getByLabel('Page 3', { exact: true }).evaluate((canvas) => new Promise((resolve) => {
		setTimeout(() => {
			canvas.scrollIntoView()
			setTimeout(resolve, 300)
		}, 200)
		window.dispatchEvent(new Event('resize'))
		const start = performance.now()
		while (performance.now() - start < 250) {
			// Wait without giving way to a frame.
		}
	}))
	await expect(marker(page)).not.toBeInViewport()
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

test('full screen left at once comes back to the bar being played', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { viewport: { width: 375, height: 812 } })
	await viewer(page).dispatchEvent('pointermove')
	await page.getByRole('button', { name: 'Zoom in' }).click()
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	await goToBar(page, '20')
	await expect(marker(page)).toBeInViewport()

	// Both within the moment the viewer waits before it draws for the new room.
	await viewer(page).evaluate(async (element) => {
		const press = (name: string) => (element.querySelector(`button[aria-label="${name}"]`) as HTMLButtonElement).click()
		press('Full screen')
		await new Promise((resolve) => setTimeout(resolve, 60))
		press('Exit full screen')
	})
	await page.waitForTimeout(600)
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	await expect(marker(page)).toBeInViewport()
})

test('in full screen a click plays a bar and only the arrows turn the pages', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	await goToBar(page, '2')
	await page.getByRole('button', { name: 'Full screen' }).click()
	const next = page.getByRole('button', { name: 'Next', exact: true })
	await expect(next).toBeVisible()
	await expectMarked(page, 1)

	await clickSheet(page, 1, 480, 310)
	await expectMarked(page, 7)
	expect(await paused(page)).toBe(false)
	await audio(page).evaluate((element: HTMLAudioElement) => element.pause())
	await expect(count).toHaveText('Page 1 of 3')
	await clickSheet(page, 1, 480, 500)
	await expect(count).toHaveText('Page 1 of 3')

	await next.click()
	await expect(count).toHaveText('Page 2 of 3')
	expect(await paused(page)).toBe(true)
	await dragSheet(page, 2, [100, 210], [240, 210])
	await expectChosen(page, [[2, 60, 200, 300, 220]])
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
		await expect(page.getByTestId('pointed-bar')).toHaveCount(0)
		await touch('touchEnd')

		await expect(page.getByTestId('page-count')).toHaveText('Page 2 of 3')
		await page.waitForTimeout(300)
		expect(await paused(page)).toBe(true)
	})
})

test('bars drawn over with the mouse stay chosen until a click beside them', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await expect(repeat(page)).toHaveAccessibleName('Repeat the piece')

	// From the third bar of the first row to the second one of the next, and the way back.
	for (const [from, to] of [[[360, 210], [240, 310]], [[240, 310], [360, 210]]]) {
		await clickSheet(page, 1, 240, 500)
		await expect(chosen(page)).toHaveCount(0)
		await dragSheet(page, 1, from, to)
		await expectChosen(page, [[1, 300, 200, 540, 220], [1, 60, 300, 300, 320]])
		await expect(repeat(page)).toHaveAccessibleName('Repeat bars 3 to 6')
	}
	// Drawing over bars plays nothing.
	expect(await paused(page)).toBe(true)
	expect(await time(page)).toBe(0)

	// A click on one of them plays it, one on another bar or beside the staves gives them up.
	await clickSheet(page, 1, 480, 210)
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(10)
	await expect(chosen(page)).toHaveCount(2)
	await clickSheet(page, 1, 480, 310)
	await expect(chosen(page)).toHaveCount(0)
	await expect(repeat(page)).toHaveAccessibleName('Repeat the piece')
	await dragSheet(page, 1, [100, 210], [170, 210])
	await expect(repeat(page)).toHaveAccessibleName('Repeat bar 1')
	await clickSheet(page, 1, 240, 500)
	await expect(chosen(page)).toHaveCount(0)
})

test('the chosen bars play over and over until repeating is switched off', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])
	await repeat(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	await expect.poll(() => paused(page)).toBe(false)

	// Bars 2 and 3 last from 6 to 10; the jump back comes within a few hundredths.
	const turns = await jumpsBack(page, 2)
	for (const [index, at] of turns.entries()) {
		expect(Math.abs(at - (index % 2 === 0 ? 10 : 6))).toBeLessThan(0.15)
	}

	// From before the bars the music leads into them.
	await move(page, 4.5)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	// Other bars take their place at once.
	await dragSheet(page, 1, [100, 310], [240, 310])
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(12)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')

	await repeat(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
	await expect.poll(() => time(page), { timeout: 8000 }).toBeGreaterThan(16.3)
	expect(await paused(page)).toBe(false)
	await expect(chosen(page)).toHaveCount(1)
})

test('a jump behind the repeated bars ends repeating, so does a click beside them', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])
	await repeat(page).click()
	await goToBar(page, '12')
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(26)

	await repeat(page).click()
	await expect.poll(() => time(page)).toBeLessThan(10)
	await clickSheet(page, 1, 480, 310)
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(18)
	await expect(repeat(page)).toHaveAccessibleName('Repeat the piece')
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
	expect(await paused(page)).toBe(false)
})

test('the last bars repeat although the recording ends with them', async ({ page }) => {
	// The last bar starts two seconds before the end of the recording.
	const bars = TIMES.bars.map(([number], index) => [number, 12 + 2 * index] as [string, number])
	await openMarch(page, pdf(3, BARS), { times: { bars } })
	await goToBar(page, '24')
	await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')
	await dragSheet(page, 3, [480, 310], [500, 310])
	await repeat(page).click()

	// The recording is a little shorter than its last bar.
	const end = await audio(page).evaluate((element: HTMLAudioElement) => element.duration)
	expect(end).toBeLessThan(60)
	for (const [index, at] of (await jumpsBack(page, 2)).entries()) {
		expect(Math.abs(at - (index % 2 === 0 ? end : 58))).toBeLessThan(0.15)
	}
	await expect.poll(() => paused(page)).toBe(false)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
})

test('repeating the last bars of a page does not turn it', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [480, 310], [500, 310])
	await page.evaluate(() => {
		const count = document.querySelector('[data-testid="page-count"]')!
		Object.assign(window, { turned: [] })
		new MutationObserver(() => (window as any).turned.push(count.textContent)).observe(count, { characterData: true, childList: true, subtree: true })
	})
	await repeat(page).click()

	await jumpsBack(page, 4)
	expect(await page.evaluate(() => (window as any).turned)).toEqual([])
	await expectMarked(page, 7)
})

test('the repeat button finds room at every width', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])
	for (const width of [1280, 1130, 820, 700, 375, 320]) {
		await page.setViewportSize({ width, height: 900 })
		const box = async (item: ReturnType<typeof repeat>) => (await item.boundingBox())!
		const slider = page.getByRole('slider', { name: 'Position' })
		await expect.poll(async () => (await box(slider)).width, { message: `at ${width}` }).toBeGreaterThan(130)
		const [button, timeline] = [await box(repeat(page)), await box(slider)]
		expect(button.x, `at ${width}`).toBeGreaterThanOrEqual(0)
		expect(button.x + button.width, `at ${width}`).toBeLessThanOrEqual(timeline.x)
		const last = await box(page.getByTestId('last-bar'))
		expect(last.x, `at ${width}`).toBeGreaterThanOrEqual(timeline.x + timeline.width)
		expect(last.x + last.width, `at ${width}`).toBeLessThanOrEqual(width)
		if (width <= 430) {
			const play = await box(page.getByTestId('player').getByRole('button', { name: 'Play', exact: true }))
			expect(Math.abs(play.x + play.width / 2 - width / 2), `at ${width}`).toBeLessThanOrEqual(1)
		}
	}
})

test('a rest of several bars is chosen and repeated as a whole', async ({ page }) => {
	const bars: Bar[] = [[0, 1, 60, 200, 120, 20], [1, 1, 180, 200, 240, 20], [6, 1, 420, 200, 120, 20]]
	await openMarch(page, pdf(1, bars))
	await dragSheet(page, 1, [200, 210], [400, 210])

	await expectChosen(page, [[1, 180, 200, 420, 220]])
	await expect(repeat(page)).toHaveAccessibleName('Repeat bars 2 to 6')
})

test('the chosen bars stay on another sheet and with another recording that has them', async ({ page }) => {
	await servePdf(page, /March - Trumpet 1 \(Bb\)\.pdf$/, pdf(3, BARS))
	await serveMp3(page, /March - Full band\.mp3$/, mp3(TIMES))
	await serveMp3(page, /March - Trumpet 1 \(slow\)\.mp3$/, mp3(null))
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])

	await page.getByRole('tab', { name: 'Trumpet 1 (Bb)' }).click()
	await expectChosen(page, [[1, 180, 200, 420, 220]])
	await repeat(page).click()
	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(audio(page)).toHaveAttribute('src', /Full%20band/)
	await expect.poll(() => paused(page)).toBe(false)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	await expect.poll(() => time(page), { timeout: 8000 }).toBeGreaterThan(9)
	await expect.poll(() => time(page), { timeout: 8000 }).toBeLessThan(7)

	await page.getByTestId('track').selectOption({ label: 'Trumpet 1 (slow)' })
	await expect(chosen(page)).toHaveCount(0)
	await expect(repeat(page)).toHaveAccessibleName('Repeat the piece')
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
})

test('a finger that rests on a bar draws over others, one that moves at once turns the page', async ({ browser }) => {
	const context = await browser.newContext({ baseURL: test.info().project.use.baseURL, hasTouch: true, isMobile: true })
	const page = await context.newPage()
	await openMarch(page, pdf(3, BARS))
	const count = page.getByTestId('page-count')
	const client = await context.newCDPSession(page)
	const drag = async (number: number, from: number[], to: number[], rest: number) => {
		const start = await onScreen(page, number, from[0], from[1])
		const end = await onScreen(page, number, to[0], to[1])
		await client.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [start] })
		await page.waitForTimeout(rest)
		for (let step = 1; step <= 8; step++) {
			const point = { x: start.x + (end.x - start.x) * step / 8, y: start.y + (end.y - start.y) * step / 8 }
			await client.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [point] })
		}
		await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
	}

	await drag(1, [480, 210], [240, 310], 600)
	await expectChosen(page, [[1, 420, 200, 540, 220], [1, 60, 300, 300, 320]])
	await expect(count).toHaveText('Page 1 of 3')
	expect(await paused(page)).toBe(true)

	await drag(1, [480, 210], [240, 210], 0)
	await expect(count).toHaveText('Page 2 of 3')
	expect(await paused(page)).toBe(true)

	// Pages below each other scroll under a finger that moves at once, not under one that chooses.
	await viewer(page).dispatchEvent('pointermove')
	await page.getByTestId('zoom').selectOption('width')
	await expect(viewer(page).locator('canvas')).toHaveCount(3)
	const top = () => viewer(page).evaluate((element) => element.getBoundingClientRect().top)
	const there = await top()
	await drag(1, [240, 310], [240, 210], 600)
	await expectChosen(page, [[1, 180, 200, 540, 220], [1, 60, 300, 300, 320]])
	expect(await top()).toBeCloseTo(there, 0)
	await drag(1, [240, 310], [240, 210], 0)
	await expect.poll(top).toBeLessThan(there - 50)
	await context.close()
})

test('a jump right after choosing another track leads back to the music', async ({ page }) => {
	await serveMp3(page, /March - Full band\.mp3$/, mp3(TIMES))
	await openMarch(page, pdf(3, BARS))
	await goToBar(page, '3')
	await expectMarked(page, 2)
	await page.keyboard.press('ArrowRight')
	await expect(page.getByTestId('page-count')).toHaveText('Page 2 of 3')

	// The jump comes while the player is still on its way to the place of the last track.
	await audio(page).evaluate((element: HTMLAudioElement) => {
		element.addEventListener('loadedmetadata', () => { element.currentTime = 10 }, { once: true })
	})
	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(page.getByTestId('page-count')).toHaveText('Page 1 of 3')
	await expectMarked(page, 3)
})

test('the repeat button stays grey while the pointer rests on it', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])
	const colors = () => repeat(page).evaluate((button) => {
		const { backgroundColor, color } = getComputedStyle(button)
		return [backgroundColor, color]
	})
	await repeat(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	// The colours fade into each other for a moment.
	await page.waitForTimeout(400)
	const hovered = await colors()
	await page.mouse.move(0, 0)
	await page.waitForTimeout(400)

	expect(hovered).toEqual(await colors())
	const [red, green, blue] = hovered[0].match(/\d+/g)!.map(Number)
	expect(Math.max(red, green, blue) - Math.min(red, green, blue)).toBeLessThan(10)
})

test('a press that ends unseen, a menu press and another finger leave the bars alone', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	const send = async (type: string, x: number, y: number, init: PointerEventInit) => {
		const point = await onScreen(page, 1, x, y)
		await viewer(page).locator('canvas').first().evaluate((canvas, { type, point, init }) => {
			canvas.dispatchEvent(new PointerEvent(type, { bubbles: true, isPrimary: true, clientX: point.x, clientY: point.y, ...init }))
		}, { type, point, init })
	}
	const mouse = { pointerId: 1, pointerType: 'mouse' }

	// The button is let go outside of the page, the pointer comes back without it.
	await send('pointerdown', 240, 210, { ...mouse, buttons: 1 })
	await send('pointermove', 360, 210, { ...mouse, buttons: 0 })
	await expect(chosen(page)).toHaveCount(0)
	await send('pointerdown', 240, 210, { ...mouse, buttons: 1, ctrlKey: true })
	await send('pointermove', 360, 210, { ...mouse, buttons: 1 })
	await expect(chosen(page)).toHaveCount(0)

	// A palm on the screen is cancelled while a finger draws.
	const finger = { pointerId: 2, pointerType: 'touch' }
	await send('pointerdown', 240, 210, finger)
	await expect(chosen(page)).toHaveCount(1)
	await send('pointercancel', 240, 500, { ...finger, pointerId: 3, isPrimary: false })
	await send('pointermove', 360, 210, finger)
	await send('pointerup', 360, 210, finger)
	await expectChosen(page, [[1, 180, 200, 420, 220]])

	// Older browsers do not tell what a click was made with.
	await send('pointerdown', 240, 240, { ...mouse, buttons: 1 })
	const point = await onScreen(page, 1, 240, 240)
	await viewer(page).locator('canvas').first().evaluate((canvas, { x, y }) => {
		canvas.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: x, clientY: y }))
	}, point)
	await expect(chosen(page)).toHaveCount(0)
	expect(await paused(page)).toBe(true)
})

test('the button at the end of the chosen bars gives them up and plays nothing', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await expect(clear(page)).toHaveCount(0)
	await dragSheet(page, 1, [360, 210], [240, 310])

	// It lies on the upper corner at the end of the last row.
	const box = (await clear(page).boundingBox())!
	const corner = await onScreen(page, 1, 300, 300)
	expect(Math.abs(box.x + box.width / 2 - corner.x)).toBeLessThanOrEqual(1)
	expect(Math.abs(box.y + box.height / 2 - corner.y)).toBeLessThanOrEqual(1)
	await clear(page).click()
	await expect(chosen(page)).toHaveCount(0)
	await expect(clear(page)).toHaveCount(0)
	expect(await paused(page)).toBe(true)
	expect(await time(page)).toBe(0)

	// The keyboard gives them up too, also after the mouse was let go beside the pages.
	const start = await onScreen(page, 1, 240, 210)
	const end = await onScreen(page, 1, 360, 210)
	const player = (await page.getByTestId('player').boundingBox())!
	await page.mouse.move(start.x, start.y)
	await page.mouse.down()
	await page.mouse.move(end.x, end.y, { steps: 5 })
	await page.mouse.move(player.x + 5, player.y + 5)
	await page.mouse.up()
	await expect(chosen(page)).not.toHaveCount(0)
	await clear(page).press('Enter')
	await expect(chosen(page)).toHaveCount(0)

	// While the bars are repeated the music goes on behind them.
	await dragSheet(page, 1, [240, 210], [360, 210])
	await repeat(page).click()
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(6)
	await clear(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
	await expect.poll(() => time(page), { timeout: 8000 }).toBeGreaterThan(10.3)
	expect(await paused(page)).toBe(false)
})

test('a finger gives up the chosen bars with the button too, also beside its disc', async ({ browser }) => {
	const context = await browser.newContext({ baseURL: test.info().project.use.baseURL, hasTouch: true, isMobile: true })
	const page = await context.newPage()
	await openMarch(page, pdf(3, BARS))
	await dragSheet(page, 1, [240, 210], [360, 210])
	const box = (await clear(page).boundingBox())!
	await page.touchscreen.tap(box.x + box.width / 2, box.y - 6)
	await expect(chosen(page)).toHaveCount(0)
	expect(await paused(page)).toBe(true)

	// A click that still comes from the finger that has chosen the bars does not give them up.
	const { x, y } = await onScreen(page, 1, 240, 210)
	const finger = { bubbles: true, isPrimary: true, pointerId: 5, pointerType: 'touch', clientX: x, clientY: y }
	const sheet = viewer(page).locator('canvas').first()
	await sheet.dispatchEvent('pointerdown', finger)
	await expect(chosen(page)).toHaveCount(1)
	await sheet.dispatchEvent('pointerup', finger)
	await clear(page).dispatchEvent('click', { detail: 1 })
	await page.waitForTimeout(200)
	await expect(chosen(page)).toHaveCount(1)

	// Nor does the button turn the page after a finger has scrolled elsewhere.
	await sheet.dispatchEvent('pointerdown', { ...finger, clientX: (await onScreen(page, 1, 580, 240)).x })
	await sheet.dispatchEvent('pointercancel', finger)
	await clear(page).tap()
	await expect(chosen(page)).toHaveCount(0)
	await page.waitForTimeout(300)
	await expect(page.getByTestId('page-count')).toHaveText('Page 1 of 3')
	await context.close()
})

test('without chosen bars the whole piece begins again after its end', async ({ page }) => {
	await openMarch(page, pdf(3, BARS))
	await repeat(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	// It only switches repeating on.
	await page.waitForTimeout(300)
	expect(await paused(page)).toBe(true)

	const end = await audio(page).evaluate((element: HTMLAudioElement) => element.duration)
	await move(page, end - 1.5)
	await expect(page.getByTestId('page-count')).toHaveText('Page 3 of 3')
	await play(page)
	const [from, to] = await jumpsBack(page, 1)
	expect(Math.abs(from - end)).toBeLessThan(0.15)
	expect(to).toBeLessThan(0.15)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')
	// The sheets go back to the beginning during the count-in, before the first bar at 4.
	await expect(page.getByTestId('page-count')).toHaveText('Page 1 of 3')
	expect(await time(page)).toBeLessThan(4)
	expect(await paused(page)).toBe(false)

	// A jump to the end begins again too.
	await move(page, end)
	await expect.poll(() => time(page)).toBeLessThan(3)
	expect(await paused(page)).toBe(false)
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'true')

	// Bars chosen meanwhile take the place of the piece at once.
	await dragSheet(page, 1, [240, 210], [360, 210])
	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(6)
	expect((await jumpsBack(page, 1))[1]).toBeGreaterThanOrEqual(5.9)
})

test('a recording without bars repeats as a whole', async ({ page }) => {
	await openMarch(page, pdf(3, BARS), { times: null })
	await repeat(page).click()
	const end = await audio(page).evaluate((element: HTMLAudioElement) => element.duration)
	await move(page, end - 1)
	await play(page)
	expect((await jumpsBack(page, 1))[1]).toBeLessThan(0.15)
	await repeat(page).click()
	await expect(repeat(page)).toHaveAttribute('aria-pressed', 'false')
	await move(page, end - 0.5)
	await expect.poll(() => paused(page)).toBe(true)
	expect(await time(page)).toBeGreaterThan(end - 0.1)
})
