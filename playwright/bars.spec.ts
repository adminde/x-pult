/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { login } from './helpers'
import { mp3, serveMp3, type Times } from './mp3'

// 24 bars of two seconds after a count-in of four, up to 0:52. The marks stand in bar 1,
// which holds the count-in, in bar 9 and in bar 17.
const MEDLEY: Times = {
	bars: Array.from({ length: 24 }, (_, index) => [String(index + 1), 4 + 2 * index]),
	marks: [['1. First song', 0], ['9. Zweiter Song für später', 20], ['17', 36]],
}

const player = (page: Page) => page.getByTestId('player')
const audio = (page: Page) => player(page).locator('audio')
const bar = (page: Page) => player(page).getByRole('textbox', { name: 'Go to bar' })
const position = (page: Page) => player(page).getByRole('slider', { name: 'Position' })
const mark = (page: Page, name: string) => player(page).getByRole('button', { name, exact: true })
const time = (page: Page) => audio(page).evaluate((element: HTMLAudioElement) => element.currentTime)

async function openMarch(page: Page) {
	await login(page, 'member1')
	await page.goto('apps/pult/')
	await page.getByTestId('pieces').getByRole('link', { name: 'March', exact: true }).click()
	await expect.poll(async () => Number(await position(page).getAttribute('max'))).toBeGreaterThan(2.5)
}

async function seek(page: Page, seconds: number) {
	await position(page).fill(String(seconds))
	await expect.poll(() => time(page)).toBeCloseTo(seconds, 1)
}

async function goToBar(page: Page, number: string) {
	await bar(page).click()
	await bar(page).fill(number)
	await bar(page).press('Enter')
}

test('the bar being played stands beside the time, the first one from the start on', async ({ page }) => {
	const ranges = await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)

	await expect(bar(page)).toHaveValue('1')
	await seek(page, 2)
	await expect(bar(page)).toHaveValue('1')
	await expect(player(page).getByTestId('last-bar')).toHaveText('/24')
	await seek(page, 4)
	await expect(bar(page)).toHaveValue('1')
	await seek(page, 23.9)
	await expect(bar(page)).toHaveValue('10')
	await seek(page, 58)
	await expect(bar(page)).toHaveValue('24')

	// Beside what the audio element streams, only the tag is loaded.
	expect(ranges.filter((range) => !range.endsWith('-'))).toEqual(['bytes=0-9', expect.stringMatching(/^bytes=10-5\d{4}$/)])
})

test('typing a bar jumps to its start, an unknown one and Escape do not', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)

	await goToBar(page, '12')
	await expect.poll(() => time(page)).toBeCloseTo(26, 1)
	await expect(bar(page)).toHaveValue('12')

	await goToBar(page, '99')
	await expect(bar(page)).toHaveValue('12')
	expect(await time(page)).toBeCloseTo(26, 1)

	await bar(page).click()
	await bar(page).fill('3')
	await bar(page).press('Escape')
	await expect(bar(page)).toHaveValue('12')
	expect(await time(page)).toBeCloseTo(26, 1)

	// The keyboard of a phone closes without Enter, which only takes the focus away.
	await bar(page).click()
	await bar(page).fill('5')
	await bar(page).blur()
	await expect.poll(() => time(page)).toBeCloseTo(12, 1)
})

test('a bar can be typed while the recording plays', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	await audio(page).evaluate((element: HTMLAudioElement) => {
		element.muted = true
		return element.play()
	})

	await bar(page).click()
	await bar(page).pressSequentially('2')
	const typedAt = await time(page)
	await expect.poll(() => time(page)).toBeGreaterThan(typedAt + 0.6)
	await expect(bar(page)).toHaveValue('2')
	await bar(page).pressSequentially('0')
	await bar(page).press('Enter')

	await expect.poll(() => time(page)).toBeGreaterThanOrEqual(41.9)
	expect(await audio(page).evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
})

test('the bar does not move or grow when it is typed into', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	for (const width of [1280, 375]) {
		await page.setViewportSize({ width, height: 812 })
		await seek(page, 4)
		const boxes = async () => [
			await bar(page).boundingBox(), await position(page).boundingBox(),
			await player(page).getByTestId('time').boundingBox(), await player(page).boundingBox(),
		]
		const before = await boxes()

		await bar(page).click()
		expect(await boxes()).toEqual(before)
		await bar(page).fill('124')
		expect(await boxes()).toEqual(before)
		await bar(page).press('Escape')
		expect(await boxes()).toEqual(before)
	}
	// The whole number shows, also the longest.
	await seek(page, 58)
	await expect(bar(page)).toHaveValue('24')
	expect(await bar(page).evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true)
	// Safari on the iPhone zooms the page into a field with smaller letters.
	expect(await bar(page).evaluate((element) => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(16)
})

test('a number that several bars have goes to the nearest of them', async ({ page }) => {
	const numbers = ['1', '2', '3', '4', '1', '2', '3', '4']
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ bars: numbers.map((number, index) => [number, 5 * index]) }))
	await openMarch(page)

	await seek(page, 32)
	await goToBar(page, '2')
	await expect.poll(() => time(page)).toBeCloseTo(25, 1)

	await seek(page, 1)
	await goToBar(page, '2')
	await expect.poll(() => time(page)).toBeCloseTo(5, 1)
})

