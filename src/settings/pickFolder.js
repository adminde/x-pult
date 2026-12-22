/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { FilePickerClosed, getFilePickerBuilder } from '@nextcloud/dialogs'

/**
 * Lets the user choose one folder of their own files: the selected one or, with nothing
 * selected, the one the picker shows. The button names the folder it takes, and the top of
 * the files cannot be taken.
 *
 * @param {string} title of the dialog
 * @param {(name: string) => string} label of its button for a folder name
 * @return {Promise<{ fileId: number, name: string, path: string }|null>} null when closed
 */
export async function pickFolder(title, label) {
	let chosen = null
	const picker = getFilePickerBuilder(title)
		.setMultiSelect(false)
		.allowDirectories(true)
		.setMimeTypeFilter(['httpd/unix-directory'])
		.setButtonFactory((selected, path) => {
			const name = selected[0]?.basename ?? path.split('/').filter(Boolean).pop() ?? ''
			return [{
				label: label(name),
				variant: 'primary',
				disabled: name === '',
				callback: (nodes) => {
					chosen = nodes[0] ?? null
				},
			}]
		})
		.build()
	try {
		await picker.pickNodes()
	} catch (error) {
		if (error instanceof FilePickerClosed) {
			return null
		}
		throw error
	}
	return chosen === null ? null : { fileId: chosen.fileid, name: chosen.basename, path: chosen.path }
}
