/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { expect, type Page, test } from '@playwright/test'
import { login } from './helpers'
import { mp3, serveMp3, type Times } from './mp3'

// Two songs of 20 seconds at 108 and 160 beats per minute and a third at a tempo with a half.
const MEDLEY: Times = {
	bars: Array.from({ length: 28 }, (_, index) => [String(index + 1), 2 * index]),
	marks: [['1 – First song', 0], ['11 – Second song', 20], ['21', 40]],
	tempi: [[0, 108], [20, 160], [40, 72.5]],
}

const player = (page: Page) => page.getByTestId('player')
const audio = (page: Page) => player(page).locator('audio')
const position = (page: Page) => player(page).getByRole('slider', { name: 'Position' })
const beats = (page: Page) => player(page).getByRole('textbox', { name: 'Set the beats per minute' })
const percent = (page: Page) => player(page).getByTestId('percent')
const rate = (page: Page) => audio(page).evaluate((element: HTMLAudioElement) => element.playbackRate)

async function openMarch(page: Page, times: Times = MEDLEY) {
	await serveMp3(page, /March - Trumpet 1\.mp3$/, mp3(times))
	await login(page, 'member1')
	await page.goto('apps/pult/')
	await page.getByTestId('pieces').getByRole('link', { name: 'March', exact: true }).click()
	await expect.poll(async () => Number(await position(page).getAttribute('max'))).toBeGreaterThan(2.5)
}

async function setBeats(page: Page, number: string) {
	await beats(page).click()
	await beats(page).fill(number)
	await beats(page).press('Enter')
}

test('the tempo follows the marks of the score', async ({ page }) => {
	await openMarch(page)

	await expect(beats(page)).toHaveValue('108')
	// The share shows only while it is another one than the tempo of the score.
	await expect(percent(page)).toHaveCount(0)
	await position(page).fill('30')
	await expect(beats(page)).toHaveValue('160')
	await position(page).fill('50')
	await expect(beats(page)).toHaveValue('73')
	await position(page).fill('5')
	await expect(beats(page)).toHaveValue('108')
	await expect(page.getByTestId('speed')).toHaveCount(0)
})

test('typed beats set a share of the tempo that holds for every song', async ({ page }) => {
	await openMarch(page)

	await setBeats(page, '81')
	await expect(beats(page)).toHaveValue('81')
	await expect(percent(page)).toHaveText('75 %')
	expect(await rate(page)).toBeCloseTo(0.75)

	await position(page).fill('30')
	await expect(beats(page)).toHaveValue('120')
	await expect(percent(page)).toHaveText('75 %')
	expect(await rate(page)).toBeCloseTo(0.75)

	await percent(page).click()
	await expect(beats(page)).toHaveValue('160')
	await expect(percent(page)).toHaveCount(0)
	expect(await rate(page)).toBe(1)
})

test('the number of a mark is its tempo, also when the mark has a fraction', async ({ page }) => {
	await openMarch(page)
	await position(page).fill('50')
	await setBeats(page, '60')
	await expect(percent(page)).toHaveText('83 %')

	await setBeats(page, '73')
	expect(await rate(page)).toBe(1)
	await setBeats(page, '58')
	await setBeats(page, '72,5')
	expect(await rate(page)).toBe(1)
	// Closer to the mark than the percentage shows is the mark.
	await setBeats(page, '58')
	await setBeats(page, '72,3')
	expect(await rate(page)).toBe(1)
	await expect(percent(page)).toHaveCount(0)
})

test('beats too slow or too fast to play stop at half and one and a half', async ({ page }) => {
	await openMarch(page)

	await setBeats(page, '10')
	await expect(percent(page)).toHaveText('50 %')
	await expect(beats(page)).toHaveValue('54')
	await setBeats(page, '999')
	await expect(percent(page)).toHaveText('150 %')
	await expect(beats(page)).toHaveValue('162')
})

test('what is no tempo changes nothing', async ({ page }) => {
	await openMarch(page)
	await setBeats(page, '81')

	for (const text of ['fast', '0', '-5', '']) {
		await setBeats(page, text)
		await expect(beats(page)).toHaveValue('81')
	}
	await beats(page).fill('100')
	await beats(page).press('Escape')
	await expect(beats(page)).toHaveValue('81')
	expect(await rate(page)).toBeCloseTo(0.75)
})

test('the speed stays when a track without tempo marks follows and shows as percent', async ({ page }) => {
	await serveMp3(page, /March - Full band\.mp3$/, mp3({ bars: MEDLEY.bars }))
	await openMarch(page)
	await setBeats(page, '100')

	await page.getByTestId('track').selectOption({ label: 'Full band' })
	await expect(page.getByTestId('speed')).toBeVisible()
	await expect(page.getByTestId('speed').locator('option:checked')).toHaveText('93 %')
	await expect(page.getByTestId('speed').locator('option')).toHaveCount(7)
	await expect.poll(() => rate(page)).toBeCloseTo(100 / 108)

	await page.getByTestId('speed').selectOption({ label: '50 %' })
	await expect.poll(() => rate(page)).toBe(0.5)
	await page.getByTestId('track').selectOption({ label: 'Trumpet 1' })
	await expect(beats(page)).toHaveValue('54')
})

