/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The words for the jobs and the states of the pieces, shared by the parts of the page.
 */

import { t } from '@nextcloud/l10n'

export function actionLabel(job) {
	const labels = {
		build: t('pult', 'Build'),
		distribute: job.mode === 'preview' ? t('pult', 'Preview of the distribution') : t('pult', 'Distribute'),
		archive: job.mode === 'preview' ? t('pult', 'Preview of the archive') : t('pult', 'Archive'),
		check: t('pult', 'Check all'),
	}
	return labels[job.action] ?? job.action
}

export function jobStateLabel(state) {
	return {
		queued: t('pult', 'waiting'),
		running: t('pult', 'running'),
		done: t('pult', 'done'),
		failed: t('pult', 'failed'),
		cancelled: t('pult', 'cancelled'),
	}[state] ?? state
}

export function pieceStateLabel(state) {
	return {
		unbuilt: t('pult', 'Not built yet'),
		outdated: t('pult', 'MusicXML newer than the files'),
		built: t('pult', 'Built'),
		distributed: t('pult', 'Distributed'),
		problems: t('pult', 'Has problems'),
	}[state] ?? state
}

export function operationLabel(operation) {
	return {
		new: t('pult', 'new'),
		replaced: t('pult', 'replaced'),
		unchanged: t('pult', 'unchanged'),
		delete: t('pult', 'deleted'),
		remove: t('pult', 'folder removed'),
		move: t('pult', 'moved into the archive'),
	}[operation.action === 'copy' ? operation.status : operation.action] ?? operation.action
}

/**
 * The name of a file or folder at the end of a path.
 *
 * @param {string} path
 */
export function baseName(path) {
	return path.split('/').filter((part) => part !== '').pop() ?? path
}

/**
 * A title for a new piece: the title in the MusicXML, else the name of the file. A compressed
 * .mxl cannot be read here, so it keeps the name of the file.
 *
 * @param {File} file
 * @return {Promise<string>}
 */
export async function suggestedName(file) {
	const stem = file.name.replace(/\.(musicxml|xml|mxl)$/i, '')
	if (/\.mxl$/i.test(file.name)) {
		return stem
	}
	try {
		const xml = new DOMParser().parseFromString(await file.text(), 'application/xml')
		const title = xml.querySelector('work > work-title')?.textContent ?? xml.querySelector('movement-title')?.textContent ?? ''
		// Characters that file names do not allow would only be refused on upload.
		const name = title.replace(/[<>:"/\\|?*]/g, ' ').replace(/\s+/g, ' ').trim()
		return name || stem
	} catch {
		return stem
	}
}

/**
 * The mark of a piece in the navigation: busy while a job of it waits or runs, problem when
 * the last check or job found problems or failed, ok when it is distributed and nothing
 * changed since, todo when a step is waiting.
 *
 * @param {object} piece from the overview
 * @param {?object} active the waiting or running job of the piece
 * @param {?object} last the newest ended job of the piece
 * @return {'busy'|'problem'|'ok'|'todo'}
 */
export function pieceDot(piece, active, last) {
	if (active) {
		return 'busy'
	}
	if (piece.state === 'problems' || last?.state === 'failed') {
		return 'problem'
	}
	return piece.state === 'distributed' ? 'ok' : 'todo'
}
