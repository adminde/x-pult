/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * @typedef {{ id: number, name: string }} Section
 * @typedef {{ fileId: number, name: string, label: string, kind: 'pdf'|'audio'|'video'|'midi', path: string }} PieceFile
 * @typedef {{ name: string, files: PieceFile[] }} Piece
 */

/**
 * @return {Promise<Section[]>}
 */
export async function fetchSections() {
	const response = await axios.get(generateUrl('/apps/pult/api/sections'))
	return response.data.sections
}

/**
 * @param {number} sectionId the file id of the section folder
 * @return {Promise<Piece[]>}
 */
export async function fetchPieces(sectionId) {
	const response = await axios.get(generateUrl('/apps/pult/api/sections/{id}/pieces', { id: sectionId }))
	return response.data.pieces
}
