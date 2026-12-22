/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The pieces and jobs of the seeded current folder Current. The container of the local
 * instance takes every job within seconds, so the states it would change at once (down, a
 * waiting job, a finished preview) come from answers that the tests put in place of the real
 * ones. The runs with the real container are the gate stage container.
 */

import { expect, type Page, type Route, test } from '@playwright/test'
import { api, asUser, login } from './helpers'

const MUSICXML = '<?xml version="1.0"?>\n<score-partwise version="4.0"><work><work-title>Upload test</work-title></work><part-list/></score-partwise>\n'

let currentId: number

test.beforeAll(async ({ browser }, testInfo) => {
	await asUser(browser, testInfo, 'manager', async (page) => {
		const { data } = await api(page, 'GET', '/apps/pult/api/workspaces')
		currentId = data.workspaces.find((workspace: { name: string }) => workspace.name === 'Current').fileId
	})
})

// The page polls the overview of the jobs while a test ends; an answer still on its way
// through a route of that test would fail the next one.
test.afterEach(async ({ page }) => {
	await page.unrouteAll({ behavior: 'ignoreErrors' })
})

async function openCurrent(page: Page): Promise<void> {
	await login(page, 'manager')
	await page.goto('apps/pult/')
}

/**
 * Answers the overview of the jobs with the real one, changed by ``change``.
 */
async function changeOverview(page: Page, change: (overview: any) => void): Promise<void> {
	await page.route(`**/apps/pult/api/workspaces/${currentId}/jobs`, async (route: Route) => {
		if (route.request().method() !== 'GET') {
			return route.fallback()
		}
		const overview = await (await route.fetch()).json()
		change(overview)
		await route.fulfill({ json: overview })
	})
}

function job(id: number, piece: number, fields: object): object {
	return { id, workspace: currentId, piece, action: 'build', mode: 'run', state: 'queued', user: 'manager', created: 1, started: null, finished: null, progress: null, log: null, result: null, previewId: null, ...fields }
}

function pieceId(overview: any, name: string): number {
	return overview.pieces.find((piece: { name: string }) => piece.name === name).id
}

test('with the container down every job is locked and the queue stays visible', async ({ page }) => {
	await openCurrent(page)
	await changeOverview(page, (overview) => {
		overview.backendRunning = false
		overview.active = [job(999001, pieceId(overview, 'Etude'), {})]
	})
	await page.goto(`apps/pult/#/manage/${currentId}`)

	const panel = page.getByTestId('pieces-panel')
	await expect(panel.getByTestId('backend-down')).toBeVisible()
	const etude = panel.getByTestId('piece-Etude')
	for (const name of ['Build', 'Distribute …', 'Archive …']) {
		await expect(etude.getByRole('button', { name })).toBeDisabled()
	}
	await expect(panel.getByRole('button', { name: 'Check all' })).toBeDisabled()
	await expect(panel.getByTestId('queue')).toContainText('Build · Etude')
	await expect(panel.getByTestId('queue')).toContainText('waiting')
})

test('a waiting job can be cancelled', async ({ page }) => {
	await openCurrent(page)
	let cancelled = false
	await changeOverview(page, (overview) => {
		overview.active = cancelled ? [] : [job(999002, pieceId(overview, 'Etude'), {})]
	})
	await page.route('**/apps/pult/api/jobs/999002', async (route: Route) => {
		cancelled = route.request().method() === 'DELETE'
		await route.fulfill({ json: { status: 'ok' } })
	})
	await page.goto(`apps/pult/#/manage/${currentId}`)

	const queue = page.getByTestId('queue')
	await queue.getByRole('button', { name: 'Cancel' }).click()

	await expect(queue).toHaveCount(0)
	expect(cancelled).toBe(true)
})