test('the buttons beside play jump five bars, to the start and the end at the edges', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	const back = player(page).getByRole('button', { name: 'Back 5 bars' })
	const forward = player(page).getByRole('button', { name: 'Forward 5 bars' })
	await expect(player(page).getByRole('button', { name: '10 seconds' })).toHaveCount(0)

	await seek(page, 25)
	await forward.click()
	await expect.poll(() => time(page)).toBeCloseTo(34, 1)
	await expect(bar(page)).toHaveValue('16')
	await back.click()
	await back.click()
	await expect.poll(() => time(page)).toBeCloseTo(14, 1)
	await expect(bar(page)).toHaveValue('6')
	await back.click()
	await expect(bar(page)).toHaveValue('1')
	await back.click()
	await expect.poll(() => time(page)).toBe(0)

	await seek(page, 47)
	await forward.click()
	await expect.poll(() => audio(page).evaluate((element: HTMLAudioElement) => element.duration - element.currentTime)).toBeLessThan(0.1)
})

test('the rehearsal marks stand on the time line and lead to their place', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	const second = '9. Zweiter Song für später'

	await expect(player(page).getByTestId('mark')).toHaveText(['1. First song', second, '17'])
	await expect(mark(page, '1. First song')).toHaveAttribute('aria-current', 'true')
	await mark(page, second).click()
	await expect.poll(() => time(page)).toBeCloseTo(20, 1)
	await expect(bar(page)).toHaveValue('9')
	await expect(mark(page, second)).toHaveAttribute('aria-current', 'true')
	await expect(mark(page, '1. First song')).not.toHaveAttribute('aria-current', 'true')

	// The tick stands under the middle of the thumb when the recording is at the mark.
	const slider = (await position(page).boundingBox())!
	const tick = (await player(page).getByTestId('tick').nth(0).boundingBox())!
	const max = Number(await position(page).getAttribute('max'))
	expect(tick.x + tick.width / 2).toBeCloseTo(slider.x + 14 + (slider.width - 28) * 20 / max, 0)

	expect(tick.y + tick.height / 2).toBeCloseTo(slider.y + slider.height / 2, 0)

	// A tick is no obstacle: a click on it reaches the timeline.
	await seek(page, 50)
	await page.mouse.click(tick.x + tick.width / 2, tick.y + tick.height / 2)
	await expect.poll(() => time(page)).toBeCloseTo(20, 0)
})

test('the timeline keeps room at every width and nothing overlaps', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	await expect(bar(page)).toBeVisible()
	for (const width of [1280, 1100, 1024, 900, 820, 768, 700, 640, 600, 500, 375, 320]) {
		await page.setViewportSize({ width, height: 812 })
		const box = async (item: ReturnType<typeof bar>) => (await item.boundingBox())!
		// The navigation slides in and out where the width folds it away.
		await expect.poll(async () => (await box(position(page))).width, { message: `at ${width}` }).toBeGreaterThan(170)
		const row = [position(page), bar(page), player(page).getByTestId('last-bar')]
		for (let index = 1; index < row.length; index++) {
			const before = await box(row[index - 1])
			expect((await box(row[index])).x, `at ${width}`).toBeGreaterThanOrEqual(before.x + before.width)
		}
		// The time stands above the bar and not in the way of the timeline.
		const clock = await box(player(page).getByTestId('time'))
		const field = await box(bar(page))
		const timeline = await box(position(page))
		expect(clock.y + clock.height, `at ${width}`).toBeLessThanOrEqual(field.y)
		expect(clock.x, `at ${width}`).toBeGreaterThanOrEqual(timeline.x + timeline.width)
		// The field stands a pixel higher than the track, which puts its digits level with it.
		expect(field.y + field.height / 2 + 1, `at ${width}`).toBeCloseTo(timeline.y + timeline.height / 2, 0)
		const last = await box(row[2])
		const speed = await box(player(page).locator('.speed-field'))
		expect(last.x + last.width <= speed.x || last.y >= speed.y + speed.height, `at ${width}`).toBe(true)
	}
})

