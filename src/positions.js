/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Where the bars stand on the pages of a sheet. X-Satz writes their outlines into the
 * document information of its PDFs, in the order of the score.
 */

const POSITIONS_KEY = 'XSatzBars'
// How far above or below a staff a finger still means its bars, in points of the PDF: on a
// phone a staff is only as high as a third of a fingertip.
export const FINGER_REACH = 36

/**
 * @typedef {{ index: number, page: number, x: number, y: number, width: number, height: number }} Position
 *   the outline of a bar in points from the top left corner of its page. The index counts the
 *   bars of the score from 0, as the times of a recording do. Bars of rest drawn as one stand
 *   under the first of them.
 */

/**
 * The outlines of the bars of a PDF, none if it has none or they cannot be read.
 *
 * It never fails: without them the sheet is still a sheet.
 *
 * @param {import('pdfjs-dist').PDFDocumentProxy} doc the PDF
 * @return {Promise<Position[]>}
 */
export async function readPositions(doc) {
	try {
		const text = (await doc.getMetadata()).info.Custom?.get(POSITIONS_KEY)
		return text === undefined ? [] : JSON.parse(text).map(position)
	} catch (error) {
		// Choosing another sheet closes this one, also while it is being read.
		if (!doc.loadingTask.destroyed) {
			console.warn('The places of the bars could not be read', error)
		}
		return []
	}
}

function position(values) {
	if (values.length !== 6 || !values.every(Number.isFinite)) {
		throw new Error(`"${values}" is not the place of a bar`)
	}
	const [index, page, x, y, width, height] = values
	return { index, page, x, y, width, height }
}

/**
 * The bar at a point of a page: the one whose staff is nearest, undefined away from the staves.
 *
 * @param {Position[]} positions the outlines of the bars
 * @param {number} page the number of the page
 * @param {number} x the distance from the left edge in points
 * @param {number} y the distance from the top edge in points
 * @param {number} reach how far above or below a staff the point may lie, in points
 * @return {Position|undefined}
 */
export function barAt(positions, page, x, y, reach) {
	const distance = (bar) => Math.max(bar.y - y, y - bar.y - bar.height, 0)
	return positions
		.filter((bar) => bar.page === page && x >= bar.x && x < bar.x + bar.width && distance(bar) <= reach)
		.sort((one, other) => distance(one) - distance(other))[0]
}