test('a recording whose first tempo mark comes later keeps the percentages', async ({ page }) => {
	await openMarch(page, { ...MEDLEY, tempi: [[20, 160]] })
	await expect(player(page).getByRole('textbox', { name: 'Go to bar' })).toBeVisible()

	await page.getByTestId('speed').selectOption({ label: '75 %' })
	expect(await rate(page)).toBe(0.75)
	await position(page).fill('30')
	await expect(page.getByTestId('speed')).toBeVisible()
	await expect(beats(page)).toHaveCount(0)
})

test('the tempo changes while the recording plays across a mark', async ({ page }) => {
	await openMarch(page)
	await position(page).fill('19')
	await expect(beats(page)).toHaveValue('108')

	await audio(page).evaluate((element: HTMLAudioElement) => {
		element.muted = true
		return element.play()
	})

	await expect(beats(page)).toHaveValue('160')
	expect(await audio(page).evaluate((element: HTMLAudioElement) => element.paused)).toBe(false)
})

test('the tempo stands level with the bar at every width and moves nothing', async ({ page }) => {
	await openMarch(page)
	for (const width of [1280, 1024, 820, 700, 430, 375, 320]) {
		await page.setViewportSize({ width, height: 812 })
		const box = async (item: ReturnType<typeof beats>) => (await item.boundingBox())!
		await expect.poll(async () => (await box(position(page))).width, { message: `at ${width}` }).toBeGreaterThan(170)
		const field = await box(beats(page))
		const icon = await box(player(page).locator('.play-speed-icon'))
		const forward = await box(player(page).getByRole('button', { name: /^Forward/ }))
		const play = await box(player(page).getByRole('button', { name: 'Play' }))
		const middle = ({ y, height }: { y: number, height: number }) => y + height / 2
		expect(icon.x, `at ${width}`).toBeGreaterThanOrEqual(forward.x + forward.width - 1)
		expect(field.x, `at ${width}`).toBeGreaterThanOrEqual(icon.x + icon.width)
		expect(Math.abs(middle(icon) - middle(field)), `at ${width}`).toBeLessThanOrEqual(1)
		// Beside the bar in one line, else beside the buttons in the first of two.
		const bar = await box(player(page).getByRole('textbox', { name: 'Go to bar' }))
		const inOneLine = bar.y < play.y + play.height
		expect(Math.abs(middle(field) - middle(inOneLine ? bar : play)), `at ${width}`).toBeLessThanOrEqual(1)
		const row = (await player(page).locator('.media-player__row').boundingBox())!
		const speed = await box(player(page).locator('.speed-field'))
		expect(speed.x + speed.width, `at ${width}`).toBeLessThanOrEqual(row.x + row.width + 0.5)
		if (width <= 430) {
			expect(Math.abs(play.x + play.width / 2 - width / 2), `at ${width}`).toBeLessThanOrEqual(1)
		}

		const boxes = async () => [await position(page).boundingBox(), await beats(page).boundingBox(), await player(page).boundingBox()]
		const before = await boxes()
		await beats(page).click()
		expect(await boxes()).toEqual(before)
		await beats(page).fill('100')
		await beats(page).press('Enter')
		await expect(percent(page)).toHaveText('93 %')
		expect(await boxes()).toEqual(before)
		const line = await box(percent(page))
		// It reaches into the padding around the player, so that a finger hits it.
		expect(line.height, `at ${width}`).toBeGreaterThanOrEqual(24)
		expect(line.y, `at ${width}`).toBeGreaterThanOrEqual((await box(player(page))).y - 8)
		expect(line.y + line.height, `at ${width}`).toBeLessThanOrEqual(field.y + 1)
		await percent(page).click()
		expect(await boxes()).toEqual(before)
	}
})

test('after a change the keys of a page turner turn the pages again', async ({ page }) => {
	await openMarch(page)
	for (const change of [() => setBeats(page, '90'), () => percent(page).click()]) {
		await change()
		expect(await page.evaluate(() => document.activeElement?.tagName)).toBe('BODY')
	}
})

test('a tempo that cannot be read leaves the player as it was', async ({ page }) => {
	const warned = page.waitForEvent('console', (message) => message.text().includes('times of the bars'))
	await openMarch(page, { ...MEDLEY, tempi: [[0, 0]] })
	await warned

	await expect(page.getByTestId('speed')).toBeVisible()
	await expect(beats(page)).toHaveCount(0)
})