test('a long name of a track leaves the timeline its room', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	await expect(bar(page)).toBeVisible()
	await page.getByTestId('track').evaluate((select: HTMLSelectElement) => {
		select.options[select.selectedIndex].text = 'Second trumpets and flugelhorns with a very long name'
	})
	for (const width of [1280, 1150, 1000, 375]) {
		await page.setViewportSize({ width, height: 812 })
		await expect.poll(async () => (await position(page).boundingBox())!.width, { message: `at ${width}` }).toBeGreaterThan(170)
	}
})

test('without rehearsal marks the bar is level with the timeline as well', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ bars: MEDLEY.bars }))
	await openMarch(page)
	await expect(bar(page)).toBeVisible()
	for (const width of [1280, 375]) {
		await page.setViewportSize({ width, height: 812 })
		const field = (await bar(page).boundingBox())!
		const timeline = (await position(page).boundingBox())!
		expect(field.y + field.height / 2 + 1, `at ${width}`).toBeCloseTo(timeline.y + timeline.height / 2, 0)
	}
})

test('when numbers start again the total is the highest of them', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ bars: [['1', 0], ['2', 5], ['3', 10], ['1', 20], ['2', 30]] }))
	await openMarch(page)

	await expect(player(page).getByTestId('last-bar')).toHaveText('/3')
})

test('a phone that is locked while a number is typed does not jump', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	await seek(page, 40)

	await bar(page).fill('1')
	await page.evaluate(() => { document.hasFocus = () => false })
	await bar(page).blur()

	await expect(bar(page)).not.toHaveValue('1')
	expect(await time(page)).toBeCloseTo(40, 1)
})

test('on a short timeline the ticks stay and only the current mark shows its name', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await openMarch(page)
	for (const width of [375, 320]) {
		await page.setViewportSize({ width, height: 812 })
		await seek(page, 40)
		await expect(player(page).getByTestId('tick')).toHaveCount(2)
		await expect(player(page).getByTestId('mark').filter({ visible: true })).toHaveText(['17'])
		for (const item of [position(page), bar(page), player(page).getByTestId('last-bar'), player(page).locator('.speed-field')]) {
			const box = (await item.boundingBox())!
			expect(box.x).toBeGreaterThanOrEqual(0)
			expect(box.x + box.width).toBeLessThanOrEqual(width)
		}
	}
})

test('names without room are left out, their ticks stay', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ ...MEDLEY, marks: [['9', 20], ['10', 20.5], ['17', 36]] }))
	await openMarch(page)

	await expect(player(page).getByTestId('tick')).toHaveCount(3)
	await expect(player(page).getByTestId('mark').filter({ visible: true })).toHaveText(['10', '17'])
})

test('after a jump the keys of a page turner turn the pages again', async ({ page }) => {
	await serveMp3(page, /Overture - Full band\.mp3$/, mp3(MEDLEY))
	await login(page, 'admin')
	await page.goto('apps/pult/')
	await page.getByRole('navigation', { name: 'Sections' }).getByRole('link', { name: 'Conductor' }).click()
	await page.getByTestId('pieces').getByRole('link', { name: 'Overture', exact: true }).click()
	await page.setViewportSize({ width: 1000, height: 900 })
	const count = page.getByTestId('page-count')
	await expect(count).toHaveText('Page 1 of 3')

	await goToBar(page, '12')
	await page.keyboard.press('ArrowRight')
	await expect(count).toHaveText('Page 2 of 3')
	await mark(page, '17').click()
	await page.keyboard.press('ArrowRight')
	await expect(count).toHaveText('Page 3 of 3')
	expect(await time(page)).toBeCloseTo(36, 1)
})

test('a recording without times keeps the ten seconds, also after switching the track', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await serveMp3(page, /March - Full band\.mp3$/, mp3(null))
	await openMarch(page)
	await expect(bar(page)).toBeVisible()

	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(player(page).getByRole('button', { name: 'Forward 10 seconds' })).toBeVisible()
	await expect(bar(page)).toHaveCount(0)
	await expect(player(page).getByTestId('mark')).toHaveCount(0)

	await page.getByTestId('track').selectOption({ label: 'Trumpet 1' })
	await expect(bar(page)).toBeVisible()
})

