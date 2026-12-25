/**
 * SPDX-FileCopyrightText: 2026 X-Pult contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Silent MP3s with the times of bars, tempo and rehearsal marks, tagged like those of X-Satz, and
 * a route that serves them in place of the recordings of the dev instance.
 */

import { type Page } from '@playwright/test'

export interface Times {
	/** The number of every bar and its start in seconds, in playing order. */
	bars?: [string, number][]
	/** The title of every rehearsal mark and its start in seconds. */
	marks?: [string, number][]
	/** The start of every tempo mark in seconds and its number. */
	tempi?: [number, number][]
	/** Written in place of the times of the bars, to test what cannot be read. */
	brokenBars?: string
	/** The size of the cover picture in bytes. */
	coverSize?: number
}

function uint32(value: number): Buffer {
	const bytes = Buffer.alloc(4)
	bytes.writeUInt32BE(value)
	return bytes
}

function frame(id: string, ...parts: Buffer[]): Buffer {
	const data = Buffer.concat(parts)
	return Buffer.concat([Buffer.from(id, 'latin1'), uint32(data.length), Buffer.alloc(2), data])
}

const latin1 = (text: string) => Buffer.from(text, 'latin1')

function tag({ bars = [], marks = [], tempi = [], brokenBars, coverSize = 50_000 }: Times): Buffer {
	const ids = marks.map((_, index) => `chp${index}`)
	const milliseconds = (seconds: number) => Math.round(seconds * 1000)
	const frames = Buffer.concat([
		// A picture stands before the times and is most of a tag.
		frame('APIC', latin1('\0image/png\0\x03\0'), Buffer.alloc(coverSize, 0xff)),
		frame('CTOC', latin1('toc\0\x03'), Buffer.from([ids.length]), latin1(ids.map((id) => `${id}\0`).join(''))),
		...marks.map(([title, start], index) => frame('CHAP',
			latin1(`${ids[index]}\0`),
			uint32(milliseconds(start)),
			uint32(milliseconds(marks[index + 1]?.[1] ?? 60)),
			Buffer.alloc(8, 0xff),
			// UTF-16 with a byte order mark, as X-Satz writes the titles.
			frame('TIT2', Buffer.from([1, 0xff, 0xfe]), Buffer.from(title, 'utf16le')))),
		// A chapter of another program, which the table of contents does not list.
		frame('CHAP', latin1('foreign\0'), uint32(1000), uint32(2000), Buffer.alloc(8, 0xff),
			frame('TIT2', latin1('\0Foreign'))),
		frame('TXXX', latin1('\0X-Satz bars\0'), latin1(brokenBars
			?? JSON.stringify(bars.map(([number, start], index) => [number, milliseconds(start), milliseconds(bars[index + 1]?.[1] ?? 60)])))),
		// X-Satz writes no frame of tempo marks for a score without them.
		...(tempi.length > 0
			? [frame('TXXX', latin1('\0X-Satz tempi\0'), latin1(JSON.stringify(tempi.map(([start, perMinute]) => [milliseconds(start), perMinute, 'quarter', 0]))))]
			: []),
		// Padding behind the last frame.
		Buffer.alloc(1024),
	])
	const size = Buffer.from([21, 14, 7, 0].map((shift) => (frames.length >> shift) & 0x7f))
	return Buffer.concat([latin1('ID3\x03\0\0'), size, frames])
}

/**
 * A minute of silence, with a tag if there are times.
 */
export function mp3(times: Times | null): Buffer {
	// MPEG-1 Layer III, 32 kbit/s, 44.1 kHz, mono: a header and zeroed side information
	// decode to silence, and each frame lasts 1152 samples.
	const silence = Buffer.alloc(104)
	silence.set([0xff, 0xfb, 0x10, 0xc0])
	const recording = Buffer.concat(Array(Math.floor(60 * 44100 / 1152)).fill(silence))
	return times === null ? recording : Buffer.concat([tag(times), recording])
}

/**
 * Serves the MP3 for every recording whose name matches, in ranges as WebDAV does. Returns
 * the ranges that were asked for.
 */
export async function serveMp3(page: Page, name: RegExp, content: Buffer): Promise<string[]> {
	const ranges: string[] = []
	await page.route((url) => url.pathname.includes('/remote.php/dav/files/') && name.test(decodeURIComponent(url.pathname)), async (route) => {
		const range = route.request().headers().range ?? 'bytes=0-'
		ranges.push(range)
		const [, first, last] = range.match(/^bytes=(\d+)-(\d*)$/)!
		const start = Number(first)
		const end = last === '' ? content.length - 1 : Math.min(Number(last), content.length - 1)
		await route.fulfill({
			status: 206,
			headers: {
				'Accept-Ranges': 'bytes',
				'Content-Type': 'audio/mpeg',
				'Content-Range': `bytes ${start}-${end}/${content.length}`,
			},
			body: content.subarray(start, end + 1),
		}).catch(() => {})
	})
	return ranges
}
