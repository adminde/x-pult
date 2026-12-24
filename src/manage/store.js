/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The jobs of the current folders, shared by the navigation, the page of a piece and the
 * settings of a folder: one overview per folder, polled while the management is open, and
 * the actions that change it.
 */

import { reactive, ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { cancelJob, confirmJob, fetchJobs, startJob, uploadPiece, uploadVersion } from '../api.js'

// While a job waits or runs the page follows it closely, else it only notices a container
// that starts or stops.
const BUSY_MS = 3000
const IDLE_MS = 15000

/** Folder id → overview: { pieces, active, recent, backendRunning }. */
export const overviews = reactive({})

/** The finished preview whose dialog is open: { workspace, job }, or null. */
export const preview = ref(null)

/** Folder id → true when its overview could not be loaded and none is shown. */
export const failed = reactive({})

const timers = new Map()
// Folder id → number of the newest round, so that an older answer arriving late neither
// overwrites a newer one nor plans a second timer.
const rounds = new Map()
// Job id → folder id of the previews started here, whose dialog opens as soon as they are done.
const awaited = new Map()
let watched = []

function ended(job) {
	return job.state !== 'queued' && job.state !== 'running'
}

function apply(workspace, state) {
	overviews[workspace] = state
	delete failed[workspace]
	for (const job of state.recent) {
		if (awaited.has(job.id) && ended(job)) {
			awaited.delete(job.id)
			if (job.state === 'done') {
				preview.value = { workspace, job }
			}
		}
	}
}

/**
 * Loads the overview of a folder at once and plans the next round.
 *
 * @param {number} workspace
 */
async function refresh(workspace) {
	clearTimeout(timers.get(workspace))
	timers.delete(workspace)
	const round = (rounds.get(workspace) ?? 0) + 1
	rounds.set(workspace, round)
	let state = null
	try {
		state = await fetchJobs(workspace)
	} catch {
		// The next round tries again; a page left open must not fill up with messages.
	}
	if (!watched.includes(workspace) || rounds.get(workspace) !== round) {
		return
	}
	if (state !== null) {
		apply(workspace, state)
	} else if (!overviews[workspace]) {
		failed[workspace] = true
	}
	const busy = overviews[workspace]?.active.length > 0
	timers.set(workspace, setTimeout(() => refresh(workspace), busy ? BUSY_MS : IDLE_MS))
}

/**
 * Follows exactly these folders; an empty list stops every round.
 *
 * @param {number[]} workspaces
 */
export function watchWorkspaces(workspaces) {
	const started = workspaces.filter((id) => !watched.includes(id))
	for (const id of watched.filter((id) => !workspaces.includes(id))) {
		clearTimeout(timers.get(id))
		timers.delete(id)
		rounds.delete(id)
		delete overviews[id]
		delete failed[id]
	}
	// A preview of a folder no longer followed would open late, when the files may have
	// changed since, so it is forgotten with the folder.
	for (const [job, workspace] of awaited) {
		if (!workspaces.includes(workspace)) {
			awaited.delete(job)
		}
	}
	if (preview.value !== null && !workspaces.includes(preview.value.workspace)) {
		preview.value = null
	}
	watched = [...workspaces]
	for (const id of started) {
		refresh(id)
	}
}

/**
 * The name of the piece of a job. A piece that left the folder, such as into the archive,
 * keeps the name the result of its job gives.
 *
 * @param {number} workspace
 * @param {object} job
 */
export function nameOf(workspace, job) {
	return overviews[workspace]?.pieces.find((piece) => piece.id === job.piece)?.name
		?? job.result?.piece
		?? t('pult', 'a piece no longer in this folder')
}

/**
 * The waiting or running job of a piece, if any.
 *
 * @param {number} workspace
 * @param {number} piece
 */
export function activeJobOf(workspace, piece) {
	return overviews[workspace]?.active.find((job) => job.piece === piece) ?? null
}

/**
 * The newest job of a piece that has ended. The recent jobs hold the waiting and running
 * ones too.
 *
 * @param {number} workspace
 * @param {number} piece
 */
export function lastJobOf(workspace, piece) {
	return overviews[workspace]?.recent.find((job) => job.piece === piece && ended(job)) ?? null
}

/**
 * The newest check of all pieces of a folder that has ended.
 *
 * @param {number} workspace
 */
export function lastCheckOf(workspace) {
	return overviews[workspace]?.recent.find((job) => job.action === 'check' && ended(job)) ?? null
}

/**
 * @param {number} workspace
 * @param {string} action build, distribute, archive or check
 * @param {?number} piece
 */
export async function start(workspace, action, piece) {
	try {
		const job = await startJob(workspace, action, piece)
		if (job.mode === 'preview') {
			awaited.set(job.id, workspace)
		}
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be started'))
	}
	await refresh(workspace)
}

/**
 * Runs the job of a preview the manager confirmed.
 *
 * @param {number} workspace
 * @param {object} job the preview
 */
export async function confirm(workspace, job) {
	preview.value = null
	try {
		await confirmJob(job.id)
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be started'))
	}
	await refresh(workspace)
}

/**
 * @param {number} workspace
 * @param {object} job
 */
export async function cancel(workspace, job) {
	try {
		await cancelJob(job.id)
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The job could not be cancelled'))
	}
	await refresh(workspace)
}

/**
 * Uploads the MusicXML of a new piece and builds it when asked. Returns the new piece, or
 * null when the upload failed.
 *
 * @param {number} workspace
 * @param {string} name
 * @param {File} file
 * @param {boolean} build
 */
export async function addPiece(workspace, name, file, build) {
	try {
		apply(workspace, await uploadPiece(workspace, name, file))
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The file could not be uploaded'))
		return null
	}
	showSuccess(t('pult', '{piece} uploaded', { piece: name }))
	const created = overviews[workspace].pieces.find((piece) => piece.name === name) ?? null
	if (build && created) {
		await start(workspace, 'build', created.id)
	}
	return created
}

/**
 * Uploads a new version of the MusicXML of a piece, or the first one of a piece without.
 *
 * @param {number} workspace
 * @param {object} piece
 * @param {File} file
 */
export async function replaceMusicXml(workspace, piece, file) {
	try {
		apply(workspace, await uploadVersion(workspace, piece.id, file))
		showSuccess(t('pult', 'New version of {piece} uploaded', { piece: piece.name }))
	} catch (error) {
		showError(error.response?.data?.message ?? t('pult', 'The file could not be uploaded'))
	}
}