test('times that arrive after the track has changed are not shown', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(MEDLEY))
	await serveMp3(page, /March - Full band\.mp3$/, mp3(null))
	// The first request for the tag waits until the next track is chosen.
	let release = () => {}
	const released = new Promise<void>((resolve) => { release = resolve })
	await page.route(/March%20-%20Trumpet%201\.mp3$/, async (route) => {
		if (route.request().headers().range === 'bytes=0-9') {
			await released
		}
		await route.fallback()
	})
	await openMarch(page)
	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(audio(page)).toHaveAttribute('src', /Full%20band/)
	const tag = page.waitForResponse((response) => /Trumpet%201\.mp3$/.test(response.url()) && /^bytes=10-\d+$/.test(response.request().headers().range ?? ''))
	release()
	await (await tag).finished()

	// Nothing shows that the player has read the late answer, so it gets the time to do so.
	await page.waitForTimeout(500)

	await expect(player(page).getByRole('button', { name: 'Forward 10 seconds' })).toBeVisible()
	await expect(bar(page)).toHaveCount(0)
})

test('a server without ranges leaves the player as it was', async ({ page }) => {
	const content = mp3(MEDLEY)
	await page.route(/March%20-%20Trumpet%201\.mp3$/, (route) => route.fulfill({ status: 200, contentType: 'audio/mpeg', body: content }))
	const warned = page.waitForEvent('console', (message) => message.text().includes('times of the bars'))
	await openMarch(page)
	await warned

	await expect(player(page).getByRole('button', { name: 'Forward 10 seconds' })).toBeVisible()
	await expect(bar(page)).toHaveCount(0)
})

test('leaving the field without a number stays where it is, also with a bar that has none', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ bars: [['', 2], ['2', 6], ['3', 30]] }))
	await openMarch(page)
	await seek(page, 40)

	await bar(page).click()
	await bar(page).blur()

	expect(await time(page)).toBeCloseTo(40, 1)
})

test('the largest cover a folder can have does not hide the times', async ({ page }) => {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ ...MEDLEY, coverSize: 5 * 1024 * 1024 }))
	await openMarch(page)

	await expect(bar(page)).toBeVisible()
})

for (const [name, brokenBars] of [
	['no JSON', '[["1",0,'], ['no list', '7'], ['no times', '[["1","soon",2000]]'],
] as const) {
	test(`times that cannot be read (${name}) leave the player as it was`, async ({ page }) => {
		await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3({ ...MEDLEY, brokenBars }))
		const warned = page.waitForEvent('console', (message) => message.text().includes('times of the bars'))
		await openMarch(page)
		await warned

		await expect(player(page).getByRole('button', { name: 'Forward 10 seconds' })).toBeVisible()
		await expect(bar(page)).toHaveCount(0)
		await seek(page, 30)
	})
}

test('on a phone play stands in the middle, however long the name of the track is', async ({ page }) => {
	await openMarch(page)
	for (const width of [320, 375, 430]) {
		await page.setViewportSize({ width, height: 812 })
		for (const label of ['Trumpet 1', 'Trumpet 1 (slow)']) {
			await page.getByTestId('track').selectOption({ label })
			const play = (await player(page).getByRole('button', { name: 'Play' }).boundingBox())!
			expect(Math.abs(play.x + play.width / 2 - width / 2)).toBeLessThanOrEqual(1)
			const track = (await page.getByTestId('track').boundingBox())!
			const back = (await player(page).getByRole('button', { name: /^Back/ }).boundingBox())!
			const forward = (await player(page).getByRole('button', { name: /^Forward/ }).boundingBox())!
			const icon = (await player(page).locator('.play-speed-icon').boundingBox())!
			expect(track.x + track.width).toBeLessThanOrEqual(back.x + 1)
			expect(icon.x).toBeGreaterThanOrEqual(forward.x + forward.width - 1)
		}
	}
})

test('choosing another track moves nothing', async ({ page }) => {
	await openMarch(page)
	for (const width of [1280, 375]) {
		await page.setViewportSize({ width, height: 812 })
		const boxes = async () => [
			await page.getByTestId('track').boundingBox(), await player(page).getByRole('button', { name: 'Play' }).boundingBox(),
		]
		await page.getByTestId('track').selectOption({ label: 'Trumpet 1' })
		const before = await boxes()
		await page.getByTestId('track').selectOption({ label: 'Trumpet 1 (slow)' })
		expect(await boxes()).toEqual(before)
	}
})

test('the speed has its icon at every width', async ({ page }) => {
	await openMarch(page)
	for (const width of [1280, 375, 320]) {
		await page.setViewportSize({ width, height: 812 })
		await expect(player(page).locator('.play-speed-icon')).toBeVisible()
		const box = (await player(page).locator('.speed-field').boundingBox())!
		expect(box.x + box.width).toBeLessThanOrEqual(width)
	}
})
