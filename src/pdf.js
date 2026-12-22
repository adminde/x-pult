/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getRequestToken } from '@nextcloud/auth'
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist'
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

// pdf.js renders the sheets itself instead of leaving them to the browser's PDF viewer,
// because phones show a PDF in a page only as a link or as its first page.
GlobalWorkerOptions.workerSrc = workerUrl

// The build copies pdf.js' WebAssembly decoders for scanned images into a folder next to
// the worker; without them the images of a scanned sheet stay white.
const wasmUrl = new URL('pdfjs-wasm/', new URL(workerUrl, window.location.href)).href

/**
 * Start loading a PDF from the WebDAV URL of a file.
 *
 * @param {string} url the WebDAV URL
 * @param {object} options further options of pdf.js' getDocument
 * @return {import('pdfjs-dist').PDFDocumentLoadingTask}
 */
export function openPdf(url, options = {}) {
	return getDocument({ url, wasmUrl, httpHeaders: { requesttoken: getRequestToken() ?? '' }, ...options })
}

/**
 * Draw one page into a new canvas at the pixel density of the screen, so notes stay sharp
 * on phones.
 *
 * @param {import('pdfjs-dist').PDFPageProxy} page the page
 * @param {number} scale CSS pixels per PDF point
 * @return {Promise<HTMLCanvasElement>}
 */
export async function drawPage(page, scale) {
	const viewport = page.getViewport({ scale })
	const ratio = window.devicePixelRatio || 1
	const canvas = document.createElement('canvas')
	canvas.width = Math.floor(viewport.width * ratio)
	canvas.height = Math.floor(viewport.height * ratio)
	canvas.style.width = `${Math.floor(viewport.width)}px`
	canvas.style.height = `${Math.floor(viewport.height)}px`
	await page.render({
		canvas,
		canvasContext: canvas.getContext('2d'),
		viewport,
		transform: ratio === 1 ? null : [ratio, 0, 0, ratio, 0, 0],
	}).promise
	return canvas
}
