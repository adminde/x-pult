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

/**
 * @typedef {{ fileId: number, name: string, path: string }} Workspace a current folder
 */

/**
 * @return {Promise<Workspace[]>} the current folders the user manages
 */
export async function fetchWorkspaces() {
	const response = await axios.get(generateUrl('/apps/pult/api/workspaces'))
	return response.data.workspaces
}

/**
 * @param {number} fileId a folder of the user's own files
 * @return {Promise<Workspace[]>}
 */
export async function addWorkspace(fileId) {
	const response = await axios.post(generateUrl('/apps/pult/api/workspaces'), { fileId })
	return response.data.workspaces
}

/**
 * @param {number} id
 * @return {Promise<Workspace[]>}
 */
export async function removeWorkspace(id) {
	const response = await axios.delete(generateUrl('/apps/pult/api/workspaces/{id}', { id }))
	return response.data.workspaces
}

/**
 * @param {number} id
 * @return {Promise<object>} settings, folders, pictures, readers and pieces of the folder
 */
export async function fetchWorkspace(id) {
	const response = await axios.get(generateUrl('/apps/pult/api/workspaces/{id}', { id }))
	return response.data
}

/**
 * @param {number} id
 * @param {object} document
 * @return {Promise<object>} the state as saved
 */
export async function saveWorkspace(id, document) {
	const response = await axios.put(generateUrl('/apps/pult/api/workspaces/{id}', { id }), { document })
	return response.data
}

/**
 * @param {number} id
 * @return {Promise<string[]>} the parts in the file names below the folder
 */
export async function fetchParts(id) {
	const response = await axios.get(generateUrl('/apps/pult/api/workspaces/{id}/parts', { id }))
	return response.data.parts
}

/**
 * @param {number} id
 * @param {'logo'|'cover'} kind
 * @return {string}
 */
export function pictureUrl(id, kind) {
	return generateUrl('/apps/pult/api/workspaces/{id}/{kind}', { id, kind })
}

/**
 * @param {number} id
 * @param {'logo'|'cover'} kind
 * @param {File} file
 */
export async function uploadPicture(id, kind, file) {
	const data = new FormData()
	data.append('file', file)
	await axios.post(pictureUrl(id, kind), data)
}

/**
 * @param {number} id
 * @param {'logo'|'cover'} kind
 */
export async function removePicture(id, kind) {
	await axios.delete(pictureUrl(id, kind))
}
