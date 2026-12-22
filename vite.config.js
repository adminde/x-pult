/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, join } from 'node:path'
import { createAppConfig } from '@nextcloud/vite-config'

// pdf.js decodes the images of scanned sheets (CCITT fax and JBIG2) and JPEG 2000 with
// WebAssembly modules it loads at run time by their plain names from one folder, so they
// are copied unhashed next to the worker, with their licences.
const PDFJS_WASM = [
	'jbig2.wasm',
	'LICENSE_JBIG2',
	'LICENSE_PDFJS_JBIG2',
	'openjpeg.wasm',
	'LICENSE_OPENJPEG',
	'LICENSE_PDFJS_OPENJPEG',
]
const pdfjsWasmFolder = join(dirname(createRequire(import.meta.url).resolve('pdfjs-dist/package.json')), 'wasm')

const pdfjsWasm = {
	name: 'pult-pdfjs-wasm',
	generateBundle() {
		for (const name of PDFJS_WASM) {
			this.emitFile({ type: 'asset', fileName: `dist/pdfjs-wasm/${name}`, source: readFileSync(join(pdfjsWasmFolder, name)) })
		}
	},
}

// One entry per script Nextcloud loads: the page and the admin form. The output is
// js/<appid>-<entry>.mjs plus css/<appid>-<entry>.css (the app id is read from
// appinfo/info.xml), which is exactly what Util::addScript() and Util::addStyle() load.
// An entry's CSS file @imports the shared chunk CSS, so addStyle of the entry is enough.
// The build empties js/ and css/ first, so the plain-JavaScript files from the earlier
// stages are replaced by the built ones: there is no going back except through git.
export default createAppConfig({
	main: 'src/main.js',
	admin: 'src/admin.js',
}, {
	emptyOutputDirectory: {
		// dist/ holds the pdf.js worker, which Vite emits as an asset of its own.
		additionalDirectories: ['css', 'dist'],
	},
	config: {
		plugins: [pdfjsWasm],
	},
})
