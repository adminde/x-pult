/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser } from '@nextcloud/auth'
import { generateRemoteUrl } from '@nextcloud/router'

/**
 * The WebDAV URL of a file in the current user's folder.
 *
 * Audio, video and PDFs load straight from it, so the browser streams with Range requests
 * and a phone can start a long recording without downloading it first. Every segment of
 * the path is encoded on its own, because names may hold "#", "&", "%" or "?".
 *
 * @param {string} path the path relative to the user's folder, starting with "/"
 * @return {string}
 */
export function davUrl(path) {
	const uid = getCurrentUser()?.uid ?? ''
	const encoded = path.split('/').map((segment) => encodeURIComponent(segment)).join('/')
	return `${generateRemoteUrl('dav')}/files/${encodeURIComponent(uid)}${encoded}`
}

/**
 * The text that names a file on the piece page: its label, or the file name without
 * extension when the name has no part after the piece, such as "Warm-up.pdf".
 *
 * @param {{ name: string, label: string }} file a file of a piece
 * @return {string}
 */
export function labelOf(file) {
	return file.label !== '' ? file.label : file.name.replace(/\.[^.]+$/, '')
}

/**
 * The label without a variant in brackets at its end: "Trumpet 1 (Bb)" is a "Trumpet 1".
 *
 * @param {string} label the label of a file
 * @return {string}
 */
export function withoutVariant(label) {
	return label.replace(/\s*\([^)]*\)$/, '')
}
