/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The page of a piece of the seeded current folder Current and its jobs. The container of the local
 * instance takes every job within seconds, so the states it would change at once (down, a
 * waiting job, a finished preview) come from answers that the tests put in place of the real
 * ones. The runs with the real container are the gate stage container.
 */

import { expect, type Page, type Route, test } from '@playwright/test'
import { api, asUser, login } from './helpers'

const MUSICXML = '<?xml version="1.0"?>\n<score-partwise version="4.0"><work><work-title>Upload test</work-title></work><part-list/></score-partwise>\n'

let currentId: number
let etudeId: number

test.beforeAll(async ({ browser }, testInfo) => {
	await asUser(browser, testInfo, 'manager', async (page) => {
		const { data } = await api(page, 'GET', '/apps/pult/api/workspaces')
		currentId = data.workspaces.find((workspace: { name: string }) => workspace.name === 'Current').fileId
		const overview = (await api(page, 'GET', `/apps/pult/api/workspaces/${currentId}/jobs`)).data
		etudeId = overview.pieces.find((piece: { name: string }) => piece.name === 'Etude').id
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

async function openEtude(page: Page): Promise<void> {
	await page.goto(`apps/pult/#/manage/${currentId}/piece/${etudeId}`)
	await expect(page.getByTestId('manage-piece')).toBeVisible()
}

/**
 * The entry New piece of the folder Current, which stands right above its settings.
 */
function newPiece(page: Page) {
	return page.locator('li').filter({ has: page.locator(`a[href="#/manage/${currentId}/settings"]`) })
		.locator('xpath=preceding-sibling::li[1]').getByRole('link', { name: 'New piece' })
}

function etude(overview: any): any {
	return overview.pieces.find((piece: { id: number }) => piece.id === etudeId)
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

test('with the container down every job is locked and the warning shows', async ({ page }) => {
	await openCurrent(page)
	await changeOverview(page, (overview) => {
		overview.backendRunning = false
		overview.active = [job(999001, etudeId, {})]
	})
	await openEtude(page)

	await expect(page.getByTestId('backend-down')).toBeVisible()
	for (const name of ['Build', 'Distribute', 'Archive piece']) {
		await expect(page.getByRole('button', { name, exact: true })).toBeDisabled()
	}
	await expect(page.getByTestId('job-line')).toContainText('Build: waiting')
})

test('Distribute is offered once the piece is built', async ({ page }) => {
	await openCurrent(page)
	let state = 'unbuilt'
	await changeOverview(page, (overview) => {
		etude(overview).state = state
	})
	await openEtude(page)
	await expect(page.getByRole('button', { name: 'Build', exact: true })).toBeEnabled()
	await expect(page.getByRole('button', { name: 'Distribute', exact: true })).toBeDisabled()

	state = 'built'
	await page.reload()
	await expect(page.getByRole('button', { name: 'Distribute', exact: true })).toBeEnabled()
})

test('a piece without MusicXML offers Upload MusicXML instead of Build', async ({ page }) => {
	await openCurrent(page)
	await changeOverview(page, (overview) => {
		etude(overview).musicxml = false
	})
	await openEtude(page)

	await expect(page.getByRole('button', { name: 'Upload MusicXML' })).toBeVisible()
	await expect(page.getByRole('button', { name: 'Build', exact: true })).toHaveCount(0)
	await expect(page.getByTestId('manage-piece')).toContainText('The folder of the piece holds no MusicXML named Etude.')
})

test('a waiting job can be cancelled on the page of the piece', async ({ page }) => {
	await openCurrent(page)
	let cancelled = false
	await changeOverview(page, (overview) => {
		overview.active = cancelled ? [] : [job(999002, etudeId, {})]
	})
	await page.route('**/apps/pult/api/jobs/999002', async (route: Route) => {
		cancelled = route.request().method() === 'DELETE'
		await route.fulfill({ json: { status: 'ok' } })
	})
	await openEtude(page)

	await page.getByTestId('job-line').getByRole('button', { name: 'Cancel' }).click()

	await expect(page.getByTestId('job-line')).toHaveCount(0)
	expect(cancelled).toBe(true)
})

test('a failed build shows the end of its log and a warning dot', async ({ page }) => {
	await openCurrent(page)
	const log = ['Read the MusicXML', 'Prepare the copy', 'Set the score', 'Set the parts', 'Fit the parts', 'Write the PDFs', 'MuseScore could not set the parts'].join('\n')
	await changeOverview(page, (overview) => {
		overview.recent = [job(999009, etudeId, { state: 'failed', finished: 1, log })]
	})
	await openEtude(page)

	const card = page.getByTestId('job-failed')
	await expect(card).toContainText('Build failed.')
	await expect(card).toContainText('MuseScore could not set the parts')
	await expect(card).not.toContainText('Prepare the copy')
	await expect(page.getByTestId('dot-Etude')).toHaveClass(/--problem/)

	await page.getByRole('button', { name: 'Log', exact: true }).click()
	await expect(page.getByTestId('job-log')).toContainText('Read the MusicXML')
})

test('Distribute opens the preview, and only one without problems can be confirmed', async ({ page }) => {
	await openCurrent(page)
	const operations = [{ action: 'copy', source: '/Current/Etude/Sheets/Etude.pdf', target: '/Desks/Conductor/Sheets/Etude.pdf', section: 'Conductor', status: 'new', track: null }]
	let problems = ['no section gets the part \'Tuba\'']
	let previewId = 999003
	await changeOverview(page, (overview) => {
		etude(overview).state = 'built'
		overview.recent = [job(previewId, etudeId, { action: 'distribute', mode: 'preview', state: 'done', finished: 1, result: { piece: 'Etude', operations, problems, notes: [] } })]
	})
	await page.route(`**/apps/pult/api/workspaces/${currentId}/jobs`, async (route: Route) => {
		if (route.request().method() !== 'POST') {
			return route.fallback()
		}
		await route.fulfill({ json: { job: job(previewId, etudeId, { action: 'distribute', mode: 'preview' }) } })
	})
	let confirmed = false
	await page.route('**/apps/pult/api/jobs/999004/confirm', async (route: Route) => {
		confirmed = true
		await route.fulfill({ json: { job: job(999005, etudeId, { action: 'distribute' }) } })
	})
	await openEtude(page)

	await page.getByRole('button', { name: 'Distribute', exact: true }).click()
	const dialog = page.getByRole('dialog', { name: 'Distribute Etude?' })
	await expect(dialog).toContainText('no section gets the part \'Tuba\'')
	await expect(dialog.getByRole('button', { name: 'Distribute now' })).toBeDisabled()
	await dialog.getByRole('button', { name: 'Cancel' }).click()

	problems = []
	previewId = 999004
	await page.getByRole('button', { name: 'Distribute', exact: true }).click()
	await expect(dialog).toContainText('Conductor')
	await expect(dialog).toContainText('Etude.pdf')
	await dialog.getByRole('button', { name: 'Distribute now' }).click()
	await expect(dialog).toHaveCount(0)
	expect(confirmed).toBe(true)
})

test('the tiles load again when a build of the piece ends', async ({ page }) => {
	await openCurrent(page)
	let running = true
	await changeOverview(page, (overview) => {
		// The recent jobs hold the running ones too.
		const build = job(999011, etudeId, running ? { state: 'running' } : { state: 'done', finished: 2 })
		overview.active = running ? [build] : []
		overview.recent = [build]
	})
	let loads = 0
	// A build writes the new sheet under the name and the id of the old one.
	await page.route(`**/apps/pult/api/workspaces/${currentId}/pieces/${etudeId}/files`, async (route: Route) => {
		loads++
		await route.fulfill({ json: { files: [{ fileId: 999101, name: 'Etude - Tuba.pdf', label: 'Tuba', kind: 'pdf', path: '/Current/Etude/Etude - Tuba.pdf' }] } })
	})
	await openEtude(page)
	await expect(page.getByTestId('job-line')).toContainText('Build: running')
	await expect.poll(() => loads).toBe(1)
	const drawing = page.getByTestId('tile-Tuba').getByTestId('pdf-thumbnail')
	await drawing.evaluate((element) => element.setAttribute('data-old', ''))

	running = false
	await expect(page.getByTestId('job-line')).toHaveCount(0)
	await expect.poll(() => loads).toBe(2)
	await expect(drawing).toBeVisible()
	await expect(drawing).not.toHaveAttribute('data-old')
})

test('a preview of a folder left before it was done does not open later', async ({ page }) => {
	await openCurrent(page)
	let phase: 'idle' | 'running' | 'done' = 'idle'
	await changeOverview(page, (overview) => {
		etude(overview).state = 'built'
		const preview = job(999012, etudeId, { action: 'distribute', mode: 'preview', ...(phase === 'done' ? { state: 'done', finished: 1, result: { piece: 'Etude', operations: [], problems: [], notes: [] } } : {}) })
		overview.active = phase === 'running' ? [preview] : []
		overview.recent = phase === 'idle' ? [] : [preview]
	})
	await page.route(`**/apps/pult/api/workspaces/${currentId}/jobs`, async (route: Route) => {
		if (route.request().method() !== 'POST') {
			return route.fallback()
		}
		phase = 'running'
		await route.fulfill({ json: { job: job(999012, etudeId, { action: 'distribute', mode: 'preview' }) } })
	})
	await openEtude(page)
	await page.getByRole('button', { name: 'Distribute', exact: true }).click()
	await expect(page.getByTestId('job-line')).toBeVisible()

	await page.getByRole('link', { name: 'Sections', exact: true }).click()
	// The sidebar of the sections shows only once the page has left the management.
	await expect(page.getByRole('link', { name: 'Management' })).toBeVisible()
	phase = 'done'
	await page.goBack()
	await expect(page.getByTestId('manage-piece')).toBeVisible()
	await expect(page.getByTestId('job-line')).toHaveCount(0)
	await expect(page.getByRole('dialog', { name: 'Distribute Etude?' })).toHaveCount(0)
})

test('the page of a piece says so when the jobs cannot be loaded', async ({ page }) => {
	await openCurrent(page)
	await page.route(`**/apps/pult/api/workspaces/${currentId}/jobs`, async (route: Route) => {
		await route.fulfill({ status: 500, json: {} })
	})
	await page.goto(`apps/pult/#/manage/${currentId}/piece/${etudeId}`)

	await expect(page.getByText('The jobs of the folder could not be loaded')).toBeVisible()
})

test('a tile opens the sheet as the members see it, with the player', async ({ page }) => {
	await openCurrent(page)
	const file = (fileId: number, name: string, label: string, kind: string) => ({ fileId, name, label, kind, path: `/Current/Etude/${name}` })
	await page.route(`**/apps/pult/api/workspaces/${currentId}/pieces/${etudeId}/files`, async (route: Route) => {
		await route.fulfill({ json: { files: [
			file(999101, 'Etude.pdf', '', 'pdf'),
			file(999102, 'Etude - Trumpet 1.pdf', 'Trumpet 1', 'pdf'),
			file(999104, 'Etude - Trumpet 1 (Bb).pdf', 'Trumpet 1 (Bb)', 'pdf'),
			file(999105, 'Etude - Trumpet 2.pdf', 'Trumpet 2', 'pdf'),
			file(999103, 'Etude - Trumpet 1.mp3', 'Trumpet 1', 'audio'),
		] } })
	})
	await openEtude(page)

	await page.getByTestId('tile-Trumpet 1').click()

	await expect(page).toHaveURL(new RegExp(`#/manage/${currentId}/piece/${etudeId}/view/999102$`))
	// The tiles choose between the sheets, so beside the open one stand only its variants.
	await expect(page.getByRole('tab')).toHaveText(['Trumpet 1', 'Trumpet 1 (Bb)'])
	await expect(page.getByRole('tab', { name: 'Trumpet 1', exact: true })).toHaveAttribute('aria-selected', 'true')
	await expect(page.getByTestId('player')).toBeVisible()
	await page.getByRole('navigation', { name: 'Path' }).getByRole('link', { name: 'Etude' }).click()
	await expect(page.getByTestId('manage-piece')).toBeVisible()

	await page.getByTestId('tile-Trumpet 2').click()
	await expect(page.getByTestId('player')).toBeVisible()
	await expect(page.getByRole('tab')).toHaveCount(0)
})

test('a piece that left the folder shows an empty page', async ({ page }) => {
	await openCurrent(page)
	await page.goto(`apps/pult/#/manage/${currentId}/piece/999999`)

	await expect(page.getByText('This piece is no longer in the folder')).toBeVisible()
})

test('a member gets 403 for the jobs, the files and the uploads', async ({ page }) => {
	await login(page, 'member1')
	await page.goto('apps/pult/')

	expect((await api(page, 'GET', `/apps/pult/api/workspaces/${currentId}/jobs`)).status).toBe(403)
	expect((await api(page, 'POST', `/apps/pult/api/workspaces/${currentId}/jobs`, { action: 'check' })).status).toBe(403)
	expect((await api(page, 'GET', `/apps/pult/api/workspaces/${currentId}/pieces/${etudeId}/files`)).status).toBe(403)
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
		await page.goto('apps/pult/#/manage')
		const file = { name: 'Export from Dorico.musicxml', mimeType: 'application/xml', buffer: Buffer.from(MUSICXML) }

		const chooser = page.waitForEvent('filechooser')
		await newPiece(page).click()
		await (await chooser).setFiles(file)
		const dialog = page.getByRole('dialog', { name: 'New piece' })
		// The title in the MusicXML names the piece.
		await expect(dialog.getByLabel('Name of the piece')).toHaveValue('Upload test')
		await dialog.getByRole('checkbox', { name: 'Build it right away' }).uncheck({ force: true })
		await dialog.getByRole('button', { name: 'Upload' }).click()

		await expect(page).toHaveURL(new RegExp(`#/manage/${currentId}/piece/\\d+$`))
		await expect(page.getByRole('navigation', { name: 'Path' })).toContainText('Upload test')
		await expect(page.getByTestId('dot-Upload test')).toHaveClass(/--todo/)

		const again = page.waitForEvent('filechooser')
		await page.getByRole('button', { name: 'New version' }).click()
		await (await again).setFiles(file)
		await expect(page.getByText('New version of Upload test uploaded', { exact: true })).toBeVisible()
	})

	test('a file that is no MusicXML is refused with a message', async ({ page }) => {
		await openCurrent(page)
		await page.goto('apps/pult/#/manage')

		const chooser = page.waitForEvent('filechooser')
		await newPiece(page).click()
		await (await chooser).setFiles({ name: 'Upload test.xml', mimeType: 'application/xml', buffer: Buffer.from('<html></html>') })
		await page.getByRole('dialog', { name: 'New piece' }).getByRole('button', { name: 'Upload' }).click()

		await expect(page.getByText('The file must be a MusicXML file ending in .musicxml, .xml or .mxl', { exact: true })).toBeVisible()
		await expect(page.getByRole('link', { name: 'Upload test' })).toHaveCount(0)
	})
})
