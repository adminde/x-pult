/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Sheets with the places of their bars in the document information, as X-Satz writes them, and
 * a route that serves them in place of the sheets of the dev instance.
 */

import { type Page } from '@playwright/test'

/** A bar: its index in the score, its page, and its outline in points from the top left. */
export type Bar = [index: number, page: number, x: number, y: number, width: number, height: number]

/**
 * An A4 PDF that draws the outline of every bar. The information is left out for null, a text
 * is written as it is.
 */
export function pdf(pages: number, bars: Bar[], information: string | null = JSON.stringify(bars)): Buffer {
	const objects = [
		'<< /Type /Catalog /Pages 2 0 R >>',
		`<< /Type /Pages /Kids [${Array.from({ length: pages }, (_, index) => `${4 + 2 * index} 0 R`).join(' ')}] /Count ${pages} >>`,
		information === null ? '<< >>' : `<< /XSatzBars (${information.replace(/[\\()]/g, '\\$&')}) >>`,
	]
	for (let page = 1; page <= pages; page++) {
		// A PDF measures from the bottom of the page.
		const drawing = bars.filter((bar) => bar[1] === page)
			.map(([, , x, y, width, height]) => `${x} ${842 - y - height} ${width} ${height} re S`).join('\n')
		objects.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ${3 + 2 * page} 0 R >>`)
		objects.push(`<< /Length ${drawing.length} >>\nstream\n${drawing}\nendstream`)
	}
	let text = '%PDF-1.4\n'
	const offsets = objects.map((body, index) => {
		const offset = text.length
		text += `${index + 1} 0 obj\n${body}\nendobj\n`
		return offset
	})
	const table = text.length
	text += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`
	text += offsets.map((offset) => `${String(offset).padStart(10, '0')} 00000 n \n`).join('')
	text += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R /Info 3 0 R >>\nstartxref\n${table}\n%%EOF\n`
	return Buffer.from(text, 'latin1')
}

/**
 * Serves the PDF for every sheet whose name matches.
 */
export async function servePdf(page: Page, name: RegExp, content: Buffer): Promise<void> {
	await page.route((url) => url.pathname.includes('/remote.php/dav/files/') && name.test(decodeURIComponent(url.pathname)),
		(route) => route.fulfill({ status: 200, contentType: 'application/pdf', body: content }))
}