test('a preview with problems cannot be confirmed, one without problems can', async ({ page }) => {
	await openCurrent(page)
	const operations = [{ action: 'copy', source: '/Current/Etude/Sheets/Etude.pdf', target: '/Desks/Conductor/Sheets/Etude.pdf', section: 'Conductor', status: 'new', track: null }]
	await changeOverview(page, (overview) => {
		const etude = pieceId(overview, 'Etude')
		overview.recent = [
			job(999003, etude, { action: 'distribute', mode: 'preview', state: 'done', finished: 1, result: { piece: 'Etude', operations, problems: ['no section gets the part \'Tuba\''], notes: [] } }),
			job(999004, etude, { action: 'distribute', mode: 'preview', state: 'done', finished: 1, result: { piece: 'Etude', operations, problems: [], notes: [] } }),
		]
	})
	let confirmed = false
	await page.route('**/apps/pult/api/jobs/999004/confirm', async (route: Route) => {
		confirmed = true
		await route.fulfill({ json: { job: job(999005, 0, { action: 'distribute' }) } })
	})
	await page.goto(`apps/pult/#/manage/${currentId}`)

	await page.getByTestId('job-999003').locator('summary').click()
	await page.getByTestId('job-999003').getByRole('button', { name: 'Show preview' }).click()
	const dialog = page.getByRole('dialog', { name: 'Distribute Etude?' })
	await expect(dialog).toContainText('no section gets the part \'Tuba\'')
	await expect(dialog.getByRole('button', { name: 'Distribute now' })).toBeDisabled()
	await dialog.getByRole('button', { name: 'Cancel' }).click()

	await page.getByTestId('job-999004').locator('summary').click()
	await page.getByTestId('job-999004').getByRole('button', { name: 'Show preview' }).click()
	await expect(dialog).toContainText('Conductor')
	await expect(dialog).toContainText('Etude.pdf')
	await dialog.getByRole('button', { name: 'Distribute now' }).click()
	await expect(dialog).toHaveCount(0)
	expect(confirmed).toBe(true)
})

test('a preview a run was started from cannot be shown for confirming again', async ({ page }) => {
	await openCurrent(page)
	await changeOverview(page, (overview) => {
		const etude = pieceId(overview, 'Etude')
		overview.recent = [
			job(999008, etude, { action: 'distribute', state: 'done', finished: 2, previewId: 999007 }),
			job(999007, etude, { action: 'distribute', mode: 'preview', state: 'done', finished: 1, result: { piece: 'Etude', operations: [], problems: [], notes: [] } }),
		]
	})
	await page.goto(`apps/pult/#/manage/${currentId}`)

	await page.getByTestId('job-999007').locator('summary').click()
	await expect(page.getByTestId('job-999007')).toContainText('done')
	await expect(page.getByTestId('job-999007').getByRole('button', { name: 'Show preview' })).toHaveCount(0)
})

test('a member gets 403 for the jobs and the uploads', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')

	expect((await api(page, 'GET', `/apps/pult/api/workspaces/${currentId}/jobs`)).status).toBe(403)
	expect((await api(page, 'POST', `/apps/pult/api/workspaces/${currentId}/jobs`, { action: 'check' })).status).toBe(403)
	expect((await api(page, 'POST', `/apps/pult/api/workspaces/${currentId}/pieces`, {})).status).toBe(403)
})

test.describe('uploads', () => {
	test.afterEach(async ({ page }) => {
		await page.evaluate(() => fetch('/remote.php/dav/files/manager/Current/Upload%20test', {
			method: 'DELETE',
			headers: { requesttoken: (window as any).OC.requestToken },
		}))
	})

	test('the manager uploads a new piece and a new version of it', async ({ page }) => {
		await openCurrent(page)
		await page.goto(`apps/pult/#/manage/${currentId}`)
		const panel = page.getByTestId('pieces-panel')
		const file = { name: 'Export from Dorico.musicxml', mimeType: 'application/xml', buffer: Buffer.from(MUSICXML) }

		const chooser = page.waitForEvent('filechooser')
		await panel.getByRole('button', { name: 'New piece from MusicXML' }).click()
		await (await chooser).setFiles(file)
		const dialog = page.getByRole('dialog', { name: 'New piece' })
		// The title in the MusicXML names the piece.
		await expect(dialog.getByLabel('Name of the piece')).toHaveValue('Upload test')
		await dialog.getByText('Build it right away').click()
		await dialog.getByRole('button', { name: 'Upload' }).click()

		const row = panel.getByTestId('piece-Upload test')
		await expect(row).toContainText('Not built yet')

		const again = page.waitForEvent('filechooser')
		await row.getByRole('button', { name: 'New version' }).click()
		await (await again).setFiles(file)
		await expect(page.getByText('New version of Upload test uploaded', { exact: true })).toBeVisible()
	})

	test('a file that is no MusicXML is refused with a message', async ({ page }) => {
		await openCurrent(page)
		await page.goto(`apps/pult/#/manage/${currentId}`)

		const chooser = page.waitForEvent('filechooser')
		await page.getByRole('button', { name: 'New piece from MusicXML' }).click()
		await (await chooser).setFiles({ name: 'Upload test.xml', mimeType: 'application/xml', buffer: Buffer.from('<html></html>') })
		await page.getByRole('dialog', { name: 'New piece' }).getByRole('button', { name: 'Upload' }).click()

		await expect(page.getByText('The file must be a MusicXML file ending in .musicxml, .xml or .mxl', { exact: true })).toBeVisible()
		await expect(page.getByTestId('piece-Upload test')).toHaveCount(0)
	})
})
