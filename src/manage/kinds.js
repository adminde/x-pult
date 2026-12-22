/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

// The kinds of files X-Satz gives a section, in the order of its distribute.py.
export const KINDS = [
	{ id: 'score', label: t('pult', 'Full score') },
	{ id: 'part', label: t('pult', 'Part') },
	{ id: 'practice', label: t('pult', 'Practice file') },
	{ id: 'band', label: t('pult', 'Band') },
	{ id: 'group-score', label: t('pult', 'Group score') },
	{ id: 'group-audio', label: t('pult', 'Group mix') },
	{ id: 'video', label: t('pult', 'Video') },
]

// What a section gets when it names no kinds: everything but the scores.
export const DEFAULT_FILES = ['part', 'practice', 'band', 'group-audio', 'video']
